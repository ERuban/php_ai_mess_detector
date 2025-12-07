<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Repository;

use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use AiMessDetector\Core\Symbol\SymbolInfo;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\SymbolPath;

final class InMemoryMetricRepository implements MetricRepositoryInterface
{
    /** @var array<string, MetricBag> canonical -> MetricBag */
    private array $metrics = [];

    /** @var array<string, SymbolInfo> canonical -> SymbolInfo */
    private array $symbolInfos = [];

    public function get(SymbolPath $symbol): MetricBag
    {
        $canonical = $symbol->toCanonical();

        return $this->metrics[$canonical] ?? new MetricBag();
    }

    public function all(SymbolType $type): iterable
    {
        foreach ($this->symbolInfos as $info) {
            if ($this->matchesType($info->symbolPath, $type)) {
                yield $info;
            }
        }
    }

    public function has(SymbolPath $symbol): bool
    {
        $canonical = $symbol->toCanonical();

        return isset($this->metrics[$canonical]);
    }

    /**
     * Adds or merges metrics for a symbol.
     *
     * If the symbol already has metrics, new metrics are merged (new values override).
     */
    public function add(SymbolPath $symbol, MetricBag $metrics, string $file, int $line): void
    {
        $canonical = $symbol->toCanonical();

        if (isset($this->metrics[$canonical])) {
            // Merge with existing metrics
            $this->metrics[$canonical] = $this->metrics[$canonical]->merge($metrics);
        } else {
            $this->metrics[$canonical] = $metrics;
            $this->symbolInfos[$canonical] = new SymbolInfo($symbol, $file, $line);
        }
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

    /**
     * Creates a new repository with metrics merged from both repositories.
     *
     * If both repositories have metrics for the same symbol, they are merged.
     */
    public function mergeWith(self $other): self
    {
        $merged = new self();

        // Copy all from this repository
        foreach ($this->symbolInfos as $canonical => $info) {
            $merged->metrics[$canonical] = $this->metrics[$canonical];
            $merged->symbolInfos[$canonical] = $info;
        }

        // Merge from other repository
        foreach ($other->symbolInfos as $canonical => $info) {
            if (isset($merged->metrics[$canonical])) {
                // Merge metrics for same symbol
                $merged->metrics[$canonical] = $merged->metrics[$canonical]->merge($other->metrics[$canonical]);
            } else {
                $merged->metrics[$canonical] = $other->metrics[$canonical];
                $merged->symbolInfos[$canonical] = $info;
            }
        }

        return $merged;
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
