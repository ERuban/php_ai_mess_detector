<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Parallel\Strategy;

use AiMessDetector\Analysis\Parallel\IpcChannel;
use RuntimeException;
use Throwable;

/**
 * Parallel execution strategy using pcntl_fork.
 *
 * Forks worker processes to execute batches in parallel.
 * Only available on Unix-like systems with PCNTL extension.
 */
final class PcntlForkStrategy implements ParallelStrategyInterface
{
    public function isAvailable(): bool
    {
        return \function_exists('pcntl_fork')
            && \function_exists('pcntl_waitpid')
            && \function_exists('pcntl_wifexited')
            && \function_exists('pcntl_wexitstatus')
            && \function_exists('pcntl_wifsignaled')
            && \function_exists('pcntl_wtermsig');
    }

    public function execute(array $batches, callable $processor): array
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
