<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection;

use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use SplFileInfo;

/**
 * Interface for orchestrating the collection phase.
 *
 * Coordinates processing of multiple files, either sequentially or in parallel,
 * and registers collected metrics in the repository.
 */
interface CollectionOrchestratorInterface
{
    /**
     * Collects metrics and dependencies from all files.
     *
     * @param list<SplFileInfo> $files Files to process
     * @param MetricRepositoryInterface $repository Repository to store metrics
     * @param DependencyCollectorInterface|null $dependencyCollector Optional dependency collector
     *
     * @return CollectionResult Summary of collection phase
     */
    public function collect(
        array $files,
        MetricRepositoryInterface $repository,
        ?DependencyCollectorInterface $dependencyCollector = null,
    ): CollectionResult;
}
