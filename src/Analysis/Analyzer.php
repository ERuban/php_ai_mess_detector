<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis;

use AiMessDetector\Analysis\Aggregator\MetricAggregator;
use AiMessDetector\Analysis\Collector\CompositeCollector;
use AiMessDetector\Analysis\Collector\GlobalCollectorSorter;
use AiMessDetector\Analysis\Dependency\DependencyGraphBuilder;
use AiMessDetector\Analysis\Discovery\FileDiscoveryInterface;
use AiMessDetector\Analysis\Parallel\ParallelCollector;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Configuration\ConfigurationProviderInterface;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use AiMessDetector\Core\Dependency\DependencyGraphInterface;
use AiMessDetector\Core\Dependency\EmptyDependencyGraph;
use AiMessDetector\Core\Exception\ParseException;
use AiMessDetector\Core\Metric\ClassMetricsProviderInterface;
use AiMessDetector\Core\Metric\GlobalContextCollectorInterface;
use AiMessDetector\Core\Metric\MethodMetricsProviderInterface;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Progress\NullProgressReporter;
use AiMessDetector\Core\Progress\ProgressReporter;
use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Violation\SymbolPath;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class Analyzer implements AnalyzerInterface
{
    private readonly MetricAggregator $aggregator;

    /** @var list<GlobalContextCollectorInterface> */
    private readonly array $sortedGlobalCollectors;

    private readonly DependencyGraphBuilder $graphBuilder;

    /**
     * @param iterable<GlobalContextCollectorInterface> $globalCollectors
     */
    public function __construct(
        private readonly FileDiscoveryInterface $fileDiscovery,
        private readonly FileParserInterface $fileParser,
        private readonly CompositeCollector $compositeCollector,
        private readonly RuleExecutorInterface $ruleExecutor,
        private readonly ConfigurationProviderInterface $configurationProvider,
        private readonly ?DependencyCollectorInterface $dependencyCollector = null,
        iterable $globalCollectors = [],
        ?DependencyGraphBuilder $graphBuilder = null,
        private readonly ?ParallelCollector $parallelCollector = null,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ProgressReporter $progress = new NullProgressReporter(),
    ) {
        // Create aggregator with collectors from CompositeCollector
        $this->aggregator = new MetricAggregator($this->compositeCollector->getCollectors());

        // Sort global collectors in topological order
        $sorter = new GlobalCollectorSorter();
        $this->sortedGlobalCollectors = $sorter->sort($globalCollectors);

        $this->graphBuilder = $graphBuilder ?? new DependencyGraphBuilder();
    }

    public function analyze(string|array $paths, ?FileDiscoveryInterface $fileDiscovery = null): AnalysisResult
    {
        $startTime = microtime(true);

        $this->logger->info('Starting analysis', [
            'paths' => \is_array($paths) ? $paths : [$paths],
        ]);

        $repository = new InMemoryMetricRepository();
        $filesAnalyzed = 0;
        $filesSkipped = 0;

        // Use provided file discovery or fall back to default
        $discovery = $fileDiscovery ?? $this->fileDiscovery;

        // Reset dependency collector before analysis run
        $this->dependencyCollector?->reset();

        // Convert iterator to array for parallel processing
        $files = iterator_to_array($discovery->discover($paths), false);

        $this->logger->info('Discovered files', [
            'count' => \count($files),
        ]);

        // Start progress tracking
        $this->progress->start(\count($files));

        // Phase 1: Collection (metrics + dependencies)
        $phaseStartTime = microtime(true);
        $this->logger->debug('Starting collection phase', [
            'files' => \count($files),
            'parallel' => $this->parallelCollector !== null && \count($files) >= 10,
        ]);

        // Use parallel collector if available and beneficial
        if ($this->parallelCollector !== null && \count($files) >= 10 && $this->dependencyCollector === null) {
            // Parallel collection (without dependency tracking)
            $results = $this->parallelCollector->collect($files);

            // Register all collected metrics
            foreach ($results as $result) {
                $this->progress->setMessage('Analyzing ' . basename($result->filePath));
                $this->registerFileResult($result, $repository);
                $filesAnalyzed++;
                $this->progress->advance();
            }
        } else {
            // Sequential collection (with optional dependency tracking)
            foreach ($files as $file) {
                $this->progress->setMessage('Analyzing ' . basename($file->getPathname()));

                try {
                    $this->logger->debug('Parsing file', [
                        'file' => $file->getPathname(),
                    ]);

                    $ast = $this->fileParser->parse($file);

                    // Reset collectors before processing new file
                    $this->compositeCollector->reset();

                    // Collect metrics
                    $metrics = $this->compositeCollector->collect($file, $ast);

                    // Collect dependencies (same AST traversal not possible, separate pass)
                    $this->dependencyCollector?->collectFromFile($file, $ast);

                    // Store file-level metrics
                    $fileSymbol = SymbolPath::forFile($file->getPathname());
                    $repository->add($fileSymbol, $metrics, $file->getPathname(), 1);

                    // Extract and register method-level metrics from specialized collectors
                    $this->registerMethodMetrics($repository, $file->getPathname());

                    // Extract and register class-level metrics from specialized collectors
                    $this->registerClassMetrics($repository, $file->getPathname());

                    // Extract derived metrics (like MI) from file bag and add to method symbols
                    $this->registerDerivedMethodMetrics($repository, $metrics, $file->getPathname());

                    $filesAnalyzed++;
                } catch (ParseException $e) {
                    $this->logger->warning('Failed to parse file', [
                        'file' => $file->getPathname(),
                        'error' => $e->getMessage(),
                    ]);
                    $filesSkipped++;
                }

                $this->progress->advance();
            }
        }

        // Finish progress tracking
        $this->progress->finish();

        $collectionTime = microtime(true) - $phaseStartTime;
        $this->logger->info('Collection completed', [
            'processed' => $filesAnalyzed,
            'errors' => $filesSkipped,
            'duration' => \sprintf('%.2fs', $collectionTime),
        ]);

        // Phase 1.5: Build dependency graph
        $this->logger->debug('Building dependency graph');
        $graph = $this->buildDependencyGraph();

        // Phase 2: Aggregation
        $phaseStartTime = microtime(true);
        $this->logger->debug('Starting aggregation phase');
        $this->aggregator->aggregate($repository);
        $aggregationTime = microtime(true) - $phaseStartTime;
        $this->logger->info('Aggregation completed', [
            'duration' => \sprintf('%.2fs', $aggregationTime),
        ]);

        // Phase 2.5: Global context collectors (coupling metrics, etc.)
        if ($this->sortedGlobalCollectors !== []) {
            $this->logger->debug('Running global collectors', [
                'count' => \count($this->sortedGlobalCollectors),
            ]);
        }
        $this->runGlobalCollectors($graph, $repository);

        // Phase 3: Analysis
        $phaseStartTime = microtime(true);
        $this->logger->debug('Starting analysis phase');
        $context = new AnalysisContext($repository, $this->configurationProvider->getRuleOptions());
        $violations = $this->ruleExecutor->execute($context);
        $analysisTime = microtime(true) - $phaseStartTime;
        $this->logger->info('Analysis completed', [
            'violations' => \count($violations),
            'duration' => \sprintf('%.2fs', $analysisTime),
        ]);

        // Phase 4: Return result
        $duration = microtime(true) - $startTime;

        $this->logger->info('Analysis complete', [
            'total_duration' => \sprintf('%.2fs', $duration),
            'violations' => \count($violations),
            'files_analyzed' => $filesAnalyzed,
            'files_skipped' => $filesSkipped,
        ]);

        return new AnalysisResult(
            violations: $violations,
            filesAnalyzed: $filesAnalyzed,
            filesSkipped: $filesSkipped,
            duration: $duration,
            metrics: $repository,
        );
    }

    /**
     * Builds dependency graph from collected dependencies.
     */
    private function buildDependencyGraph(): DependencyGraphInterface
    {
        if ($this->dependencyCollector === null) {
            return new EmptyDependencyGraph();
        }

        return $this->graphBuilder->build(
            $this->dependencyCollector->getAllDependencies(),
        );
    }

    /**
     * Runs global context collectors in topological order.
     */
    private function runGlobalCollectors(
        DependencyGraphInterface $graph,
        InMemoryMetricRepository $repository,
    ): void {
        foreach ($this->sortedGlobalCollectors as $collector) {
            $collector->calculate($graph, $repository);
        }
    }

    /**
     * Registers file collection result from parallel collector.
     */
    private function registerFileResult(
        \AiMessDetector\Analysis\Parallel\FileCollectionResult $result,
        InMemoryMetricRepository $repository,
    ): void {
        // Store file-level metrics
        $fileSymbol = SymbolPath::forFile($result->filePath);
        $repository->add($fileSymbol, $result->fileBag, $result->filePath, 1);

        // Register method-level metrics
        foreach ($result->methodMetrics as $methodData) {
            $repository->add(
                $methodData['symbolPath'],
                $methodData['metrics'],
                $result->filePath,
                $methodData['line'],
            );
        }

        // Register class-level metrics
        foreach ($result->classMetrics as $classData) {
            $repository->add(
                $classData['symbolPath'],
                $classData['metrics'],
                $result->filePath,
                $classData['line'],
            );
        }

        // Extract derived metrics (like MI) from file bag and add to method symbols
        $this->registerDerivedMethodMetrics($repository, $result->fileBag, $result->filePath);
    }

    /**
     * Extracts method-level metrics from collectors and registers them in repository.
     */
    private function registerMethodMetrics(InMemoryMetricRepository $repository, string $filePath): void
    {
        foreach ($this->compositeCollector->getCollectors() as $collector) {
            if ($collector instanceof MethodMetricsProviderInterface) {
                foreach ($collector->getMethodsWithMetrics() as $methodWithMetrics) {
                    $symbolPath = $methodWithMetrics->getSymbolPath();

                    // Skip closures and other symbols without stable identity
                    if ($symbolPath === null) {
                        continue;
                    }

                    $repository->add(
                        $symbolPath,
                        $methodWithMetrics->metrics,
                        $filePath,
                        $methodWithMetrics->line,
                    );
                }
            }
        }
    }

    /**
     * Extracts class-level metrics from collectors and registers them in repository.
     */
    private function registerClassMetrics(InMemoryMetricRepository $repository, string $filePath): void
    {
        foreach ($this->compositeCollector->getCollectors() as $collector) {
            if ($collector instanceof ClassMetricsProviderInterface) {
                foreach ($collector->getClassesWithMetrics() as $classWithMetrics) {
                    $repository->add(
                        $classWithMetrics->getSymbolPath(),
                        $classWithMetrics->metrics,
                        $filePath,
                        $classWithMetrics->line,
                    );
                }
            }
        }
    }

    /**
     * Extracts derived metrics from file bag and adds them to method symbols.
     *
     * Derived collectors store metrics with FQN suffix (e.g., "mi:Namespace\Class::method").
     * This method extracts those metrics and adds them to the corresponding method symbols.
     */
    private function registerDerivedMethodMetrics(
        InMemoryMetricRepository $repository,
        MetricBag $fileBag,
        string $filePath,
    ): void {
        // Get metric names provided by derived collectors
        $derivedMetricNames = [];
        foreach ($this->compositeCollector->getDerivedCollectors() as $derivedCollector) {
            foreach ($derivedCollector->provides() as $metricName) {
                $derivedMetricNames[$metricName] = true;
            }
        }

        if ($derivedMetricNames === []) {
            return;
        }

        // Group derived metrics by method FQN
        $methodMetrics = [];

        foreach ($fileBag->all() as $key => $value) {
            // Parse key format: metricName:fqn
            $colonPos = strpos($key, ':');

            if ($colonPos === false) {
                continue;
            }

            $metricName = substr($key, 0, $colonPos);

            // Only process derived metrics
            if (!isset($derivedMetricNames[$metricName])) {
                continue;
            }

            $fqn = substr($key, $colonPos + 1);

            // Validate FQN format (must be a valid method FQN)
            if (!$this->isValidMethodFqn($fqn)) {
                continue;
            }

            if (!isset($methodMetrics[$fqn])) {
                $methodMetrics[$fqn] = new MetricBag();
            }

            $methodMetrics[$fqn] = $methodMetrics[$fqn]->with($metricName, $value);
        }

        // Add derived metrics to existing method symbols
        foreach ($methodMetrics as $fqn => $derivedBag) {
            // Parse FQN: Namespace\Class::method
            $doubleColonPos = strrpos($fqn, '::');

            if ($doubleColonPos === false) {
                continue;
            }

            $classPath = substr($fqn, 0, $doubleColonPos);
            $methodName = substr($fqn, $doubleColonPos + 2);

            // Extract namespace and class from class path
            $lastBackslashPos = strrpos($classPath, '\\');

            if ($lastBackslashPos === false) {
                // No namespace
                $namespace = '';
                $className = $classPath;
            } else {
                $namespace = substr($classPath, 0, $lastBackslashPos);
                $className = substr($classPath, $lastBackslashPos + 1);
            }

            $symbolPath = SymbolPath::forMethod($namespace, $className, $methodName);

            // Only add if method symbol exists (don't create new symbols)
            if ($repository->has($symbolPath)) {
                $repository->add($symbolPath, $derivedBag, $filePath, 0);
            }
        }
    }

    /**
     * Validates method FQN format.
     *
     * Valid formats:
     * - Namespace\Class::method
     * - Class::method
     */
    private function isValidMethodFqn(string $fqn): bool
    {
        // Must contain ::
        if (!str_contains($fqn, '::')) {
            return false;
        }

        // Validate format: identifiers with optional namespace backslashes, then ::, then identifier
        // PHP identifier: starts with letter or underscore, followed by letters/digits/underscores
        // Also supports Unicode (0x7f-0xff range)
        return (bool) preg_match(
            '/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff\\\\]*::[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$/',
            $fqn,
        );
    }
}
