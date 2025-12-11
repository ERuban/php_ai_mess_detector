<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Parallel\Strategy;

use AiMessDetector\Analysis\Collection\FileProcessingResult;
use AiMessDetector\Analysis\Collection\Strategy\ExecutionStrategyInterface;
use AiMessDetector\Analysis\Collection\Strategy\ParallelCapableInterface;
use AiMessDetector\Infrastructure\Parallel\FileProcessingTask;
use Amp\Future;
use Amp\Parallel\Worker\ContextWorkerPool;
use Amp\Parallel\Worker\Execution;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SplFileInfo;
use Throwable;

/**
 * Parallel execution strategy using amphp/parallel.
 *
 * Uses amphp/parallel's worker pool for true parallel processing.
 * Automatically selects best transport (ext-parallel threads or pcntl fork).
 *
 * Key features:
 * - Worker pool with configurable worker count
 * - Automatic fallback to sequential for small file sets
 * - Configurable minimum files threshold for parallelization
 * - AST caching support in workers
 *
 * @see https://github.com/amphp/parallel
 */
final class AmphpParallelStrategy implements ExecutionStrategyInterface, ParallelCapableInterface
{
    /**
     * Default minimum number of files to enable parallelization.
     * For smaller file sets, sequential processing is more efficient.
     */
    private const int DEFAULT_MIN_FILES_FOR_PARALLEL = 10;

    private int $workerCount = 4;
    private int $minFilesForParallel = self::DEFAULT_MIN_FILES_FOR_PARALLEL;
    private ?string $projectRoot = null;
    private ?string $cacheDir = null;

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
     * Sets the minimum number of files required to enable parallelization.
     *
     * @param int $minFiles Minimum file count (default: 10)
     */
    public function setMinFilesForParallel(int $minFiles): void
    {
        $this->minFilesForParallel = max(1, $minFiles);
    }

    /**
     * Sets the project root directory (required for worker bootstrap).
     *
     * @param string $projectRoot Absolute path to project root
     */
    public function setProjectRoot(string $projectRoot): void
    {
        $this->projectRoot = $projectRoot;
    }

    /**
     * Sets the cache directory for AST caching in workers.
     *
     * @param string|null $cacheDir Cache directory or null to disable caching
     */
    public function setCacheDir(?string $cacheDir): void
    {
        $this->cacheDir = $cacheDir;
    }

    /**
     * Execute processing for files.
     *
     * @param list<SplFileInfo> $files
     * @param callable(SplFileInfo): mixed $processor Processor function (returns FileProcessingResult in production)
     *
     * @return list<mixed>
     */
    public function execute(array $files, callable $processor, bool $canParallelize = true): array
    {
        // Fallback to sequential if parallelization is not possible
        if (!$canParallelize || $files === []) {
            return $this->executeSequential($files, $processor);
        }

        // Check minimum files threshold
        if (\count($files) < $this->minFilesForParallel) {
            $this->logger->debug(
                'AmphpParallelStrategy: file count below threshold, using sequential',
                ['files_count' => \count($files), 'threshold' => $this->minFilesForParallel],
            );

            return $this->executeSequential($files, $processor);
        }

        // Check if project root is set
        if ($this->projectRoot === null) {
            $this->logger->warning(
                'AmphpParallelStrategy: project root not set, using sequential fallback',
            );

            return $this->executeSequential($files, $processor);
        }

        // Check if parallel processing is available
        if (!$this->isAvailable()) {
            $this->logger->info(
                'AmphpParallelStrategy: parallel not available, using sequential fallback',
            );

            return $this->executeSequential($files, $processor);
        }

        return $this->executeParallel($files);
    }

    /**
     * Executes files in parallel using amphp/parallel worker pool.
     *
     * @param list<SplFileInfo> $files
     *
     * @return list<mixed> Returns list of FileProcessingResult
     */
    private function executeParallel(array $files): array
    {
        // Assertion: projectRoot must be set (checked in execute() before calling this method)
        \assert($this->projectRoot !== null, 'projectRoot must be set before calling executeParallel');

        $this->logger->info(
            'AmphpParallelStrategy: starting parallel processing',
            [
                'files_count' => \count($files),
                'workers' => $this->workerCount,
            ],
        );

        // Create worker pool
        $pool = new ContextWorkerPool($this->workerCount);

        try {
            // Submit all tasks
            $executions = [];
            foreach ($files as $file) {
                $task = new FileProcessingTask(
                    filePath: $file->getPathname(),
                    projectRoot: $this->projectRoot,
                    cacheDir: $this->cacheDir,
                );
                $executions[] = $pool->submit($task);
            }

            // Await all results
            /** @var list<Future<FileProcessingResult>> $futures */
            $futures = array_map(
                static fn(Execution $execution): Future => $execution->getFuture(),
                $executions,
            );

            /** @var list<FileProcessingResult> $results */
            $results = Future\await($futures);

            return $results;
        } catch (Throwable $e) {
            $this->logger->error(
                'AmphpParallelStrategy: parallel processing failed, results may be incomplete',
                ['error' => $e->getMessage()],
            );

            throw $e;
        } finally {
            // Always shutdown the pool
            $pool->shutdown();
        }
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
