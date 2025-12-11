<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy;

/**
 * Selects the best available execution strategy.
 *
 * Priority order:
 * 1. AmphpParallelStrategy - if amphp/parallel available
 * 2. SequentialStrategy - always available (fallback)
 */
final class StrategySelector
{
    public function __construct(
        private readonly AmphpParallelStrategy $amphpStrategy,
        private readonly SequentialStrategy $sequentialStrategy,
    ) {}

    /**
     * Returns the best available strategy for the current system.
     */
    public function select(): ExecutionStrategyInterface
    {
        if ($this->amphpStrategy->isAvailable()) {
            return $this->amphpStrategy;
        }

        return $this->sequentialStrategy;
    }
}
