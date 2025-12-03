<?php

declare(strict_types=1);

namespace AiMessDetector\Metrics;

use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricCollectorInterface;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use SplFileInfo;

/**
 * Base class for metric collectors.
 *
 * Provides common functionality for stateful-per-file collectors:
 * - Holds visitor instance
 * - Implements reset() by delegating to visitor
 */
abstract class AbstractCollector implements MetricCollectorInterface
{
    protected NodeVisitorAbstract $visitor;

    public function getVisitor(): NodeVisitorAbstract
    {
        return $this->visitor;
    }

    public function reset(): void
    {
        if ($this->visitor instanceof ResettableVisitorInterface) {
            $this->visitor->reset();
        }
    }

    /**
     * @param Node[] $ast
     */
    abstract public function collect(SplFileInfo $file, array $ast): MetricBag;

    abstract public function getName(): string;

    /**
     * @return list<string>
     */
    abstract public function provides(): array;
}
