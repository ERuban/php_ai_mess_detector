<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collector;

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

    /**
     * @param iterable<MetricCollectorInterface> $collectors
     */
    public function __construct(iterable $collectors)
    {
        $this->collectors = $collectors instanceof Traversable
            ? iterator_to_array($collectors, false)
            : array_values($collectors);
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
}
