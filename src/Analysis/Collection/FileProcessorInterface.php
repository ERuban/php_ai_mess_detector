<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection;

use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use SplFileInfo;

/**
 * Interface for processing a single file.
 *
 * Responsible for parsing, collecting metrics, and optionally collecting dependencies
 * from a single PHP file. Implementations should handle memory cleanup after processing.
 */
interface FileProcessorInterface
{
    /**
     * Processes a single file: parse -> collect metrics -> collect dependencies -> cleanup.
     *
     * @param SplFileInfo $file The file to process
     * @param DependencyCollectorInterface|null $dependencyCollector Optional dependency collector
     *
     * @return FileProcessingResult Result containing metrics or error
     */
    public function process(
        SplFileInfo $file,
        ?DependencyCollectorInterface $dependencyCollector = null,
    ): FileProcessingResult;

    /**
     * Collects dependencies only from a single file.
     *
     * Used for the sequential dependency collection phase when metrics
     * are already collected in parallel.
     *
     * @param SplFileInfo $file The file to process
     * @param DependencyCollectorInterface $dependencyCollector Dependency collector
     */
    public function collectDependencies(
        SplFileInfo $file,
        DependencyCollectorInterface $dependencyCollector,
    ): void;
}
