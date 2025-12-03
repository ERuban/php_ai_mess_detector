<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Metric;

use AiMessDetector\Core\Symbol\SymbolInfo;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\SymbolPath;

interface MetricRepositoryInterface
{
    /**
     * Returns metrics for any symbol.
     *
     * For Method/Class/File symbols returns MetricBag.
     * For Namespace symbols returns AggregatedMetrics.
     */
    public function get(SymbolPath $symbol): MetricBag|AggregatedMetrics;

    /**
     * Returns iterator over symbols of given type.
     *
     * @return iterable<SymbolInfo>
     */
    public function all(SymbolType $type): iterable;

    /**
     * Checks if metrics exist for given symbol.
     */
    public function has(SymbolPath $symbol): bool;
}
