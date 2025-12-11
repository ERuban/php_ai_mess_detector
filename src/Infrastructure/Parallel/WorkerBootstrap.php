<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Parallel;

use AiMessDetector\Analysis\Collection\FileProcessor;
use AiMessDetector\Analysis\Collection\FileProcessorInterface;
use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Core\Metric\DerivedCollectorInterface;
use AiMessDetector\Core\Metric\MetricCollectorInterface;
use AiMessDetector\Infrastructure\Ast\CachedFileParser;
use AiMessDetector\Infrastructure\Ast\PhpFileParser;
use AiMessDetector\Infrastructure\Cache\CacheKeyGenerator;
use AiMessDetector\Infrastructure\Cache\FileCache;

/**
 * Bootstrap for worker processes.
 *
 * Creates and caches a FileProcessor for use in parallel workers.
 * Uses static properties to persist the processor between task executions
 * in the same worker, avoiding repeated initialization overhead.
 *
 * The bootstrap creates a minimal set of services without the full DI container:
 * - PhpFileParser (with optional caching)
 * - CompositeCollector with all metric collectors
 * - FileProcessor to orchestrate parsing and collection
 */
final class WorkerBootstrap
{
    /**
     * Cached FileProcessor instance (static for persistence across tasks).
     */
    private static ?FileProcessorInterface $processor = null;

    /**
     * Cache key based on project root and cache dir (to detect config changes).
     */
    private static ?string $cacheKey = null;

    /**
     * Gets or creates a FileProcessor for the given configuration.
     *
     * The processor is cached and reused for subsequent calls with the same
     * configuration. If configuration changes, a new processor is created.
     *
     * @param string $projectRoot Project root directory
     * @param string|null $cacheDir Cache directory (null to disable caching)
     */
    public static function getFileProcessor(
        string $projectRoot,
        ?string $cacheDir = null,
    ): FileProcessorInterface {
        $newCacheKey = self::buildCacheKey($projectRoot, $cacheDir);

        // Return cached processor if configuration hasn't changed
        if (self::$processor !== null && self::$cacheKey === $newCacheKey) {
            return self::$processor;
        }

        // Create new processor
        self::$processor = self::createFileProcessor($projectRoot, $cacheDir);
        self::$cacheKey = $newCacheKey;

        return self::$processor;
    }

    /**
     * Resets the cached processor (useful for testing).
     */
    public static function reset(): void
    {
        self::$processor = null;
        self::$cacheKey = null;
    }

    /**
     * Builds a unique cache key for the configuration.
     */
    private static function buildCacheKey(string $projectRoot, ?string $cacheDir): string
    {
        return $projectRoot . '|' . ($cacheDir ?? 'no-cache');
    }

    /**
     * Creates a new FileProcessor with all collectors.
     */
    private static function createFileProcessor(
        string $projectRoot,
        ?string $cacheDir,
    ): FileProcessorInterface {
        // Create parser (with optional caching)
        $baseParser = new PhpFileParser();

        if ($cacheDir !== null) {
            $cache = new FileCache($cacheDir);
            $keyGenerator = new CacheKeyGenerator();
            $parser = new CachedFileParser($baseParser, $cache, $keyGenerator);
        } else {
            $parser = $baseParser;
        }

        // Create collectors
        $collectors = self::createCollectors();
        $derivedCollectors = self::createDerivedCollectors();

        $compositeCollector = new CompositeCollector($collectors, $derivedCollectors);

        return new FileProcessor($parser, $compositeCollector);
    }

    /**
     * Creates all metric collectors.
     *
     * @return list<MetricCollectorInterface>
     */
    private static function createCollectors(): array
    {
        /** @var list<MetricCollectorInterface> */
        return [
            // Complexity collectors
            new \AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector(),
            new \AiMessDetector\Metrics\Complexity\CognitiveComplexityCollector(),
            new \AiMessDetector\Metrics\Complexity\NpathComplexityCollector(),

            // Size collectors
            new \AiMessDetector\Metrics\Size\LocCollector(),
            new \AiMessDetector\Metrics\Size\ClassCountCollector(),

            // Structure collectors
            // Note: NocCollector is GlobalContextCollectorInterface, runs in aggregation phase
            new \AiMessDetector\Metrics\Structure\TccLccCollector(),
            new \AiMessDetector\Metrics\Structure\LcomCollector(),
            new \AiMessDetector\Metrics\Structure\RfcCollector(),
            new \AiMessDetector\Metrics\Structure\MethodCountCollector(),
            new \AiMessDetector\Metrics\Structure\InheritanceDepthCollector(),

            // Note: CouplingCollector and AbstractnessCollector are GlobalContextCollectorInterface,
            // they run in aggregation phase and use dependency graph

            // Halstead collector
            new \AiMessDetector\Metrics\Halstead\HalsteadCollector(),
        ];
    }

    /**
     * Creates all derived collectors.
     *
     * Note: DistanceCollector is a GlobalContextCollectorInterface, not DerivedCollectorInterface,
     * so it's not included here. It runs in the aggregation phase, not collection.
     *
     * @return list<DerivedCollectorInterface>
     */
    private static function createDerivedCollectors(): array
    {
        /** @var list<DerivedCollectorInterface> */
        return [
            new \AiMessDetector\Metrics\Maintainability\MaintainabilityIndexCollector(),
        ];
    }
}
