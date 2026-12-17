<?php

if (php_sapi_name() !== 'cli') {
    exit("CLI only\n");
}

$root = dirname(__DIR__);
if (!file_exists($root . '/config.php')) {
    exit("Not installed. Run install.php first.\n");
}
require $root . '/config.php';
require $root . '/includes/db.php';
require $root . '/includes/crypto.php';
require $root . '/includes/cron_expr.php';
require $root . '/engine/runner.php';

$fail = 0;
function ok(bool $cond, string $label): void
{
    global $fail;
    if ($cond) {
        echo "PASS  $label\n";
    } else {
        echo "FAIL  $label\n";
        $fail++;
    }
}

ok(Expressions::resolve('{{ $json.a.b }}', ['json' => ['a' => ['b' => 42]]]) === 42, 'expr $json.a.b returns typed value');
ok(Expressions::resolve('Hello {{ $json.name }}!', ['json' => ['name' => 'Bob']]) === 'Hello Bob!', 'expr inline interpolation');
ok(Expressions::resolve('{{ $node["A"].json.v }}', ['nodeOutputs' => ['A' => [['json' => ['v' => 7]]]]]) === 7, 'expr $node["A"].json.v');
ok(Expressions::resolve(5, []) === 5, 'expr non-string passthrough');
ok(Expressions::resolve('=true', []) === true, 'expr =true literal');
ok(Expressions::resolve(['x' => '{{ $json.n }}'], ['json' => ['n' => 3]]) === ['x' => 3], 'expr deep resolve in arrays');

$quarter = (int) (floor(time() / 900) * 900);
ok(cron_matches('*/15 * * * *', $quarter), 'cron */15 matches quarter hour');
ok(!cron_matches('*/15 * * * *', $quarter + 60), 'cron */15 rejects non-quarter minute');
ok(cron_matches('0 0 * * *', strtotime('today 00:00')), 'cron daily midnight');
ok(cron_next('*/15 * * * *', $quarter + 60) === $quarter + 900, 'cron_next advances one step');

ok(encrypt_data('secret') !== 'secret' && decrypt_data(encrypt_data('secret')) === 'secret', 'crypto round-trip');

$nodes = [
    ['id' => 't1', 'name' => 'Start', 'type' => 'n8n-nodes-base.manualTrigger', 'typeVersion' => 1, 'position' => [0, 0], 'parameters' => new stdClass()],
    ['id' => 't2', 'name' => 'Set1', 'type' => 'n8n-nodes-base.set', 'typeVersion' => 3, 'position' => [200, 0], 'parameters' => ['values' => ['values' => [['name' => 'n', 'value' => 5], ['name' => 'label', 'value' => 'five']]]]],
    ['id' => 't3', 'name' => 'If1', 'type' => 'n8n-nodes-base.if', 'typeVersion' => 2, 'position' => [400, 0], 'parameters' => ['conditions' => ['options' => ['combineOperation' => 'AND'], 'conditions' => [['value1' => '{{ $json.n }}', 'operation' => 'gte', 'value2' => 1]]]]],
    ['id' => 't4', 'name' => 'Yes', 'type' => 'n8n-nodes-base.set', 'typeVersion' => 3, 'position' => [600, -100], 'parameters' => ['values' => ['values' => [['name' => 'branch', 'value' => 'yes']]]]],
    ['id' => 't5', 'name' => 'No', 'type' => 'n8n-nodes-base.set', 'typeVersion' => 3, 'position' => [600, 100], 'parameters' => ['values' => ['values' => [['name' => 'branch', 'value' => 'no']]]]],
];
$connections = [
    'Start' => ['main' => [[['node' => 'Set1', 'type' => 'main', 'index' => 0]]]],
    'Set1' => ['main' => [[['node' => 'If1', 'type' => 'main', 'index' => 0]]]],
    'If1' => ['main' => [
        [['node' => 'Yes', 'type' => 'main', 'index' => 0]],
        [['node' => 'No', 'type' => 'main', 'index' => 0]],
    ]],
];

$stmt = db()->prepare('INSERT INTO workflows (name, active, nodes, connections) VALUES (?,?,?,?)');
$stmt->execute(['__test__', 1, json_encode($nodes), json_encode($connections)]);
$wfId = (int) db()->lastInsertId();

$runner = new Runner();
$res = $runner->run($wfId, 'manual', [['json' => new stdClass()]]);
ok($res['status'] === 'success', 'e2e workflow runs with status success');

$d = db()->prepare('SELECT node_name, json_out, status FROM execution_data WHERE execution_id = ? ORDER BY id');
$d->execute([$res['execution_id']]);
$byNode = [];
foreach ($d->fetchAll() as $r) {
    $byNode[$r['node_name']] = $r;
}
$yesOut = json_decode($byNode['Yes']['json_out'] ?? '[]', true);
ok(($yesOut[0]['json']['branch'] ?? null) === 'yes', 'If true-branch receives item (branch=yes)');
ok(($byNode['No']['json_out'] ?? '') === '[]', 'If false-branch empty');
ok(($byNode['Set1']['json_out'][0]['json']['label'] ?? null) === 'five', 'Set node writes parameter');

$badNodes = [['id' => 'b1', 'name' => 'Broken', 'type' => 'n8n-nodes-base.doesNotExist', 'typeVersion' => 1, 'position' => [0, 0], 'parameters' => []]];
$stmt = db()->prepare('INSERT INTO workflows (name, active, nodes, connections) VALUES (?,?,?,?)');
$stmt->execute(['__test_bad__', 1, json_encode($badNodes), '{}']);
$badWfId = (int) db()->lastInsertId();
$res2 = $runner->run($badWfId, 'manual', [['json' => new stdClass()]]);
ok($res2['status'] === 'error', 'unknown node type yields error status');

db()->prepare('DELETE FROM workflows WHERE id IN (?,?)')->execute([$wfId, $badWfId]);
echo "cleaned up test workflows\n";

echo $fail === 0 ? "ALL TESTS PASSED\n" : "$fail TEST(S) FAILED\n";
exit($fail === 0 ? 0 : 1);
