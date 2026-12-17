<?php

function encrypt_data(string $plain): string
{
    $key = hex2bin(ENCRYPTION_KEY);
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $cipher);
}

function decrypt_data(string $payload): string
{
    $key = hex2bin(ENCRYPTION_KEY);
    $raw = base64_decode($payload, true);
    if ($raw === false || strlen($raw) < 17) {
        throw new RuntimeException('Invalid encrypted payload');
    }
    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($plain === false) {
        throw new RuntimeException('Decryption failed');
    }
    return $plain;
}
