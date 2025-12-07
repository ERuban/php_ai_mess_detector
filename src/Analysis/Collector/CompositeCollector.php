<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collector;

use AiMessDetector\Core\Metric\DerivedCollectorInterface;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricCollectorInterface;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use SplFileInfo;
use Traversable;

final class CompositeCollector
{
    /** @var list<MetricCollectorInterface> */
    private readonly array $collectors;

    /** @var list<DerivedCollectorInterface> */
    private readonly array $derivedCollectors;

    /**
     * @param iterable<MetricCollectorInterface> $collectors
     * @param iterable<DerivedCollectorInterface> $derivedCollectors
     */
    public function __construct(iterable $collectors, iterable $derivedCollectors = [])
    {
        $this->collectors = $collectors instanceof Traversable
            ? iterator_to_array($collectors, false)
            : array_values($collectors);

        $this->derivedCollectors = $derivedCollectors instanceof Traversable
            ? iterator_to_array($derivedCollectors, false)
            : array_values($derivedCollectors);
    }

    /**
     * Collects metrics from all collectors via single AST traversal.
     *
     * @param Node[] $ast
     */
    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        if ($this->collectors === []) {
            return new MetricBag();
        }

        // Create traverser with all visitors
        $traverser = new NodeTraverser();

        foreach ($this->collectors as $collector) {
            $traverser->addVisitor($collector->getVisitor());
        }

        // Single AST traversal
        $traverser->traverse($ast);

        // Collect and merge metrics from all collectors
        $result = new MetricBag();

        foreach ($this->collectors as $collector) {
            $metrics = $collector->collect($file, $ast);
            $result = $result->merge($metrics);
        }

        // Apply derived collectors
        if ($this->derivedCollectors !== []) {
            $result = $this->applyDerivedCollectors($result);
        }

        return $result;
    }

    /**
     * Resets all collectors between files.
     */
    public function reset(): void
    {
        foreach ($this->collectors as $collector) {
            $collector->reset();
        }
    }

    /**
     * @return list<MetricCollectorInterface>
     */
    public function getCollectors(): array
    {
        return $this->collectors;
    }

    /**
     * @return list<DerivedCollectorInterface>
     */
    public function getDerivedCollectors(): array
    {
        return $this->derivedCollectors;
    }

    /**
     * Applies derived collectors to compute derived metrics.
     *
     * For each method found in the metrics, extracts base metrics,
     * calculates derived metrics, and adds them to the result.
     */
    private function applyDerivedCollectors(MetricBag $baseBag): MetricBag
    {
        $result = $baseBag;

        // Extract unique method FQNs from metrics
        $methodFqns = $this->extractMethodFqns($baseBag);

        foreach ($methodFqns as $fqn) {
            // Extract base metrics for this method
            $methodMetrics = $this->extractMethodMetrics($baseBag, $fqn);

            // Apply each derived collector
            foreach ($this->derivedCollectors as $derivedCollector) {
                $derivedMetrics = $derivedCollector->calculate($methodMetrics);

                // Add derived metrics with FQN prefix
                foreach ($derivedMetrics->all() as $name => $value) {
                    $result = $result->with($name . ':' . $fqn, $value);
                }
            }
        }

        return $result;
    }

    /**
     * Extracts unique method FQNs from metric keys.
     *
     * Metric keys are in format: metricName:fqn
     * This extracts unique FQNs.
     *
     * @return list<string>
     */
    private function extractMethodFqns(MetricBag $bag): array
    {
        $fqns = [];

        foreach ($bag->all() as $key => $value) {
            // Parse key format: metricName:fqn
            $colonPos = strpos($key, ':');
            if ($colonPos !== false) {
                $fqn = substr($key, $colonPos + 1);
                $fqns[$fqn] = true;
            }
        }

        return array_keys($fqns);
    }

    /**
     * Extracts metrics for a specific method.
     *
     * Returns a new MetricBag with metrics for the given FQN,
     * with FQN suffix removed from keys.
     */
    private function extractMethodMetrics(MetricBag $bag, string $fqn): MetricBag
    {
        $result = new MetricBag();
        $suffix = ':' . $fqn;
        $suffixLen = \strlen($suffix);

        foreach ($bag->all() as $key => $value) {
            if (str_ends_with($key, $suffix)) {
                // Remove FQN suffix to get base metric name
                $baseName = substr($key, 0, -$suffixLen);
                $result = $result->with($baseName, $value);
            }
        }

        return $result;
    }
}
