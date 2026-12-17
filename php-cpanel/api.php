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

    default:
        respond(['error' => 'Unknown route'], 404);
}
