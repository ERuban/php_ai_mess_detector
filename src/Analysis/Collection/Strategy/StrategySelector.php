<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection\Strategy;

/**
 * Selects the best available parallel strategy.
 */
final class StrategySelector
{
    public function __construct(
        private readonly PcntlForkStrategy $pcntlStrategy,
        private readonly SequentialStrategy $sequentialStrategy,
    ) {}

    /**
     * Returns the best available strategy for the current system.
     */
    public function select(): ExecutionStrategyInterface
    {
        if ($this->pcntlStrategy->isAvailable()) {
            return $this->pcntlStrategy;
        }

        return $this->sequentialStrategy;
    }

    /**
     * Returns the best available strategy for the current system (old API).
     *
     * @deprecated Use select() instead
     */
    public function selectLegacy(): ParallelStrategyInterface
    {
        if ($this->pcntlStrategy->isAvailable()) {
            return $this->pcntlStrategy;
        }

        return $this->sequentialStrategy;
    }
}
