<?php

namespace App\Services;

class WorkflowExecutor
{
    public function run(array $nodes): array
    {
        set_time_limit(15);

        $results = [];

        foreach ($nodes as $node) {
            $results[$node] = $this->executeWithRetry($node);
        }

        return $results;
    }

    private function executeStep(string $step): string
    {
        usleep(200000); // simulate execution
        return "Executed: {$step}";
    }

    private function executeWithRetry(string $step): string
    {
        $maxRetries = 3;

        for ($i = 0; $i < $maxRetries; $i++) {
            try {
                return $this->executeStep($step);
            } catch (\Exception $e) {
                usleep(pow(2, $i) * 100000);
            }
        }

        throw new \Exception("Step failed: {$step}");
    }
}