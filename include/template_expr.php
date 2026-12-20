<?php
/**
 * 模板 {if:} / {subif:} 条件安全求值器
 *
 * 替代原模板引擎中的 eval()，通过递归下降解析受控表达式：
 * - 数字、字符串、array(...) 字面量
 * - 比较 / 逻辑 / 算术运算符
 * - 白名单函数调用（与历史模板支持的函数保持一致）
 * - 裸标识符按字符串处理（兼容 {if:{searchpage:ordername}==time} 等写法）
 *
 * 不支持 PHP 变量、任意函数调用、反引号、对象访问等语法；解析失败时抛异常，
 * 由调用方降级为条件不成立。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

class SeaTemplateExprException extends Exception
{
}

class SeaTemplateExpr
{
    const MAX_LEN = 2000;
    const MAX_STEPS = 600;
    const MAX_DEPTH = 32;

    /** 允许在模板条件中调用的函数白名单 */
    private static $functions = array(
        'time', 'date', 'trim', 'count', 'in_array', 'intval', 'floatval',
        'strval', 'defined', 'substr', 'strlen', 'strtolower', 'strtoupper',
        'abs', 'cn_substr', 'ceil', 'floor'
    );

    private $expr;
    private $len;
    private $pos = 0;
    private $steps = 0;
    private $depth = 0;

    public static function evaluate($expr)
    {
        $expr = trim((string)$expr);
        if ($expr === '') {
            return false;
        }
        if (strlen($expr) > self::MAX_LEN) {
            throw new SeaTemplateExprException('expression too long');
        }
        $parser = new self($expr);
        $value = $parser->parseOr();
        $parser->skipWs();
        if ($parser->pos < $parser->len) {
            throw new SeaTemplateExprException('unexpected token');
        }
        return $value;
    }

    private function __construct($expr)
    {
        $this->expr = $expr;
        $this->len = strlen($expr);
    }

    private function step()
    {
        $this->steps++;
        if ($this->steps > self::MAX_STEPS) {
            throw new SeaTemplateExprException('expression too complex');
        }
    }

    private function skipWs()
    {
        while ($this->pos < $this->len) {
            $c = $this->expr[$this->pos];
            if ($c === ' ' || $c === "\t" || $c === "\r" || $c === "\n") {
                $this->pos++;
                continue;
            }
            break;
        }
    }

    private function peekWord()
    {
        $this->skipWs();
        $rest = substr($this->expr, $this->pos);
        if (preg_match('/^[A-Za-z_\x80-\xFF][A-Za-z0-9_\x80-\xFF]*/', $rest, $m)) {
            return $m[0];
        }
        return '';
    }

    private function readWord()
    {
        $word = $this->peekWord();
        if ($word === '') {
            return '';
        }
        $this->pos += strlen($word);
        return $word;
    }

    private function isNextParen()
    {
        $this->skipWs();
        return $this->pos < $this->len && $this->expr[$this->pos] === '(';
    }

    private function matchKeyword($keyword)
    {
        $this->skipWs();
        $rest = substr($this->expr, $this->pos);
        $n = strlen($keyword);
        if (strncasecmp($rest, $keyword, $n) === 0) {
            $next = ($this->pos + $n < $this->len) ? $this->expr[$this->pos + $n] : '';
            // 关键字后必须是分隔符，避免把 andy 当成 and
            if ($next === '' || !preg_match('/[A-Za-z0-9_\x80-\xFF]/', $next)) {
                $this->pos += $n;
                return true;
            }
        }
        return false;
    }

    private function matchOp($op)
    {
        $this->skipWs();
        $n = strlen($op);
        if ($this->pos + $n <= $this->len && substr($this->expr, $this->pos, $n) === $op) {
            $this->pos += $n;
            return true;
        }
        return false;
    }

    private function parseOr()
    {
        $value = $this->parseXor();
        while (true) {
            $this->step();
            if ($this->matchOp('||') || $this->matchKeyword('or')) {
                $right = $this->parseXor();
                $value = ((bool)$value || (bool)$right);
                continue;
            }
            break;
        }
        return $value;
    }

    private function parseXor()
    {
        $value = $this->parseAnd();
        while (true) {
            $this->step();
            if ($this->matchKeyword('xor')) {
                $right = $this->parseAnd();
                $value = ((bool)$value xor (bool)$right);
                continue;
            }
            break;
        }
        return $value;
    }

    private function parseAnd()
    {
        $value = $this->parseEquality();
        while (true) {
            $this->step();
            if ($this->matchOp('&&') || $this->matchKeyword('and')) {
                $right = $this->parseEquality();
                $value = ((bool)$value && (bool)$right);
                continue;
            }
            break;
        }
        return $value;
    }

    private function parseEquality()
    {
        $value = $this->parseRelational();
        while (true) {
            $this->step();
            $op = '';
            if ($this->matchOp('===')) {
                $op = '===';
            } elseif ($this->matchOp('!==')) {
                $op = '!==';
            } elseif ($this->matchOp('==')) {
                $op = '==';
            } elseif ($this->matchOp('!=')) {
                $op = '!=';
            } elseif ($this->matchOp('<>')) {
                $op = '!=';
            } elseif ($this->matchSingleEquals()) {
                $op = '==';
            }
            if ($op === '') {
                break;
            }
            $right = $this->parseRelational();
            switch ($op) {
                case '===':
                    $value = ($value === $right);
                    break;
                case '!==':
                    $value = ($value !== $right);
                    break;
                case '==':
                    $value = ($value == $right);
                    break;
                case '!=':
                    $value = ($value != $right);
                    break;
            }
        }
        return $value;
    }

    /** 单个 = 按历史模板语义视作 ==（不影响 >=、<=、!=、==） */
    private function matchSingleEquals()
    {
        $this->skipWs();
        if ($this->pos < $this->len && $this->expr[$this->pos] === '=') {
            $next = ($this->pos + 1 < $this->len) ? $this->expr[$this->pos + 1] : '';
            if ($next !== '=') {
                $this->pos++;
                return true;
            }
        }
        return false;
    }

    private function parseRelational()
    {
        $value = $this->parseAdditive();
        while (true) {
            $this->step();
            $op = '';
            if ($this->matchOp('<=')) {
                $op = '<=';
            } elseif ($this->matchOp('>=')) {
                $op = '>=';
            } elseif ($this->matchOp('<')) {
                $op = '<';
            } elseif ($this->matchOp('>')) {
                $op = '>';
            }
            if ($op === '') {
                break;
            }
            $right = $this->parseAdditive();
            switch ($op) {
                case '<=':
                    $value = ($value <= $right);
                    break;
                case '>=':
                    $value = ($value >= $right);
                    break;
                case '<':
                    $value = ($value < $right);
                    break;
                case '>':
                    $value = ($value > $right);
                    break;
            }
        }
        return $value;
    }

    private function parseAdditive()
    {
        $value = $this->parseMultiplicative();
        while (true) {
            $this->step();
            if ($this->matchOp('+')) {
                $value = $value + $this->parseMultiplicative();
                continue;
            }
            if ($this->matchOp('-')) {
                $value = $value - $this->parseMultiplicative();
                continue;
            }
            break;
        }
        return $value;
    }

    private function parseMultiplicative()
    {
        $value = $this->parseUnary();
        while (true) {
            $this->step();
            if ($this->matchOp('*')) {
                $value = $value * $this->parseUnary();
                continue;
            }
            if ($this->matchOp('/')) {
                $divisor = $this->parseUnary();
                if ($divisor == 0) {
                    throw new SeaTemplateExprException('division by zero');
                }
                $value = $value / $divisor;
                continue;
            }
            if ($this->matchOp('%')) {
                $divisor = intval($this->parseUnary());
                if ($divisor === 0) {
                    throw new SeaTemplateExprException('modulo by zero');
                }
                $value = intval($value) % $divisor;
                continue;
            }
            break;
        }
        return $value;
    }

    private function parseUnary()
    {
        $this->step();
        if ($this->matchOp('!') || $this->matchKeyword('not')) {
            return !(bool)$this->parseUnary();
        }
        if ($this->matchOp('-')) {
            $v = $this->parseUnary();
            if (is_array($v) || is_object($v)) {
                throw new SeaTemplateExprException('invalid unary operand');
            }
            return -$v;
        }
        if ($this->matchOp('+')) {
            $v = $this->parseUnary();
            if (is_array($v) || is_object($v)) {
                throw new SeaTemplateExprException('invalid unary operand');
            }
            return +$v;
        }
        return $this->parsePrimary();
    }

    private function parsePrimary()
    {
        $this->step();
        if ($this->depth++ > self::MAX_DEPTH) {
            throw new SeaTemplateExprException('nesting too deep');
        }
        try {
            $this->skipWs();
            if ($this->pos >= $this->len) {
                throw new SeaTemplateExprException('unexpected end');
            }
            $c = $this->expr[$this->pos];

            if ($c === '(') {
                $this->pos++;
                $value = $this->parseOr();
                $this->skipWs();
                if ($this->pos >= $this->len || $this->expr[$this->pos] !== ')') {
                    throw new SeaTemplateExprException('missing closing parenthesis');
                }
                $this->pos++;
                return $value;
            }

            if ($c === "'" || $c === '"') {
                return $this->parseString($c);
            }

            if ($c >= '0' && $c <= '9' || ($c === '.' && $this->pos + 1 < $this->len && $this->expr[$this->pos + 1] >= '0' && $this->expr[$this->pos + 1] <= '9')) {
                return $this->parseNumber();
            }

            $word = $this->readWord();
            if ($word === '') {
                throw new SeaTemplateExprException('unexpected character');
            }
            $lower = strtolower($word);

            if ($lower === 'true') {
                return true;
            }
            if ($lower === 'false') {
                return false;
            }
            if ($lower === 'null') {
                return null;
            }

            if ($this->isNextParen()) {
                $this->pos++; // (
                $args = $this->parseArgs();
                return $this->callFunction($lower, $args);
            }

            // 裸标识符（含函数名裸出现）统一按字符串字面量处理
            return $word;
        } finally {
            $this->depth--;
        }
    }

    private function parseArgs()
    {
        $args = array();
        $this->skipWs();
        if ($this->pos < $this->len && $this->expr[$this->pos] === ')') {
            $this->pos++;
            return $args;
        }
        while (true) {
            $args[] = $this->parseOr();
            $this->skipWs();
            if ($this->pos >= $this->len) {
                throw new SeaTemplateExprException('unterminated argument list');
            }
            $c = $this->expr[$this->pos];
            if ($c === ',') {
                $this->pos++;
                continue;
            }
            if ($c === ')') {
                $this->pos++;
                return $args;
            }
            throw new SeaTemplateExprException('invalid argument list');
        }
    }

    private function parseString($quote)
    {
        $this->pos++; // opening quote
        $out = '';
        while ($this->pos < $this->len) {
            $c = $this->expr[$this->pos++];
            if ($c === '\\' && $this->pos < $this->len) {
                $escaped = $this->expr[$this->pos++];
                if ($escaped === '\\' || $escaped === $quote) {
                    $out .= $escaped;
                } elseif ($quote === '"') {
                    if ($escaped === 'n') {
                        $out .= "\n";
                    } elseif ($escaped === 'r') {
                        $out .= "\r";
                    } elseif ($escaped === 't') {
                        $out .= "\t";
                    } else {
                        $out .= '\\' . $escaped;
                    }
                } else {
                    $out .= '\\' . $escaped;
                }
                continue;
            }
            if ($c === $quote) {
                return $out;
            }
            $out .= $c;
        }
        throw new SeaTemplateExprException('unterminated string');
    }

    private function parseNumber()
    {
        $rest = substr($this->expr, $this->pos);
        if (!preg_match('/^(?:\d+(?:\.\d+)?|\.\d+)/', $rest, $m)) {
            throw new SeaTemplateExprException('invalid number');
        }
        $this->pos += strlen($m[0]);
        return (strpos($m[0], '.') !== false) ? (float)$m[0] : (int)$m[0];
    }

    private function callFunction($name, $args)
    {
        $count = count($args);
        switch ($name) {
            case 'array':
                return $args;
            case 'empty':
                if ($count !== 1) {
                    throw new SeaTemplateExprException('empty() expects 1 argument');
                }
                return empty($args[0]);
            case 'isset':
                if ($count !== 1) {
                    throw new SeaTemplateExprException('isset() expects 1 argument');
                }
                return $args[0] !== null;
        }

        if (!in_array($name, self::$functions, true)) {
            throw new SeaTemplateExprException('function not allowed: ' . $name);
        }

        switch ($name) {
            case 'time':
                if ($count !== 0) {
                    throw new SeaTemplateExprException('time() expects 0 arguments');
                }
                return time();
            case 'date':
                if ($count < 1 || $count > 2) {
                    throw new SeaTemplateExprException('date() expects 1-2 arguments');
                }
                $ts = ($count === 2) ? (int)$args[1] : time();
                return date((string)$args[0], $ts);
            case 'trim':
                if ($count < 1 || $count > 2) {
                    throw new SeaTemplateExprException('trim() expects 1-2 arguments');
                }
                $chars = ($count === 2) ? (string)$args[1] : " \t\n\r\0\x0B";
                return trim((string)$args[0], $chars);
            case 'count':
                if ($count !== 1 || (!is_array($args[0]) && !($args[0] instanceof Countable))) {
                    throw new SeaTemplateExprException('count() expects an array');
                }
                return count($args[0]);
            case 'in_array':
                if ($count !== 2 || !is_array($args[1])) {
                    throw new SeaTemplateExprException('in_array() expects (needle, array)');
                }
                return in_array($args[0], $args[1]);
            case 'intval':
                if ($count !== 1 || is_array($args[0])) {
                    throw new SeaTemplateExprException('intval() expects a scalar');
                }
                return intval($args[0]);
            case 'floatval':
                if ($count !== 1 || is_array($args[0])) {
                    throw new SeaTemplateExprException('floatval() expects a scalar');
                }
                return floatval($args[0]);
            case 'strval':
                if ($count !== 1 || is_array($args[0])) {
                    throw new SeaTemplateExprException('strval() expects a scalar');
                }
                return (string)$args[0];
            case 'defined':
                if ($count !== 1) {
                    throw new SeaTemplateExprException('defined() expects 1 argument');
                }
                return defined((string)$args[0]);
            case 'substr':
                if ($count < 2 || $count > 3) {
                    throw new SeaTemplateExprException('substr() expects 2-3 arguments');
                }
                $start = (int)$args[1];
                if ($count === 3) {
                    return substr((string)$args[0], $start, (int)$args[2]);
                }
                return substr((string)$args[0], $start);
            case 'strlen':
                if ($count !== 1) {
                    throw new SeaTemplateExprException('strlen() expects 1 argument');
                }
                return strlen((string)$args[0]);
            case 'strtolower':
                if ($count !== 1) {
                    throw new SeaTemplateExprException('strtolower() expects 1 argument');
                }
                return strtolower((string)$args[0]);
            case 'strtoupper':
                if ($count !== 1) {
                    throw new SeaTemplateExprException('strtoupper() expects 1 argument');
                }
                return strtoupper((string)$args[0]);
            case 'abs':
                if ($count !== 1 || is_array($args[0])) {
                    throw new SeaTemplateExprException('abs() expects a number');
                }
                return is_int($args[0]) ? abs($args[0]) : abs((float)$args[0]);
            case 'cn_substr':
                if ($count < 1 || $count > 3 || !function_exists('cn_substr')) {
                    throw new SeaTemplateExprException('cn_substr() invalid call');
                }
                $start = ($count === 3) ? (int)$args[2] : 0;
                return cn_substr((string)$args[0], (int)($args[1] ?? 0), $start);
            case 'ceil':
                if ($count !== 1 || is_array($args[0])) {
                    throw new SeaTemplateExprException('ceil() expects a number');
                }
                return ceil((float)$args[0]);
            case 'floor':
                if ($count !== 1 || is_array($args[0])) {
                    throw new SeaTemplateExprException('floor() expects a number');
                }
                return floor((float)$args[0]);
        }
        throw new SeaTemplateExprException('function not allowed');
    }
}

if (!function_exists('seacms_tpl_escape')) {
    /**
     * 模板用户数据输出转义：HTML 实体 + 花括号实体化，避免被 parseIf 当作条件标签解析。
     */
    function seacms_tpl_escape($value)
    {
        $value = htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        return str_replace(array('{', '}'), array('&#123;', '&#125;'), $value);
    }
}
