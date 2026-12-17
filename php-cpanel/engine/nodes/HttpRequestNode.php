<?php

class HttpRequestNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $out = [];
        foreach ($items as $item) {
            $itemCtx = $ctx + ['json' => $item['json'] ?? []];
            $p = Expressions::resolve($params, $itemCtx);
            $method = strtoupper($p['method'] ?? 'GET');
            $url = (string) ($p['url'] ?? '');
            if ($url === '') {
                throw new RuntimeException('HTTP Request: url is empty');
            }
            $options = is_array($p['options'] ?? null) ? $p['options'] : [];

            $query = $options['query']['parameters'] ?? ($p['queryParameters']['parameters'] ?? []);
            foreach ($query as $q) {
                if (!isset($q['name']) || $q['name'] === '') {
                    continue;
                }
                $url .= (str_contains($url, '?') ? '&' : '?') . urlencode($q['name']) . '=' . urlencode((string) ($q['value'] ?? ''));
            }

            $headers = [];
            $headerParams = $options['headers']['parameters'] ?? ($p['headerParameters']['parameters'] ?? []);
            foreach ($headerParams as $h) {
                if (!isset($h['name']) || $h['name'] === '') {
                    continue;
                }
                $headers[] = $h['name'] . ': ' . ($h['value'] ?? '');
            }

            $credId = $p['credentialId'] ?? null;
            if ($credId) {
                $stmt = db()->prepare('SELECT type, data FROM credentials WHERE id = ?');
                $stmt->execute([(int) $credId]);
                $credRow = $stmt->fetch();
                if (!$credRow) {
                    throw new RuntimeException("Credential #$credId not found");
                }
                $cred = json_decode(decrypt_data($credRow['data']), true) ?: [];
                if ($credRow['type'] === 'httpBasicAuth') {
                    $headers[] = 'Authorization: Basic ' . base64_encode(($cred['user'] ?? '') . ':' . ($cred['password'] ?? ''));
                } elseif ($credRow['type'] === 'httpHeaderAuth') {
                    $headers[] = ($cred['headerName'] ?? 'X-API-Key') . ': ' . ($cred['headerValue'] ?? '');
                }
            }

            $body = null;
            if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                $bodyType = $options['bodyContentType'] ?? ($options['body']['type'] ?? null);
                if ($bodyType === 'json' || (isset($p['body']) && is_array($p['body']))) {
                    $body = json_encode($p['body'] ?? null);
                    $headers[] = 'Content-Type: application/json';
                } elseif (isset($p['body']) && is_string($p['body']) && $p['body'] !== '') {
                    $body = $p['body'];
                }
            }

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $resp = curl_exec($ch);
            if ($resp === false) {
                $err = curl_error($ch);
                curl_close($ch);
                throw new RuntimeException('HTTP error: ' . $err);
            }
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $decoded = json_decode($resp, true);
            $json = $decoded !== null ? $decoded : ['response' => $resp, 'statusCode' => $status];
            $out[] = ['json' => $json];
        }
        return [$out];
    }
}
