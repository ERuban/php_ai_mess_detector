<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Collector;

use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Infrastructure\Storage\ChangeDetector;
use AiMessDetector\Infrastructure\Storage\FileRecord;
use AiMessDetector\Infrastructure\Storage\StorageInterface;
use PhpParser\Node;
use SplFileInfo;

/**
 * Caching wrapper for CompositeCollector.
 * Uses storage to avoid re-analyzing unchanged files.
 */
final class CachedCollector
{
    public function __construct(
        private readonly CompositeCollector $inner,
        private readonly StorageInterface $storage,
        private readonly ChangeDetector $changeDetector,
    ) {}

    /**
     * Collects metrics with caching.
     * Returns cached metrics if file unchanged, otherwise collects fresh and updates cache.
     *
     * @param Node[] $ast
     */
    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        $path = $file->getRealPath();
        $contentHash = $this->changeDetector->getContentHash($file);

        // Cache hit?
        if (!$this->storage->hasFileChanged($path, $contentHash)) {
            $cached = $this->storage->getMetrics(SymbolPath::forFile($path));
            if ($cached !== null) {
                return MetricBag::fromArray($cached);
            }
        }

        // Cache miss — collect fresh metrics
        $metrics = $this->inner->collect($file, $ast);

        // Store in cache
        $fileId = $this->storage->storeFile(new FileRecord(
            path: $path,
            contentHash: $contentHash,
            mtime: $file->getMTime(),
            size: $file->getSize(),
        ));

        $this->storage->storeMetrics(
            SymbolPath::forFile($path),
            $metrics->all(),
            $fileId,
        );

        return $metrics;
    }

    /**
     * Resets inner collector state between files.
     */
    public function reset(): void
    {
        $this->inner->reset();
    }

    /**
     * Returns the inner composite collector.
     */
    public function getInner(): CompositeCollector
    {
        return $this->inner;
    }
}
