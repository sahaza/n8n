<?php

class MysqlNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $credId = $params['credentialId'] ?? null;
        if (!$credId) {
            throw new RuntimeException('MySQL: credentialId is required');
        }
        $cred = $this->loadCredential((int) $credId, 'mysql');
        $port = (int) ($cred['port'] ?? 3306);
        $pdo = new PDO(
            'mysql:host=' . $cred['host'] . ';port=' . $port . ';dbname=' . $cred['database'] . ';charset=utf8mb4',
            $cred['user'],
            $cred['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $out = [];
        foreach ($items as $item) {
            $itemCtx = $ctx + ['json' => $item['json'] ?? []];
            $p = Expressions::resolve($params, $itemCtx);
            $operation = $p['operation'] ?? 'executeQuery';
            if ($operation === 'executeQuery') {
                $query = trim((string) ($p['query'] ?? ''));
                if ($query === '') {
                    throw new RuntimeException('MySQL: empty query');
                }
                $stmt = $pdo->prepare($query);
                $stmt->execute();
                if (preg_match('/^\s*(select|show|describe|explain)\b/i', $query)) {
                    foreach ($stmt->fetchAll() as $row) {
                        $out[] = ['json' => $row];
                    }
                } else {
                    $out[] = ['json' => ['affectedRows' => $stmt->rowCount()]];
                }
            } elseif ($operation === 'insert') {
                $table = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($p['table'] ?? ''));
                $data = is_array($p['data'] ?? null) ? $p['data'] : (is_array($item['json'] ?? null) ? $item['json'] : []);
                if ($table === '' || !$data) {
                    throw new RuntimeException('MySQL insert: table and data are required');
                }
                $cols = array_map(fn ($k) => '`' . str_replace('`', '', $k) . '`', array_keys($data));
                $ph = implode(',', array_fill(0, count($data), '?'));
                $stmt = $pdo->prepare("INSERT INTO `$table` (" . implode(',', $cols) . ") VALUES ($ph)");
                $stmt->execute(array_values($data));
                $out[] = ['json' => ['insertId' => (int) $pdo->lastInsertId(), 'affectedRows' => $stmt->rowCount()]];
            } else {
                throw new RuntimeException('MySQL: unsupported operation ' . $operation);
            }
        }
        return [$out];
    }

    private function loadCredential(int $id, string $type): array
    {
        $stmt = db()->prepare('SELECT type, data FROM credentials WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || $row['type'] !== $type) {
            throw new RuntimeException("Credential #$id not found or wrong type (expected $type)");
        }
        return json_decode(decrypt_data($row['data']), true) ?: [];
    }
}
