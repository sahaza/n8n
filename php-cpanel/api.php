<?php

$root = __DIR__;
if (!file_exists($root . '/config.php')) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Not installed. Run install.php first.']);
    exit;
}
require $root . '/config.php';
require $root . '/includes/db.php';
require $root . '/includes/crypto.php';
require $root . '/includes/auth.php';
require $root . '/includes/cron_expr.php';
require $root . '/engine/runner.php';

header('Content-Type: application/json');

$route = $_GET['route'] ?? 'ping';
$method = $_SERVER['REQUEST_METHOD'];
$body = json_decode(file_get_contents('php://input'), true) ?? [];

function respond(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function audit(?int $userId, string $action, ?string $entityType = null, ?string $entityId = null, $meta = null): void
{
    $stmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, meta) VALUES (?,?,?,?,?)');
    $stmt->execute([$userId, $action, $entityType, $entityId, $meta !== null ? json_encode($meta) : null]);
}

function sync_triggers(int $workflowId, array $nodes): void
{
    db()->prepare('DELETE FROM webhooks WHERE workflow_id = ?')->execute([$workflowId]);
    db()->prepare('DELETE FROM schedules WHERE workflow_id = ?')->execute([$workflowId]);
    foreach ($nodes as $n) {
        $params = $n['parameters'] ?? [];
        if ($n['type'] === 'n8n-nodes-base.webhook') {
            $path = $params['path'] ?? ('wh-' . $n['id']);
            $httpMethod = strtoupper($params['httpMethod'] ?? ($params['method'] ?? 'GET'));
            $stmt = db()->prepare('INSERT INTO webhooks (workflow_id, node_id, path, method, active) VALUES (?,?,?,?,1)');
            $stmt->execute([$workflowId, (string) $n['id'], $path, $httpMethod]);
        }
        if ($n['type'] === 'n8n-nodes-base.scheduleTrigger') {
            $cron = null;
            $interval = $params['rule']['interval'][0] ?? [];
            if (($interval['field'] ?? '') === 'cronExpression') {
                $cron = trim($interval['cronExpression'] ?? '');
            } elseif (($interval['field'] ?? '') === 'minutes') {
                $cron = '*/' . max(1, (int) ($interval['minutes'] ?? 1)) . ' * * * *';
            } elseif (($interval['field'] ?? '') === 'hours') {
                $cron = '0 */' . max(1, (int) ($interval['hours'] ?? 1)) . ' * * *';
            } elseif (($interval['field'] ?? '') === 'days') {
                $cron = '0 0 * * *';
            }
            if ($cron) {
                $next = date('Y-m-d H:i:s', cron_next($cron, time()));
                $stmt = db()->prepare('INSERT INTO schedules (workflow_id, cron_expr, next_run, active) VALUES (?,?,?,1)');
                $stmt->execute([$workflowId, $cron, $next]);
            }
        }
    }
}

switch ($route) {
    case 'ping':
        respond(['ok' => true, 'installed' => (bool) INSTALLED]);

    case 'login':
        if ($method !== 'POST') {
            respond(['error' => 'Method not allowed'], 405);
        }
        $email = trim($body['email'] ?? '');
        $password = (string) ($body['password'] ?? '');
        if (!login_user($email, $password)) {
            respond(['error' => 'Invalid credentials'], 401);
        }
        respond(['ok' => true, 'user' => current_user()]);

    case 'logout':
        logout_user();
        respond(['ok' => true]);

    case 'me':
        respond(['user' => current_user()]);

    case 'workflows':
        require_login();
        $rows = db()->query('SELECT id, name, active, created_at, updated_at FROM workflows ORDER BY updated_at DESC')->fetchAll();
        respond(['workflows' => $rows]);

    case 'workflow.get':
        require_login();
        $stmt = db()->prepare('SELECT * FROM workflows WHERE id = ?');
        $stmt->execute([(int) ($_GET['id'] ?? 0)]);
        $wf = $stmt->fetch();
        if (!$wf) {
            respond(['error' => 'Not found'], 404);
        }
        respond(['workflow' => $wf]);

    case 'workflow.save':
        $user = require_login();
        if ($method !== 'POST') {
            respond(['error' => 'Method not allowed'], 405);
        }
        $name = trim($body['name'] ?? '');
        $nodes = $body['nodes'] ?? [];
        $connections = $body['connections'] ?? [];
        if ($name === '' || !is_array($nodes) || !is_array($connections)) {
            respond(['error' => 'name, nodes and connections are required'], 422);
        }
        $id = (int) ($body['id'] ?? 0);
        $active = !empty($body['active']) ? 1 : 0;
        $settings = isset($body['settings']) ? json_encode($body['settings']) : null;
        if ($id > 0) {
            $stmt = db()->prepare('UPDATE workflows SET name=?, active=?, nodes=?, connections=?, settings=?, updated_at=NOW() WHERE id=?');
            $stmt->execute([$name, $active, json_encode($nodes), json_encode($connections), $settings, $id]);
        } else {
            $stmt = db()->prepare('INSERT INTO workflows (name, active, nodes, connections, settings) VALUES (?,?,?,?,?)');
            $stmt->execute([$name, $active, json_encode($nodes), json_encode($connections), $settings]);
            $id = (int) db()->lastInsertId();
        }
        sync_triggers($id, $nodes);
        audit((int) $user['id'], 'workflow.save', 'workflow', (string) $id);
        respond(['ok' => true, 'id' => $id]);

    case 'workflow.delete':
        $user = require_login();
        $stmt = db()->prepare('DELETE FROM workflows WHERE id = ?');
        $stmt->execute([(int) ($_GET['id'] ?? 0)]);
        audit((int) $user['id'], 'workflow.delete', 'workflow', (string) ($_GET['id'] ?? 0));
        respond(['ok' => true]);

    case 'workflow.run':
        require_login();
        if ($method !== 'POST') {
            respond(['error' => 'Method not allowed'], 405);
        }
        $runner = new Runner();
        $result = $runner->run((int) ($body['id'] ?? 0), 'manual', [['json' => new stdClass()]]);
        respond($result);

    case 'executions':
        require_login();
        $wfId = (int) ($_GET['workflow_id'] ?? 0);
        $stmt = db()->prepare('SELECT id, workflow_id, status, mode, started_at, finished_at, error FROM executions WHERE workflow_id = ? ORDER BY started_at DESC LIMIT 100');
        $stmt->execute([$wfId]);
        respond(['executions' => $stmt->fetchAll()]);

    case 'execution':
        require_login();
        $stmt = db()->prepare('SELECT * FROM executions WHERE id = ?');
        $stmt->execute([(int) ($_GET['id'] ?? 0)]);
        $exec = $stmt->fetch();
        if (!$exec) {
            respond(['error' => 'Not found'], 404);
        }
        $d = db()->prepare('SELECT node_name, json_in, json_out, status, error, started_at, finished_at FROM execution_data WHERE execution_id = ? ORDER BY id');
        $d->execute([$exec['id']]);
        respond(['execution' => $exec, 'nodes' => $d->fetchAll()]);

    case 'credentials':
        require_login();
        $rows = db()->query('SELECT id, name, type, created_at, updated_at FROM credentials ORDER BY name')->fetchAll();
        respond(['credentials' => $rows]);

    case 'credential.save':
        $user = require_login();
        if ($method !== 'POST') {
            respond(['error' => 'Method not allowed'], 405);
        }
        $name = trim($body['name'] ?? '');
        $type = trim($body['type'] ?? '');
        $data = $body['data'] ?? null;
        if ($name === '' || $type === '' || !is_array($data)) {
            respond(['error' => 'name, type and data (object) are required'], 422);
        }
        $encrypted = encrypt_data(json_encode($data));
        $id = (int) ($body['id'] ?? 0);
        if ($id > 0) {
            $stmt = db()->prepare('UPDATE credentials SET name=?, type=?, data=?, updated_at=NOW() WHERE id=?');
            $stmt->execute([$name, $type, $encrypted, $id]);
        } else {
            $stmt = db()->prepare('INSERT INTO credentials (name, type, data) VALUES (?,?,?)');
            $stmt->execute([$name, $type, $encrypted]);
            $id = (int) db()->lastInsertId();
        }
        audit((int) $user['id'], 'credential.save', 'credential', (string) $id, ['name' => $name, 'type' => $type]);
        respond(['ok' => true, 'id' => $id]);

    case 'credential.delete':
        $user = require_login();
        $stmt = db()->prepare('DELETE FROM credentials WHERE id = ?');
        $stmt->execute([(int) ($_GET['id'] ?? 0)]);
        audit((int) $user['id'], 'credential.delete', 'credential', (string) ($_GET['id'] ?? 0));
        respond(['ok' => true]);

    default:
        respond(['error' => 'Unknown route'], 404);
}
