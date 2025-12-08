<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Parallel;

use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Violation\SymbolPath;

/**
 * Result of collecting metrics from a single file.
 *
 * Serializable structure for passing between processes in parallel collection.
 */
final class FileCollectionResult
{
    /**
     * @param array<string, array{symbolPath: SymbolPath, metrics: MetricBag, line: int}> $methodMetrics
     * @param array<string, array{symbolPath: SymbolPath, metrics: MetricBag, line: int}> $classMetrics
     */
    public function __construct(
        public readonly string $filePath,
        public readonly MetricBag $fileBag,
        public readonly array $methodMetrics,
        public readonly array $classMetrics,
    ) {}
}
