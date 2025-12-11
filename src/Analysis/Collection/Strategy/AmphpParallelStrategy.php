<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy;

use Amp\Parallel\Worker\ContextWorkerPool;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SplFileInfo;

/**
 * Parallel execution strategy using amphp/parallel.
 *
 * Uses amphp/parallel's worker pool for true parallel processing.
 * Automatically selects best transport (ext-parallel threads or pcntl fork).
 *
 * @see https://github.com/amphp/parallel
 */
final class AmphpParallelStrategy implements ExecutionStrategyInterface, ParallelCapableInterface
{
    private int $workerCount = 4;
    private bool $fallbackLogged = false;

    public function __construct(
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function isAvailable(): bool
    {
        // Check if amphp/parallel is installed
        if (!class_exists(ContextWorkerPool::class)) {
            return false;
        }

        // amphp/parallel requires either ext-parallel or pcntl
        return \extension_loaded('parallel') || \function_exists('pcntl_fork');
    }

    public function isParallelAvailable(): bool
    {
        return $this->isAvailable();
    }

    public function setWorkerCount(int $count): void
    {
        $this->workerCount = max(1, $count);
    }

    public function getWorkerCount(): int
    {
        return $this->workerCount;
    }

    /**
     * Execute processing for files.
     *
     * @param list<SplFileInfo> $files
     * @param callable(SplFileInfo): mixed $processor
     *
     * @return list<mixed>
     */
    public function execute(array $files, callable $processor, bool $canParallelize = true): array
    {
        // Fallback to sequential if parallelization is not possible
        if (!$canParallelize || $files === []) {
            return $this->executeSequential($files, $processor);
        }

        // TODO: Implement parallel execution via amphp/parallel
        // This is MVP - fallback to sequential for now
        // Full implementation requires bootstrap file to initialize DI container in workers
        if (!$this->fallbackLogged) {
            $this->logger->info(
                'AmphpParallelStrategy: using sequential fallback (parallel execution not yet implemented)',
                ['workers_configured' => $this->workerCount, 'files_count' => \count($files)],
            );
            $this->fallbackLogged = true;
        }

        return $this->executeSequential($files, $processor);
    }

    /**
     * Executes files sequentially (fallback).
     *
     * @param list<SplFileInfo> $files
     * @param callable(SplFileInfo): mixed $processor
     *
     * @return list<mixed>
     */
    private function executeSequential(array $files, callable $processor): array
    {
        $results = [];

        foreach ($files as $file) {
            $results[] = $processor($file);
        }

        return $results;
    }
}
