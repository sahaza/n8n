<?php

$root = __DIR__;
if (!file_exists($root . '/config.php')) {
    http_response_code(500);
    echo 'Not installed';
    exit;
}
require $root . '/config.php';
require $root . '/includes/db.php';
require $root . '/includes/cron_expr.php';
require $root . '/engine/runner.php';

header('Content-Type: application/json');

$path = $_GET['path'] ?? trim($_SERVER['PATH_INFO'] ?? '', '/');
if ($path === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Missing webhook path']);
    exit;
}

$stmt = db()->prepare('SELECT * FROM webhooks WHERE path = ? AND active = 1');
$stmt->execute([$path]);
$hook = $stmt->fetch();
if (!$hook) {
    http_response_code(404);
    echo json_encode(['error' => 'Webhook not found']);
    exit;
}

if ($hook['secret_hash']) {
    $secret = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '';
    if (!hash_equals($hook['secret_hash'], hash('sha256', $secret))) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid secret']);
        exit;
    }
}

if (strtoupper($hook['method']) !== 'ANY' && strtoupper($_SERVER['REQUEST_METHOD']) !== strtoupper($hook['method'])) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$stmt = db()->prepare('SELECT * FROM workflows WHERE id = ?');
$stmt->execute([$hook['workflow_id']]);
$wf = $stmt->fetch();
if (!$wf || !$wf['active']) {
    http_response_code(404);
    echo json_encode(['error' => 'Workflow not active']);
    exit;
}

$nodes = json_decode($wf['nodes'], true) ?: [];
$startNode = null;
foreach ($nodes as $n) {
    if ((string) $n['id'] === (string) $hook['node_id']) {
        $startNode = $n['name'];
        break;
    }
}
if ($startNode === null) {
    http_response_code(500);
    echo json_encode(['error' => 'Webhook node missing in workflow']);
    exit;
}

$rawBody = file_get_contents('php://input');
$headers = function_exists('getallheaders') ? getallheaders() : [];
$decoded = json_decode($rawBody, true);
$input = [[
    'json' => [
        'method' => $_SERVER['REQUEST_METHOD'],
        'path' => $path,
        'query' => $_GET,
        'headers' => $headers,
        'body' => $decoded !== null ? $decoded : $rawBody,
    ],
]];

$runner = new Runner();
$result = $runner->run((int) $wf['id'], 'webhook', $input, $startNode);
echo json_encode($result);
