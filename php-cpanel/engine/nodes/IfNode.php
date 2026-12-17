<?php

class IfNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $conds = $params['conditions']['conditions'] ?? [];
        $combine = strtoupper($params['conditions']['options']['combineOperation'] ?? 'AND');
        $true = [];
        $false = [];
        foreach ($items as $item) {
            $itemCtx = $ctx + ['json' => $item['json'] ?? []];
            if (!$conds) {
                $ok = true;
            } else {
                $ok = $combine === 'OR' ? false : true;
                foreach ($conds as $c) {
                    $r = $this->check($c, $itemCtx);
                    if ($combine === 'OR') {
                        if ($r) {
                            $ok = true;
                            break;
                        }
                    } elseif (!$r) {
                        $ok = false;
                        break;
                    }
                }
            }
            if ($ok) {
                $true[] = $item;
            } else {
                $false[] = $item;
            }
        }
        return [$true, $false];
    }

    private function check(array $c, array $ctx): bool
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
}
