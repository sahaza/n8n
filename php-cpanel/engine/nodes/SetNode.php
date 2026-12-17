<?php

class SetNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $out = [];
        foreach ($items as $item) {
            $itemCtx = $ctx + ['json' => $item['json'] ?? []];
            $json = is_array($item['json'] ?? null) ? $item['json'] : [];
            $values = $params['values']['values'] ?? ($params['assignments']['assignments'] ?? []);
            foreach ($values as $v) {
                if (!isset($v['name']) || $v['name'] === '') {
                    continue;
                }
                $json[$v['name']] = Expressions::resolve($v['value'] ?? null, $itemCtx);
            }
            $out[] = ['json' => $json];
        }
        return [$out];
    }
}
