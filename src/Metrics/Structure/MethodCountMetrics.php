<?php

declare(strict_types=1);

namespace AiMessDetector\Metrics\Structure;

/**
 * Value object holding method count metrics for a class.
 *
 * Note: This is mutable during collection phase, but treated as immutable after.
 */
final class MethodCountMetrics
{
    public int $methodCountTotal = 0;
    public int $methodCountPublic = 0;
    public int $methodCountProtected = 0;
    public int $methodCountPrivate = 0;
    public int $getterCount = 0;
    public int $setterCount = 0;

    public function __construct(
        public readonly ?string $namespace = null,
        public readonly string $className = '',
        public readonly int $line = 0,
    ) {}

    /**
     * Returns method count excluding getters and setters.
     */
    public function methodCount(): int
    {
        return $this->methodCountPublic + $this->methodCountProtected + $this->methodCountPrivate;
    }
}
