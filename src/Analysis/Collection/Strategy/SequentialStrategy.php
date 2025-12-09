<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy;

use SplFileInfo;

/**
 * Sequential execution strategy.
 *
 * Fallback for systems without fork support or when parallel execution is disabled.
 * Processes files sequentially in the same process.
 */
final class SequentialStrategy implements ExecutionStrategyInterface, ParallelStrategyInterface
{
    public function isParallelAvailable(): bool
    {
        // Sequential strategy - no parallel support
        return false;
    }

    public function isAvailable(): bool
    {
        // Always available - this is the fallback strategy
        return true;
    }

    /**
     * Execute processing for files or batches.
     *
     * @param list<SplFileInfo>|list<list<SplFileInfo>> $files
     * @param callable(SplFileInfo): mixed|callable(list<SplFileInfo>): list<mixed> $processor
     *
     * @return list<mixed>
     */
    public function execute(array $files, callable $processor, bool $canParallelize = true): array
    {
        // If this is old API call with batches (array of arrays)
        if ($this->isBatchedCall($files)) {
            /** @var list<list<SplFileInfo>> $files */
            /** @var callable(list<SplFileInfo>): list<mixed> $processor */
            return $this->executeBatched($files, $processor);
        }

        // New API - process files one by one
        $results = [];

        /** @var list<SplFileInfo> $files */
        foreach ($files as $file) {
            $results[] = $processor($file);
        }

        return $results;
    }

    /**
     * Checks if this is a batched call (old API).
     *
     * @param array<mixed> $files
     */
    private function isBatchedCall(array $files): bool
    {
        if ($files === []) {
            return false;
        }

        $first = reset($files);

        return \is_array($first);
    }

    /**
     * Executes batched processing (old API compatibility).
     *
     * @param list<list<mixed>> $batches
     * @param callable(list<mixed>): list<mixed> $processor
     *
     * @return list<mixed>
     */
    private function executeBatched(array $batches, callable $processor): array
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
