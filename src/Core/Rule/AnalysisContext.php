<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Rule;

use AiMessDetector\Core\Metric\MetricRepositoryInterface;

final readonly class AnalysisContext
{
    public function __construct(
        public MetricRepositoryInterface $metrics,
    ) {}
}
