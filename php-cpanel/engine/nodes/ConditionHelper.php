<?php

class ConditionHelper
{
    public static function check(array $c, array $ctx): bool
    {
        if (isset($c['leftValue'])) {
            $a = Expressions::resolve($c['leftValue'], $ctx);
            $b = Expressions::resolve($c['rightValue'] ?? null, $ctx);
            $op = $c['operator']['operation'] ?? 'eq';
        } else {
            $a = Expressions::resolve($c['value1'] ?? null, $ctx);
            $b = Expressions::resolve($c['value2'] ?? null, $ctx);
            $op = $c['operation'] ?? 'eq';
        }
        switch ($op) {
            case 'eq': return $a == $b;
            case 'ne':
            case 'neq': return $a != $b;
            case 'gt': return $a > $b;
            case 'lt': return $a < $b;
            case 'gte': return $a >= $b;
            case 'lte': return $a <= $b;
            case 'contains': return is_array($a) ? in_array($b, $a) : str_contains((string) $a, (string) $b);
            case 'notContains': return !(is_array($a) ? in_array($b, $a) : str_contains((string) $a, (string) $b));
            case 'startsWith': return str_starts_with((string) $a, (string) $b);
            case 'endsWith': return str_ends_with((string) $a, (string) $b);
            case 'isEmpty': return $a === null || $a === '' || (is_array($a) && count($a) === 0);
            case 'isNotEmpty': return !($a === null || $a === '' || (is_array($a) && count($a) === 0));
            default: return $a == $b;
        }
    }

    public static function checkAll(array $conds, string $combine, array $ctx): bool
    {
        if (!$conds) {
            return true;
        }
        $combine = strtoupper($combine ?: 'AND');
        $ok = $combine === 'OR' ? false : true;
        foreach ($conds as $c) {
            $r = self::check($c, $ctx);
            if ($combine === 'OR') {
                if ($r) {
                    return true;
                }
            } elseif (!$r) {
                return false;
            }
        }
        return $ok;
    }
}
