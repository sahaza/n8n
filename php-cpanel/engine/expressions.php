<?php

class Expressions
{
    public static function resolve($value, array $ctx)
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::resolve($v, $ctx);
            }
            return $out;
        }
        if (!is_string($value)) {
            return $value;
        }
        if (preg_match('/^=(.+)$/s', $value, $m)) {
            return self::evalExpr(trim($m[1]), $ctx);
        }
        if (substr_count($value, '{{') === 1 && substr_count($value, '}}') === 1
            && preg_match('/^\{\{(.+)\}\}$/s', $value, $m)) {
            return self::evalExpr(trim($m[1]), $ctx);
        }
        return preg_replace_callback('/\{\{(.+?)\}\}/s', function ($m) use ($ctx) {
            $v = self::evalExpr(trim($m[1]), $ctx);
            if ($v === null) {
                return '';
            }
            if (is_scalar($v)) {
                return (string) $v;
            }
            return json_encode($v);
        }, $value);
    }

    public static function evalExpr(string $expr, array $ctx)
    {
        $expr = trim($expr);
        if ($expr === '$json') {
            return $ctx['json'] ?? [];
        }
        if ($expr === '$now') {
            return date('c');
        }
        if ($expr === '$execution.id') {
            return $ctx['executionId'] ?? null;
        }
        if ($expr === '$workflow.id') {
            return $ctx['workflowId'] ?? null;
        }
        if ($expr === '$workflow.name') {
            return $ctx['workflowName'] ?? null;
        }
        if (preg_match('/^\$node\["([^"]+)"\](.*)$/s', $expr, $m)) {
            $outputs = $ctx['nodeOutputs'][$m[1]] ?? null;
            if ($outputs === null) {
                return null;
            }
            $rest = $m[2];
            if ($rest === '') {
                return $outputs;
            }
            if ($rest === '.json') {
                return $outputs[0]['json'] ?? null;
            }
            if ($rest === '.json.all') {
                return array_map(fn ($i) => $i['json'] ?? null, $outputs);
            }
            if (str_starts_with($rest, '.json')) {
                return self::getPath($outputs[0]['json'] ?? null, substr($rest, 5));
            }
            return null;
        }
        if (str_starts_with($expr, '$json')) {
            return self::getPath($ctx['json'] ?? null, substr($expr, 5));
        }
        if (is_numeric($expr)) {
            return $expr + 0;
        }
        if ($expr === 'true') {
            return true;
        }
        if ($expr === 'false') {
            return false;
        }
        if ($expr === 'null') {
            return null;
        }
        if (strlen($expr) >= 2 && $expr[0] === "'" && substr($expr, -1) === "'") {
            return stripcslashes(substr($expr, 1, -1));
        }
        return $expr;
    }

    private static function getPath($data, string $path)
    {
        $path = trim($path);
        if ($path === '') {
            return $data;
        }
        preg_match_all(
            '/\[\s*"([^"]+)"\s*\]|\[\s*\'([^\']+)\'\s*\]|\[\s*(\d+)\s*\]|\.([A-Za-z_][\w]*)|([A-Za-z_$][\w$]*)/',
            $path,
            $mm,
            PREG_SET_ORDER
        );
        foreach ($mm as $tok) {
            $key = $tok[1] !== '' ? $tok[1]
                : ($tok[2] !== '' ? $tok[2]
                : ($tok[3] !== '' ? (int) $tok[3]
                : ($tok[4] !== '' ? $tok[4] : $tok[5])));
            if ($data === null || !is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }
        return $data;
    }
}
