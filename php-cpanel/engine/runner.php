<?php

require_once __DIR__ . '/expressions.php';

class Runner
{
    private const NODE_CLASSES = [
        'n8n-nodes-base.set' => 'SetNode',
        'n8n-nodes-base.if' => 'IfNode',
        'n8n-nodes-base.switch' => 'SwitchNode',
        'n8n-nodes-base.httpRequest' => 'HttpRequestNode',
        'n8n-nodes-base.code' => 'CodeNode',
        'n8n-nodes-base.mysql' => 'MysqlNode',
        'n8n-nodes-base.emailSend' => 'EmailNode',
        'n8n-nodes-base.noOp' => 'NoOpNode',
        'n8n-nodes-base.merge' => 'MergeNode',
        'n8n-nodes-base.webhook' => 'WebhookNode',
        'n8n-nodes-base.scheduleTrigger' => 'ScheduleNode',
        'n8n-nodes-base.manualTrigger' => 'ManualTriggerNode',
    ];

    public function run(int $workflowId, string $mode, array $inputItems = [], ?string $startNodeName = null): array
    {
        $stmt = db()->prepare('SELECT * FROM workflows WHERE id = ?');
        $stmt->execute([$workflowId]);
        $wf = $stmt->fetch();
        if (!$wf) {
            throw new RuntimeException('Workflow not found');
        }
        $nodes = json_decode($wf['nodes'], true) ?: [];
        $connections = json_decode($wf['connections'], true) ?: [];

        $ins = db()->prepare('INSERT INTO executions (workflow_id, status, mode, data) VALUES (?, ?, ?, ?)');
        $ins->execute([$workflowId, 'running', $mode, json_encode(['input' => $inputItems])]);
        $executionId = (int) db()->lastInsertId();

        $ctx = [
            'executionId' => $executionId,
            'workflowId' => $workflowId,
            'workflowName' => $wf['name'],
            'nodeOutputs' => [],
        ];

        $name = 'workflow';
        $items = $inputItems;
        try {
            $byName = [];
            foreach ($nodes as $n) {
                $byName[$n['name']] = $n;
            }
            if ($startNodeName !== null) {
                $stack = [[$startNodeName, $inputItems]];
            } else {
                $hasIncoming = [];
                foreach ($connections as $targets) {
                    foreach (($targets['main'] ?? []) as $group) {
                        foreach ($group as $t) {
                            $hasIncoming[$t['node']] = true;
                        }
                    }
                }
                $stack = [];
                foreach ($nodes as $n) {
                    if (!isset($hasIncoming[$n['name']])) {
                        $stack[] = [$n['name'], $inputItems];
                    }
                }
                if (!$stack) {
                    throw new RuntimeException('No start node found');
                }
            }

            while ($stack) {
                [$name, $items] = array_pop($stack);
                if (!isset($byName[$name])) {
                    throw new RuntimeException("Unknown node: $name");
                }
                $node = $byName[$name];
                $class = self::NODE_CLASSES[$node['type']] ?? null;
                if ($class === null) {
                    throw new RuntimeException('Node type not implemented: ' . $node['type']);
                }
                $file = __DIR__ . '/nodes/' . $class . '.php';
                if (!file_exists($file)) {
                    throw new RuntimeException("Executor missing: $class");
                }
                require_once $file;
                $executor = new $class();
                $outputs = $executor->execute($items, $node['parameters'] ?? [], $ctx, $node);
                $ctx['nodeOutputs'][$name] = $outputs[0] ?? [];
                $this->record($executionId, $name, $items, $outputs, 'success', null);
                $outs = $connections[$name]['main'] ?? [];
                foreach ($outputs as $idx => $outItems) {
                    foreach (($outs[$idx] ?? []) as $target) {
                        $stack[] = [$target['node'], $outItems];
                    }
                }
            }

            db()->prepare("UPDATE executions SET status='success', finished_at=NOW(), data=? WHERE id=?")
                ->execute([json_encode(['nodeOutputs' => $ctx['nodeOutputs']]), $executionId]);
            $status = 'success';
        } catch (Throwable $e) {
            $this->record($executionId, $name, $items, [], 'error', $e->getMessage());
            db()->prepare("UPDATE executions SET status='error', finished_at=NOW(), error=? WHERE id=?")
                ->execute([$e->getMessage(), $executionId]);
            $status = 'error';
        }

        return ['execution_id' => $executionId, 'status' => $status];
    }

    private function record(int $executionId, string $nodeName, array $in, array $out, string $status, ?string $error): void
    {
        $flat = [];
        foreach ($out as $group) {
            foreach ($group as $it) {
                $flat[] = $it;
            }
        }
        $stmt = db()->prepare('INSERT INTO execution_data (execution_id, node_name, json_in, json_out, status, error, finished_at) VALUES (?,?,?,?,?,?,NOW())');
        $stmt->execute([$executionId, $nodeName, json_encode($in), json_encode($flat), $status, $error]);
    }
}
