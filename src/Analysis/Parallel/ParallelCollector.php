<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Parallel;

use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Analysis\Collection\Strategy\ParallelStrategyInterface;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Exception\ParseException;
use AiMessDetector\Core\Metric\ClassMetricsProviderInterface;
use AiMessDetector\Core\Metric\MethodMetricsProviderInterface;
use AiMessDetector\Core\Metric\MetricBag;
use SplFileInfo;

/**
 * Parallel collector for metrics.
 *
 * Coordinates parallel collection of metrics from multiple files using a pluggable strategy.
 */
final class ParallelCollector
{
    private const DEFAULT_WORKERS = 4;
    private const MIN_FILES_FOR_PARALLEL = 10;

    public function __construct(
        private readonly CompositeCollector $collector,
        private readonly FileParserInterface $parser,
        private readonly ParallelStrategyInterface $strategy,
        private readonly int $workers = self::DEFAULT_WORKERS,
    ) {}

    /**
     * Collects metrics from files in parallel.
     *
     * @param list<SplFileInfo> $files
     *
     * @return list<FileCollectionResult>
     */
    public function collect(array $files): array
    {
        if ($files === []) {
            return [];
        }

        // Fall back to sequential for small file counts
        if (\count($files) < self::MIN_FILES_FOR_PARALLEL) {
            return $this->collectSequential($files);
        }

        // Fall back to sequential if strategy is not available
        if (!$this->strategy->isAvailable()) {
            return $this->collectSequential($files);
        }

        // Partition files into batches
        $batches = $this->partition($files, $this->workers);

        // Execute batches in parallel
        return $this->strategy->execute(
            $batches,
            fn(array $batch) => $this->processBatch($batch),
        );
    }

    /**
     * Collects metrics sequentially (fallback).
     *
     * @param list<SplFileInfo> $files
     *
     * @return list<FileCollectionResult>
     */
    private function collectSequential(array $files): array
    {
        return $this->processBatch($files);
    }

    /**
     * Processes a batch of files.
     *
     * This method is executed in worker processes.
     *
     * @param list<SplFileInfo> $files
     *
     * @return list<FileCollectionResult>
     */
    private function processBatch(array $files): array
    {
        $results = [];

        foreach ($files as $file) {
            try {
                // Reset collectors before processing new file
                $this->collector->reset();

                // Parse file
                $ast = $this->parser->parse($file);

                // Collect metrics
                $fileBag = $this->collector->collect($file, $ast);

                // Extract method-level metrics from collectors
                $methodMetrics = $this->extractMethodMetrics();

                // Extract class-level metrics from collectors
                $classMetrics = $this->extractClassMetrics();

                // Create result
                $results[] = new FileCollectionResult(
                    filePath: $file->getPathname(),
                    fileBag: $fileBag,
                    methodMetrics: $methodMetrics,
                    classMetrics: $classMetrics,
                );

                // Free AST memory immediately
                unset($ast);

                // Force garbage collection to reduce memory pressure
                if (gc_enabled()) {
                    gc_collect_cycles();
                }
            } catch (ParseException) {
                // Skip files that cannot be parsed
                // Errors are handled at higher level
                continue;
            }
        }

        return $results;
    }

    /**
     * Extracts method-level metrics from collectors.
     *
     * @return array<string, array{symbolPath: \AiMessDetector\Core\Violation\SymbolPath, metrics: MetricBag, line: int}>
     */
    private function extractMethodMetrics(): array
    {
        $methodMetrics = [];

        foreach ($this->collector->getCollectors() as $collector) {
            if ($collector instanceof MethodMetricsProviderInterface) {
                foreach ($collector->getMethodsWithMetrics() as $methodWithMetrics) {
                    $symbolPath = $methodWithMetrics->getSymbolPath();

                    // Skip closures and other symbols without stable identity
                    if ($symbolPath === null) {
                        continue;
                    }

                    $key = $this->symbolPathToKey($symbolPath);
                    $methodMetrics[$key] = [
                        'symbolPath' => $symbolPath,
                        'metrics' => $methodWithMetrics->metrics,
                        'line' => $methodWithMetrics->line,
                    ];
                }
            }
        }

        return $methodMetrics;
    }

    /**
     * Extracts class-level metrics from collectors.
     *
     * @return array<string, array{symbolPath: \AiMessDetector\Core\Violation\SymbolPath, metrics: MetricBag, line: int}>
     */
    private function extractClassMetrics(): array
    {
        $classMetrics = [];

        foreach ($this->collector->getCollectors() as $collector) {
            if ($collector instanceof ClassMetricsProviderInterface) {
                foreach ($collector->getClassesWithMetrics() as $classWithMetrics) {
                    $key = $this->symbolPathToKey($classWithMetrics->getSymbolPath());
                    $classMetrics[$key] = [
                        'symbolPath' => $classWithMetrics->getSymbolPath(),
                        'metrics' => $classWithMetrics->metrics,
                        'line' => $classWithMetrics->line,
                    ];
                }
            }
        }

        return $classMetrics;
    }

    /**
     * Converts SymbolPath to unique string key.
     */
    private function symbolPathToKey(\AiMessDetector\Core\Violation\SymbolPath $symbolPath): string
    {
        $parts = [];

        if ($symbolPath->namespace !== null) {
            $parts[] = $symbolPath->namespace;
        }

        if ($symbolPath->type !== null) {
            $parts[] = $symbolPath->type;
        }

        if ($symbolPath->member !== null) {
            $parts[] = $symbolPath->member;
        }

        return implode('::', $parts);
    }

    /**
     * Partitions files into N batches.
     *
     * Distributes files evenly by size for better load balancing.
     * Uses greedy algorithm: assign each file to least loaded worker.
     *
     * @param list<SplFileInfo> $files
     *
     * @return list<list<SplFileInfo>>
     */
    private function partition(array $files, int $n): array
    {
        if ($n <= 0) {
            $n = 1;
        }

        // Don't create more batches than files
        if ($n > \count($files)) {
            $n = \count($files);
        }

        // Sort by size descending for better distribution
        $sortedFiles = $files;
        usort($sortedFiles, fn($a, $b) => $b->getSize() <=> $a->getSize());

        // Initialize batches and their sizes
        $batches = array_fill(0, $n, []);
        $sizes = array_fill(0, $n, 0);

        // Greedy assignment to least loaded worker
        foreach ($sortedFiles as $file) {
            // Find worker with minimum load
            /** @var non-empty-array<int, int> $sizes */
            $minSize = min($sizes);
            $minIdx = array_search($minSize, $sizes, true);
            if ($minIdx === false) {
                $minIdx = 0;
            }
            $batches[$minIdx][] = $file;
            $sizes[$minIdx] += $file->getSize();
        }

        return $batches;
    }

    /**
     * Returns the number of workers configured.
     */
    public function getWorkerCount(): int
    {
        return $this->workers;
    }

    /**
     * Checks if parallel execution is available.
     */
    public function isParallelAvailable(): bool
    {
        return $this->strategy->isAvailable();
    }
}
