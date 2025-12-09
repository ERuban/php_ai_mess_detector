<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy;

use SplFileInfo;

/**
 * Strategy for executing parallel collection of metrics.
 *
 * Different implementations may use different parallelization mechanisms:
 * - PcntlForkStrategy: uses pcntl_fork (Unix only)
 * - SequentialStrategy: fallback for systems without fork support
 */
interface ParallelStrategyInterface
{
    /**
     * Checks if this strategy is available on the current system.
     */
    public function isAvailable(): bool;

    /**
     * Executes the processor function on batches of files in parallel.
     *
     * @template T
     *
     * @param list<list<SplFileInfo>> $batches Files grouped into batches for workers
     * @param callable(list<SplFileInfo>): list<T> $processor Function to process each batch
     *
     * @return list<T> Merged results from all workers
     */
    public function execute(array $batches, callable $processor): array;
}
