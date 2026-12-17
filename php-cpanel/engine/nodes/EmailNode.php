<?php

class EmailNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $out = [];
        foreach ($items as $item) {
            $itemCtx = $ctx + ['json' => $item['json'] ?? []];
            $p = Expressions::resolve($params, $itemCtx);
            $credId = $params['credentialId'] ?? null;
            if (!$credId) {
                throw new RuntimeException('Email: credentialId is required');
            }
            $stmt = db()->prepare('SELECT type, data FROM credentials WHERE id = ?');
            $stmt->execute([(int) $credId]);
            $row = $stmt->fetch();
            if (!$row || $row['type'] !== 'smtp') {
                throw new RuntimeException('Email: credential not found or not of type smtp');
            }
            $cred = json_decode(decrypt_data($row['data']), true) ?: [];

            $from = (string) ($p['from'] ?? '');
            $to = (string) ($p['to'] ?? '');
            $subject = (string) ($p['subject'] ?? '');
            $text = (string) ($p['text'] ?? '');
            if ($from === '' || $to === '') {
                throw new RuntimeException('Email: from and to are required');
            }
            $this->smtpSend(
                (string) ($cred['host'] ?? ''),
                (int) ($cred['port'] ?? 587),
                (string) ($cred['secure'] ?? 'tls'),
                (string) ($cred['user'] ?? ''),
                (string) ($cred['password'] ?? ''),
                $from,
                $to,
                $subject,
                $text
            );
            $out[] = ['json' => ['sent' => true, 'from' => $from, 'to' => $to, 'subject' => $subject]];
        }
        return [$out];
    }

    private function smtpSend(string $host, int $port, string $secure, string $user, string $pass, string $from, string $to, string $subject, string $text): void
    {
        if ($host === '') {
            throw new RuntimeException('SMTP: empty host');
        }
        $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host;
        $fp = @fsockopen($remote, $port, $errno, $errstr, 15);
        if (!$fp) {
            throw new RuntimeException("SMTP connect failed: $errstr ($errno)");
        }
        stream_set_timeout($fp, 20);
        $this->expect($fp, 220);
        $this->cmd($fp, 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), 250);
        if ($secure === 'tls') {
            $this->cmd($fp, 'STARTTLS', 220);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                throw new RuntimeException('SMTP: STARTTLS failed');
            }
            $this->cmd($fp, 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), 250);
        }
        if ($user !== '') {
            $this->cmd($fp, 'AUTH LOGIN', 334);
            $this->cmd($fp, base64_encode($user), 334);
            $this->cmd($fp, base64_encode($pass), 235);
        }
        $this->cmd($fp, 'MAIL FROM:<' . $from . '>', 250);
        foreach (array_map('trim', explode(',', $to)) as $rcpt) {
            if ($rcpt !== '') {
                $this->cmd($fp, 'RCPT TO:<' . $rcpt . '>', 250);
            }
        }
        $this->cmd($fp, 'DATA', 354);
        $headers = 'From: ' . $from . "\r\n"
            . 'To: ' . $to . "\r\n"
            . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
            . 'MIME-Version: 1.0' . "\r\n"
            . 'Content-Type: text/plain; charset=UTF-8' . "\r\n";
        $this->cmd($fp, $headers . "\r\n" . str_replace("\r\n", "\n", $text) . "\r\n.", 250);
        $this->cmd($fp, 'QUIT', 221);
        fclose($fp);
    }

    private function cmd($fp, string $cmd, int $expect): void
    {
        fwrite($fp, $cmd . "\r\n");
        $this->expect($fp, $expect);
    }

    private function expect($fp, int $code): void
    {
        $line = '';
        do {
            $line = fgets($fp, 515);
            if ($line === false) {
                throw new RuntimeException('SMTP: connection closed');
            }
        } while (strlen($line) >= 4 && $line[3] === '-');
        if ((int) substr($line, 0, 3) !== $code) {
            throw new RuntimeException("SMTP: expected $code, got: " . trim($line));
        }
    }
}
