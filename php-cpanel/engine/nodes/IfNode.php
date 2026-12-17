<?php

require_once __DIR__ . '/ConditionHelper.php';

class IfNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $conds = $params['conditions']['conditions'] ?? [];
        $combine = $params['conditions']['options']['combineOperation'] ?? 'AND';
        $true = [];
        $false = [];
        foreach ($items as $item) {
            $itemCtx = $ctx + ['json' => $item['json'] ?? []];
            if (ConditionHelper::checkAll($conds, $combine, $itemCtx)) {
                $true[] = $item;
            } else {
                $false[] = $item;
            }
        }
        return [$true, $false];
    }
}
