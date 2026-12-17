<?php

function cron_field_values(string $field, int $min, int $max): array
{
    $values = [];
    foreach (explode(',', $field) as $part) {
        $step = 1;
        if (str_contains($part, '/')) {
            [$part, $step] = explode('/', $part, 2);
            $step = max(1, (int) $step);
        }
        if ($part === '*' || $part === '') {
            $from = $min;
            $to = $max;
        } elseif (str_contains($part, '-')) {
            [$from, $to] = array_map('intval', explode('-', $part, 2));
        } else {
            $from = (int) $part;
            $to = str_contains($field, '/') ? $max : $from;
        }
        for ($i = $from; $i <= $to; $i += $step) {
            $values[] = $i;
        }
    }
    return array_values(array_unique($values));
}

function cron_matches(string $expr, int $ts): bool
{
    $fields = preg_split('/\s+/', trim($expr));
    if (count($fields) !== 5) {
        return false;
    }
    [$min, $hour, $dom, $mon, $dow] = $fields;
    $t = getdate($ts);
    $checks = [
        [$min, $t['minutes'], 0, 59],
        [$hour, $t['hours'], 0, 23],
        [$dom, $t['mday'], 1, 31],
        [$mon, $t['mon'], 1, 12],
        [$dow, (int) $t['wday'], 0, 6],
    ];
    $domRestricted = $dom !== '*';
    $dowRestricted = $dow !== '*';
    foreach ($checks as $i => [$field, $val, $lo, $hi]) {
        $isDomOrDow = $i === 2 || $i === 4;
        if ($domRestricted && $dowRestricted && $isDomOrDow) {
            continue;
        }
        if (!in_array($val, cron_field_values($field, $lo, $hi), true)) {
            return false;
        }
    }
    if ($domRestricted && $dowRestricted) {
        $domOk = in_array($t['mday'], cron_field_values($dom, 1, 31), true);
        $dowOk = in_array((int) $t['wday'], cron_field_values($dow, 0, 6), true);
        return $domOk || $dowOk;
    }
    return true;
}

function cron_next(string $expr, int $from): int
{
    $ts = (int) floor($from / 60) * 60 + 60;
    $limit = $from + 366 * 24 * 3600;
    while ($ts <= $limit) {
        if (cron_matches($expr, $ts)) {
            return $ts;
        }
        $ts += 60;
    }
    return $limit;
}
