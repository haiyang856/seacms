#!/usr/bin/env php
<?php
/**
 * Read-only payment/card reconciliation.
 * Usage: php include/crons/finance_reconcile.php [--stale=86400] [--limit=1000]
 * Exit: 0 no anomalies, 1 usage/database error, 2 anomalies found.
 * No automatic balance repair is performed.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
if (!defined('sea_INC')) {
    $_SERVER['SCRIPT_NAME'] = '/cli-finance-reconcile.php';
    require dirname(__DIR__, 2) . '/include/common.php';
}

$stale = 86400;
$limit = 1000;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (preg_match('/^--stale=(\d+)$/', $arg, $m)) $stale = max(60, intval($m[1]));
    elseif (preg_match('/^--limit=(\d+)$/', $arg, $m)) $limit = min(10000, max(1, intval($m[1])));
    else { fwrite(STDERR, "Unknown argument: {$arg}\n"); exit(1); }
}

/**
 * Fetch a bounded set of anomaly rows using the project DB connection.
 */
function finance_reconcile_rows($sql)
{
    global $dsql;
    $rows = [];
    $dsql->SetQuery($sql);
    $dsql->Execute('finance_reconcile');
    while ($row = $dsql->GetArray('finance_reconcile', MYSQLI_ASSOC)) {
        $rows[] = array_filter($row, function ($key) { return !is_int($key); }, ARRAY_FILTER_USE_KEY);
    }
    return $rows;
}

$cutoff = time() - $stale;
$anomalies = [];
$checks = [
    'stale_pending_order' => "SELECT orderno,uid,channel,amount,addtime FROM sea_paylog
        WHERE status=0 AND addtime>0 AND addtime<{$cutoff} AND channel<>'card'
        ORDER BY id ASC LIMIT {$limit}",
    'used_card_without_valid_log' => "SELECT c.id AS card_id,c.uid,c.paylog_id FROM sea_cck c
        LEFT JOIN sea_paylog p ON p.id=c.paylog_id
        WHERE c.status='1' AND c.uid>0 AND (
            c.paylog_id=0 OR p.id IS NULL OR p.status<>1 OR p.card_id<>c.id OR p.uid<>c.uid
        ) ORDER BY c.id ASC LIMIT {$limit}",
    'card_log_amount_or_link_mismatch' => "SELECT p.id AS paylog_id,p.orderno,p.uid,p.card_id,p.points,c.climit,c.paylog_id AS card_paylog_id
        FROM sea_paylog p INNER JOIN sea_cck c ON c.id=p.card_id
        WHERE p.channel='card' AND p.status=1 AND (
            c.status<>'1' OR c.uid<>p.uid OR c.paylog_id<>p.id OR c.climit<>p.points
        ) ORDER BY p.id ASC LIMIT {$limit}",
];

try {
    foreach ($checks as $type => $sql) {
        foreach (finance_reconcile_rows($sql) as $row) {
            $anomalies[] = ['type' => $type] + $row;
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Reconciliation query failed; no data was modified.\n");
    exit(1);
}

echo json_encode([
    'checked_at' => date('c'),
    'stale_before' => $cutoff,
    'limit_per_check' => $limit,
    'anomaly_count' => count($anomalies),
    'anomalies' => $anomalies,
    'note' => 'Read-only checks. Current member points are not a standalone ledger because spending and other adjustments also change them.'
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
exit(count($anomalies) > 0 ? 2 : 0);
