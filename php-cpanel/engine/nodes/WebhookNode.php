<?php

class WebhookNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        return [$items];
    }
}
