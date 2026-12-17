<?php

$root = __DIR__;
$configPath = $root . '/config.php';
$alreadyInstalled = file_exists($configPath) && str_contains(file_get_contents($configPath), "define('INSTALLED', true)");

$errors = [];
$done = false;

if (!$alreadyInstalled && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost = trim($_POST['db_host'] ?? '');
    $dbName = trim($_POST['db_name'] ?? '');
    $dbUser = trim($_POST['db_user'] ?? '');
    $dbPass = $_POST['db_pass'] ?? '';
    $adminEmail = trim($_POST['admin_email'] ?? '');
    $adminPass = $_POST['admin_pass'] ?? '';

    if ($dbHost === '' || $dbName === '' || $dbUser === '' || $adminEmail === '' || $adminPass === '') {
        $errors[] = 'All fields are required.';
    } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid admin email.';
    } else {
        try {
            $pdo = new PDO(
                'mysql:host=' . $dbHost . ';charset=utf8mb4',
                $dbUser,
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $dbName) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo->exec('USE `' . str_replace('`', '', $dbName) . '`');

            $schema = file_get_contents($root . '/schema.sql');
            foreach (array_filter(array_map('trim', explode(";\n", $schema))) as $statement) {
                $pdo->exec($statement);
            }

            $key = bin2hex(random_bytes(32));
            $appUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
                . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/install.php'), '/');

            $config = "<?php\n\n"
                . 'define(\'DB_HOST\', ' . var_export($dbHost, true) . ");\n"
                . 'define(\'DB_NAME\', ' . var_export($dbName, true) . ");\n"
                . 'define(\'DB_USER\', ' . var_export($dbUser, true) . ");\n"
                . 'define(\'DB_PASS\', ' . var_export($dbPass, true) . ");\n"
                . 'define(\'ENCRYPTION_KEY\', ' . var_export($key, true) . ");\n"
                . 'define(\'APP_URL\', ' . var_export($appUrl, true) . ");\n"
                . "define('INSTALLED', true);\n";
            file_put_contents($configPath, $config);
            chmod($configPath, 0600);

            $stmt = $pdo->prepare('INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)');
            $stmt->execute([$adminEmail, password_hash($adminPass, PASSWORD_DEFAULT), 'admin']);

            $done = true;
        } catch (Throwable $e) {
            $errors[] = 'Installation failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Automate - Installation</title>
<style>
body{font-family:system-ui,sans-serif;max-width:520px;margin:40px auto;padding:0 16px;color:#222}
h1{font-size:22px}label{display:block;margin:12px 0 4px;font-weight:600}
input{width:100%;padding:8px;box-sizing:border-box;border:1px solid #ccc;border-radius:6px}
button{margin-top:16px;padding:10px 18px;background:#ea4b71;color:#fff;border:0;border-radius:6px;font-size:15px;cursor:pointer}
.error{background:#fdecea;border:1px solid #f5c6c0;padding:10px;border-radius:6px;margin:12px 0;color:#a12718}
.ok{background:#e8f6ec;border:1px solid #bfe6c9;padding:10px;border-radius:6px;margin:12px 0;color:#1c6b32}
</style>
</head>
<body>
<h1>Automate - Installation</h1>
<?php if ($alreadyInstalled): ?>
<p class="ok">Already installed. Delete <code>install.php</code> for security.</p>
<?php elseif ($done): ?>
<p class="ok">Installation complete. <a href="app/">Open the app</a>. For security, delete <code>install.php</code> now.</p>
<?php else: ?>
<?php foreach ($errors as $e): ?><p class="error"><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
<form method="post">
<label>Database host</label><input name="db_host" value="localhost" required>
<label>Database name</label><input name="db_name" required>
<label>Database user</label><input name="db_user" required>
<label>Database password</label><input type="password" name="db_pass">
<label>Admin email</label><input type="email" name="admin_email" required>
<label>Admin password</label><input type="password" name="admin_pass" required>
<button type="submit">Install</button>
</form>
<?php endif; ?>
</body>
</html>
