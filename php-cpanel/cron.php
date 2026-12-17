<?php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = __DIR__;
if (!file_exists($root . '/config.php')) {
    exit("Not installed\n");
}
require $root . '/config.php';
require $root . '/includes/db.php';
require $root . '/includes/cron_expr.php';
require $root . '/engine/runner.php';

$now = time();
$rows = db()->query('SELECT * FROM schedules WHERE active = 1')->fetchAll();
foreach ($rows as $s) {
    $next = $s['next_run'] ? strtotime($s['next_run']) : 0;
    if ($next > $now) {
        continue;
    }
    $stmt = db()->prepare('SELECT * FROM workflows WHERE id = ? AND active = 1');
    $stmt->execute([$s['workflow_id']]);
    $wf = $stmt->fetch();
    if ($wf) {
        $nodes = json_decode($wf['nodes'], true) ?: [];
        foreach ($nodes as $n) {
            if ($n['type'] === 'n8n-nodes-base.scheduleTrigger') {
                $runner = new Runner();
                $runner->run((int) $wf['id'], 'schedule', [['json' => ['triggeredAt' => date('c', $now)]]], $n['name']);
                break;
            }
        }
    }
    $newNext = date('Y-m-d H:i:s', cron_next($s['cron_expr'], $now));
    $upd = db()->prepare('UPDATE schedules SET last_run = NOW(), next_run = ? WHERE id = ?');
    $upd->execute([$newNext, $s['id']]);
}
echo 'cron ok: ' . count($rows) . " schedule(s) checked\n";
