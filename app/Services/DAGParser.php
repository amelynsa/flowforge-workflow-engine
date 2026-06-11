<?php

namespace App\Services;

class DAGParser
{
    public function validate(array $workflow): bool
    {
        return !$this->hasCycle($workflow);
    }

    public function topologicalSort(array $workflow): array
    {
        $nodes = $workflow['nodes'] ?? [];
        $edges = $workflow['edges'] ?? [];

        $graph = [];
        $inDegree = [];

        foreach ($nodes as $node) {
            if (!isset($node['id'])) continue;

            $graph[$node['id']] = [];
            $inDegree[$node['id']] = 0;
        }

        foreach ($edges as $edge) {
            if (!isset($edge['from'], $edge['to'])) continue;

            $graph[$edge['from']][] = $edge['to'];

            if (!isset($inDegree[$edge['to']])) {
                $inDegree[$edge['to']] = 0;
            }

            if (!isset($inDegree[$edge['from']])) {
                $inDegree[$edge['from']] = 0;
            }

            $inDegree[$edge['to']]++;
        }

        $queue = array_keys(array_filter($inDegree, fn($deg) => $deg === 0));
        $result = [];

        while (!empty($queue)) {
            $current = array_shift($queue);
            $result[] = $current;

            foreach ($graph[$current] ?? [] as $neighbor) {
                $inDegree[$neighbor]--;

                if ($inDegree[$neighbor] === 0) {
                    $queue[] = $neighbor;
                }
            }
        }

        return $result;
    }

    public function hasCycle(array $workflow): bool
    {
        $nodes = $workflow['nodes'] ?? [];
        $edges = $workflow['edges'] ?? [];

        $graph = [];
        $inDegree = [];

        foreach ($nodes as $node) {
            if (!isset($node['id'])) continue;

            $graph[$node['id']] = [];
            $inDegree[$node['id']] = 0;
        }

        foreach ($edges as $edge) {
            if (!isset($edge['from'], $edge['to'])) continue;

            $graph[$edge['from']][] = $edge['to'];

            if (!isset($inDegree[$edge['to']])) {
                $inDegree[$edge['to']] = 0;
            }

            if (!isset($inDegree[$edge['from']])) {
                $inDegree[$edge['from']] = 0;
            }

            $inDegree[$edge['to']]++;
        }

        $queue = array_keys(array_filter($inDegree, fn($deg) => $deg === 0));
        $visited = 0;

        while (!empty($queue)) {
            $current = array_shift($queue);
            $visited++;

            foreach ($graph[$current] ?? [] as $neighbor) {
                $inDegree[$neighbor]--;

                if ($inDegree[$neighbor] === 0) {
                    $queue[] = $neighbor;
                }
            }
        }

        return $visited !== count($inDegree);
    }
}