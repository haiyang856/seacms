<?php
/**
 * Small compatibility layer for transactional, parameter-bound writes.
 * It intentionally complements DB_MySQL rather than rewriting legacy queries.
 */

function sea_db_link($db = null)
{
    if ($db && is_object($db) && !empty($db->linkID)) {
        return $db->linkID;
    }
    if (!empty($GLOBALS['dsql']->linkID)) {
        return $GLOBALS['dsql']->linkID;
    }
    throw new RuntimeException('Database connection unavailable');
}

function sea_db_tx_begin($db = null)
{
    $link = sea_db_link($db);
    $depth = intval($GLOBALS['sea_db_tx_depth'] ?? 0);
    if ($depth === 0) {
        // Do not start WITH CONSISTENT SNAPSHOT here: withdrawal applications
        // lock the account row and then COUNT submissions; their post-lock read
        // must include the previous transaction's committed insert.
        if (!mysqli_begin_transaction($link)) {
            throw new RuntimeException('Unable to begin database transaction: ' . mysqli_errno($link));
        }
        $GLOBALS['sea_db_tx_depth'] = 1;
        return true;
    }
    $savepoint = 'sea_sp_' . ($depth + 1);
    if (!mysqli_query($link, 'SAVEPOINT ' . $savepoint)) {
        throw new RuntimeException('Unable to create transaction savepoint');
    }
    $GLOBALS['sea_db_tx_depth'] = $depth + 1;
    return true;
}

function sea_db_tx_commit($db = null)
{
    $link = sea_db_link($db);
    $depth = intval($GLOBALS['sea_db_tx_depth'] ?? 0);
    if ($depth <= 0) {
        throw new LogicException('No active database transaction');
    }
    if ($depth === 1) {
        if (!mysqli_commit($link)) {
            // Commit result unknown is deliberately surfaced to the caller; do not
            // blindly retry a non-idempotent write after this exception.
            throw new RuntimeException('Database commit failed: ' . mysqli_errno($link));
        }
        $GLOBALS['sea_db_tx_depth'] = 0;
        return true;
    }
    $savepoint = 'sea_sp_' . $depth;
    if (!mysqli_query($link, 'RELEASE SAVEPOINT ' . $savepoint)) {
        throw new RuntimeException('Unable to release transaction savepoint');
    }
    $GLOBALS['sea_db_tx_depth'] = $depth - 1;
    return true;
}

function sea_db_tx_rollback($db = null)
{
    $link = sea_db_link($db);
    $depth = intval($GLOBALS['sea_db_tx_depth'] ?? 0);
    if ($depth <= 0) return false;
    if ($depth === 1) {
        $ok = mysqli_rollback($link);
        $GLOBALS['sea_db_tx_depth'] = 0;
        return $ok;
    }
    $savepoint = 'sea_sp_' . $depth;
    $ok = mysqli_query($link, 'ROLLBACK TO SAVEPOINT ' . $savepoint);
    if ($ok) $ok = mysqli_query($link, 'RELEASE SAVEPOINT ' . $savepoint);
    $GLOBALS['sea_db_tx_depth'] = $depth - 1;
    return $ok;
}

function sea_db_in_transaction()
{
    return intval($GLOBALS['sea_db_tx_depth'] ?? 0) > 0;
}

/**
 * Execute a fixed SQL statement with bound parameters.
 * Types use mysqli notation: i, d, s, b.
 *
 * @return array{stmt:mysqli_stmt,affected_rows:int,insert_id:int,errno:int,sqlstate:string}
 */
function sea_db_execute($sql, $types = '', $params = [], $db = null)
{
    $link = sea_db_link($db);
    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
        throw new RuntimeException('Database prepare failed: ' . mysqli_errno($link));
    }
    if ($types !== '' && $params) {
        $bind = [$stmt, $types];
        foreach ($params as $i => $value) {
            $bind[] = &$params[$i];
        }
        if (!call_user_func_array('mysqli_stmt_bind_param', $bind)) {
            $errno = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);
            throw new RuntimeException('Database bind failed: ' . $errno);
        }
    }
    if (!mysqli_stmt_execute($stmt)) {
        $errno = mysqli_stmt_errno($stmt);
        $sqlstate = (string)mysqli_stmt_sqlstate($stmt);
        $error = new RuntimeException('Database execute failed: ' . $errno, $errno);
        $error->sqlstate = $sqlstate;
        mysqli_stmt_close($stmt);
        throw $error;
    }
    $result = [
        'stmt' => $stmt,
        'affected_rows' => intval(mysqli_stmt_affected_rows($stmt)),
        'insert_id' => intval(mysqli_stmt_insert_id($stmt)),
        'errno' => intval(mysqli_stmt_errno($stmt)),
        'sqlstate' => (string)mysqli_stmt_sqlstate($stmt),
    ];
    mysqli_stmt_close($stmt);
    return $result;
}

function sea_db_get_one($sql, $types = '', $params = [], $db = null)
{
    $link = sea_db_link($db);
    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
        throw new RuntimeException('Database prepare failed: ' . mysqli_errno($link));
    }
    if ($types !== '' && $params) {
        $bind = [$stmt, $types];
        foreach ($params as $i => $value) $bind[] = &$params[$i];
        call_user_func_array('mysqli_stmt_bind_param', $bind);
    }
    if (!mysqli_stmt_execute($stmt)) {
        $errno = mysqli_stmt_errno($stmt);
        mysqli_stmt_close($stmt);
        throw new RuntimeException('Database query failed: ' . $errno, $errno);
    }
    $meta = mysqli_stmt_result_metadata($stmt);
    if (!$meta) {
        mysqli_stmt_close($stmt);
        return null;
    }
    $fields = mysqli_fetch_fields($meta);
    $row = [];
    $bind = [];
    foreach ($fields as $field) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }
    call_user_func_array('mysqli_stmt_bind_result', array_merge([$stmt], $bind));
    $found = mysqli_stmt_fetch($stmt);
    mysqli_free_result($meta);
    mysqli_stmt_close($stmt);
    return $found === true ? $row : null;
}

function sea_db_is_duplicate($error)
{
    return ($error instanceof Throwable)
        && (intval($error->getCode()) === 1062 || (isset($error->sqlstate) && $error->sqlstate === '23000'));
}
