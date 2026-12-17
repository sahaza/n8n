<?php

class NoOpNode
{
    public function execute(array $items, array $params, array $ctx, array $node): array
    {
        return [$items];
    }
}
