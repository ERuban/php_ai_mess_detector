<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Parallel\Strategy;

/**
 * Sequential execution strategy.
 *
 * Fallback for systems without fork support or when parallel execution is disabled.
 * Processes batches sequentially in the same process.
 */
final class SequentialStrategy implements ParallelStrategyInterface
{
    public function isAvailable(): bool
    {
        // Always available - this is the fallback strategy
        return true;
    }

    public function execute(array $batches, callable $processor): array
    {
        $results = [];

        foreach ($batches as $batch) {
            $batchResults = $processor($batch);
            foreach ($batchResults as $result) {
                $results[] = $result;
            }
        }

        return $results;
    }
}
