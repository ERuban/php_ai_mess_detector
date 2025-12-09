<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy;

use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Parallel execution strategy using pcntl_fork.
 *
 * Forks worker processes to execute batches in parallel.
 * Only available on Unix-like systems with PCNTL extension.
 */
final class PcntlForkStrategy implements ExecutionStrategyInterface, ParallelStrategyInterface
{
    private int $workerCount = 4;

    public function setWorkerCount(int $count): void
    {
        $this->workerCount = max(1, $count);
    }

    public function isParallelAvailable(): bool
    {
        return $this->isAvailable();
    }

    public function isAvailable(): bool
    {
        return \function_exists('pcntl_fork')
            && \function_exists('pcntl_waitpid')
            && \function_exists('pcntl_wifexited')
            && \function_exists('pcntl_wexitstatus')
            && \function_exists('pcntl_wifsignaled')
            && \function_exists('pcntl_wtermsig');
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

        /** @var list<SplFileInfo> $files */
        /** @var callable(SplFileInfo): mixed $processor */

        // New API - handle single files with optional parallelization
        if (!$canParallelize || $files === []) {
            return $this->executeSequential($files, $processor);
        }

        // Split files into batches for workers
        $batches = $this->createBatches($files, $this->workerCount);

        // Use batched execution
        return $this->executeBatched($batches, function (array $batch) use ($processor): array {
            $results = [];
            foreach ($batch as $file) {
                $results[] = $processor($file);
            }

            return $results;
        });
    }

    /**
     * Executes files sequentially (fallback when parallelization is disabled).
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
     * Creates batches from files for parallel processing.
     *
     * @param list<SplFileInfo> $files
     *
     * @return list<list<SplFileInfo>>
     */
    private function createBatches(array $files, int $workerCount): array
    {
        if ($files === []) {
            return [];
        }

        $totalFiles = \count($files);
        $batchSize = (int) ceil($totalFiles / $workerCount);
        $batchSize = max($batchSize, 1);

        return array_chunk($files, $batchSize);
    }

    /**
     * Executes batched processing (old API compatibility + internal use).
     *
     * @param list<list<mixed>> $batches
     * @param callable(list<mixed>): list<mixed> $processor
     *
     * @return list<mixed>
     */
    private function executeBatched(array $batches, callable $processor): array
    {
        if ($batches === []) {
            return [];
        }

        $channels = [];
        $pids = [];

        // Fork worker for each batch
        foreach ($batches as $i => $batch) {
            $channel = IpcChannel::create();
            $channels[$i] = $channel;

            $pid = pcntl_fork();

            if ($pid === -1) {
                // Fork failed - cleanup and throw
                $this->cleanupChannels($channels);
                throw new RuntimeException('Failed to fork worker process');
            }

            if ($pid === 0) {
                // Child process - execute batch and exit
                $this->executeInWorker($batch, $processor, $channel);
                exit(0); // Exit child process normally
            }

            // Parent process - store PID
            $pids[$i] = $pid;
        }

        // Parent: wait for all children and collect results
        return $this->collectResults($pids, $channels);
    }

    /**
     * Executes processor in worker process.
     *
     * @template T
     *
     * @param list<mixed> $batch
     * @param callable(list<mixed>): list<T> $processor
     */
    private function executeInWorker(array $batch, callable $processor, IpcChannel $channel): void
    {
        try {
            $result = $processor($batch);
            $channel->send($result);
            $channel->close();
        } catch (Throwable $e) {
            // Send error back to parent
            $channel->sendError($e->getMessage());
            $channel->close();
            exit(1); // Exit with error code
        }
    }

    /**
     * Collects results from all workers.
     *
     * @param array<int, int> $pids
     * @param array<int, IpcChannel> $channels
     *
     * @return list<mixed>
     */
    private function collectResults(array $pids, array $channels): array
    {
        $results = [];

        foreach ($pids as $i => $pid) {
            $status = 0;
            pcntl_waitpid($pid, $status);

            // Check if process exited normally
            if (!pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
                $this->cleanupChannels($channels);

                // Check if process was killed by signal
                if (pcntl_wifsignaled($status)) {
                    $signal = pcntl_wtermsig($status);
                    throw new RuntimeException("Worker $i was killed by signal $signal");
                }

                // Check for error message from worker
                $error = $channels[$i]->receiveError();
                $errorMsg = $error ?? 'Unknown error';

                throw new RuntimeException("Worker $i failed: $errorMsg");
            }

            // Receive results from worker
            $workerResults = $channels[$i]->receive();
            $channels[$i]->close();

            // Merge worker results
            if (\is_array($workerResults)) {
                foreach ($workerResults as $result) {
                    $results[] = $result;
                }
            }
        }

        return $results;
    }

    /**
     * Cleanup all IPC channels.
     *
     * @param array<int, IpcChannel> $channels
     */
    private function cleanupChannels(array $channels): void
    {
        foreach ($channels as $channel) {
            $channel->close();
        }
    }
}
