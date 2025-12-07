<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Dependency;

use PhpParser\Node;
use SplFileInfo;

/**
 * Interface for collecting dependencies from PHP source files.
 *
 * Implementations analyze AST to extract class dependencies and store them
 * in memory for later graph construction. Unlike MetricCollectorInterface,
 * this collector aggregates results across all files rather than returning
 * per-file MetricBag.
 */
interface DependencyCollectorInterface
{
    /**
     * Collects dependencies from a single file's AST.
     *
     * Extracted dependencies are accumulated internally.
     * Call getAllDependencies() after processing all files.
     *
     * @param SplFileInfo $file The source file
     * @param Node[] $ast The parsed AST
     */
    public function collectFromFile(SplFileInfo $file, array $ast): void;

    /**
     * Returns all collected dependencies.
     *
     * @return array<Dependency>
     */
    public function getAllDependencies(): array;

    /**
     * Resets the collector, clearing all accumulated dependencies.
     *
     * Call this before starting a new analysis run.
     */
    public function reset(): void;
}
