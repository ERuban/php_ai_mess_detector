<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Repository;

use AiMessDetector\Core\Metric\AggregatedMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use AiMessDetector\Core\Symbol\SymbolInfo;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\SymbolPath;

final class InMemoryMetricRepository implements MetricRepositoryInterface
{
    /** @var array<string, MetricBag> canonical -> MetricBag */
    private array $metrics = [];

    /** @var array<string, AggregatedMetrics> canonical -> AggregatedMetrics */
    private array $aggregated = [];

    /** @var array<string, SymbolInfo> canonical -> SymbolInfo */
    private array $symbolInfos = [];

    public function get(SymbolPath $symbol): MetricBag|AggregatedMetrics
    {
        $canonical = $symbol->toCanonical();

        if (isset($this->aggregated[$canonical])) {
            return $this->aggregated[$canonical];
        }

        return $this->metrics[$canonical] ?? new MetricBag();
    }

    public function all(SymbolType $type): iterable
    {
        foreach ($this->symbolInfos as $canonical => $info) {
            if ($this->matchesType($info->symbolPath, $type)) {
                yield $info;
            }
        }
    }

    public function has(SymbolPath $symbol): bool
    {
        $canonical = $symbol->toCanonical();

        return isset($this->metrics[$canonical]) || isset($this->aggregated[$canonical]);
    }

    /**
     * Adds metrics for a symbol.
     */
    public function add(SymbolPath $symbol, MetricBag $metrics, string $file, int $line): void
    {
        $canonical = $symbol->toCanonical();
        $this->metrics[$canonical] = $metrics;
        $this->symbolInfos[$canonical] = new SymbolInfo($symbol, $file, $line);
    }

    /**
     * Sets aggregated metrics for a symbol (typically namespace or project).
     */
    public function setAggregated(SymbolPath $symbol, AggregatedMetrics $metrics): void
    {
        $canonical = $symbol->toCanonical();
        $this->aggregated[$canonical] = $metrics;
        $this->symbolInfos[$canonical] = new SymbolInfo($symbol, $metrics->firstFile, 0);
    }

    /**
     * Returns all namespaces that have metrics.
     *
     * @return list<string>
     */
    public function getNamespaces(): array
    {
        $namespaces = [];

        foreach ($this->symbolInfos as $info) {
            $namespace = $info->symbolPath->namespace;
            if ($namespace !== null && !\in_array($namespace, $namespaces, true)) {
                $namespaces[] = $namespace;
            }
        }

        sort($namespaces);

        return $namespaces;
    }

    /**
     * Returns all metrics for symbols in a given namespace.
     *
     * @return iterable<SymbolInfo>
     */
    public function forNamespace(string $namespace): iterable
    {
        foreach ($this->symbolInfos as $info) {
            if ($info->symbolPath->namespace === $namespace) {
                yield $info;
            }
        }
    }

    private function matchesType(SymbolPath $path, SymbolType $type): bool
    {
        return match ($type) {
            SymbolType::Method => $path->member !== null && $path->type !== null,
            SymbolType::Class_ => $path->type !== null && $path->member === null,
            SymbolType::File => str_starts_with($path->toCanonical(), 'file:'),
            SymbolType::Namespace_ => $path->namespace !== null && $path->type === null && $path->member === null,
        };
    }
}
