<?php

class CodeNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        $enabled = db()->query("SELECT value FROM settings WHERE `key` = 'code_node_enabled'")->fetchColumn();
        if ($enabled !== '1') {
            throw new RuntimeException('Code node is disabled. Enable it via settings key code_node_enabled=1.');
        }
        $code = $params['code'] ?? ($params['jsCode'] ?? '');
        if (!is_string($code) || trim($code) === '') {
            throw new RuntimeException('Code node: empty code');
        }
        $fn = eval('return function (array $items, array $item, $json) { ' . $code . ' };');
        if (!is_callable($fn)) {
            throw new RuntimeException('Code node: code did not return a callable');
        }
        $result = $fn($items, ['json' => $items[0]['json'] ?? []], $items[0]['json'] ?? []);
        if (!is_array($result)) {
            $result = [['json' => $result]];
        }
        $normalized = [];
        foreach ($result as $r) {
            $normalized[] = isset($r['json']) ? $r : ['json' => $r];
        }
        return [$normalized];
    }
}
