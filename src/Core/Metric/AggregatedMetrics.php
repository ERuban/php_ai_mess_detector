<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Metric;

final readonly class AggregatedMetrics
{
    public function __construct(
        public string $namespace,
        public int $classCount,
        public int $methodCount,
        public int $totalLoc,
        public float $avgCyclomaticComplexity,
        public int $maxCyclomaticComplexity,
        public float $avgLoc,
        public string $firstFile,
    ) {}
}
