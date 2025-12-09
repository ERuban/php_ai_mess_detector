<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis\Collection;

/**
 * Result of the collection phase.
 *
 * Contains summary information about files processed during collection.
 */
final readonly class CollectionResult
{
    /**
     * @param int $filesAnalyzed Number of files successfully analyzed
     * @param int $filesSkipped Number of files skipped due to errors
     */
    public function __construct(
        public int $filesAnalyzed,
        public int $filesSkipped,
    ) {}

    /**
     * Returns total number of files processed (analyzed + skipped).
     */
    public function totalFiles(): int
    {
        return $this->filesAnalyzed + $this->filesSkipped;
    }

    /**
     * Returns whether any files failed to process.
     */
    public function hasErrors(): bool
    {
        return $this->filesSkipped > 0;
    }
}
