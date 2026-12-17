<?php

require_once __DIR__ . '/ConditionHelper.php';

class SwitchNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $rules = $params['rules']['rules'] ?? [];
        $fallback = $params['rules']['options']['fallbackOutput'] ?? 'none';
        $outputs = [];
        foreach ($items as $item) {
            $itemCtx = $ctx + ['json' => $item['json'] ?? []];
            $target = null;
            foreach ($rules as $idx => $rule) {
                if (isset($rule['conditions']) && is_array($rule['conditions'])) {
                    if (ConditionHelper::checkAll($rule['conditions'], 'AND', $itemCtx)) {
                        $target = $rule['outputIndex'] ?? $rule['output'] ?? $idx;
                        break;
                    }
                } elseif (ConditionHelper::check($rule, $itemCtx)) {
                    $target = $rule['outputIndex'] ?? $rule['output'] ?? $idx;
                    break;
                }
            }
            if ($target === null) {
                if ($fallback === 'none' || $fallback === null || $fallback === '') {
                    continue;
                }
                $target = is_numeric($fallback) ? (int) $fallback : count($rules);
            }
            $target = max(0, (int) $target);
            $outputs[$target] = $outputs[$target] ?? [];
            $outputs[$target][] = $item;
        }
        $max = $rules ? max(array_keys($outputs) ?: [0]) : 0;
        $out = [];
        for ($i = 0; $i <= max($max, count($rules) - 1, 0); $i++) {
            $out[] = $outputs[$i] ?? [];
        }
        return $out ?: [[]];
    }
}
