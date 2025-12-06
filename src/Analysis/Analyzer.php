<?php

declare(strict_types=1);

namespace AiMessDetector\Analysis;

use AiMessDetector\Analysis\Aggregator\MetricAggregator;
use AiMessDetector\Analysis\Collector\CompositeCollector;
use AiMessDetector\Analysis\Discovery\FileDiscoveryInterface;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Exception\ParseException;
use AiMessDetector\Core\Metric\MethodMetricsProviderInterface;
use AiMessDetector\Core\Namespace_\NamespaceDetectorInterface;
use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Core\Violation\Violation;
use Traversable;

final class Analyzer
{
    /** @var list<RuleInterface> */
    private readonly array $rules;

    private readonly MetricAggregator $aggregator;

    /**
     * @param iterable<RuleInterface> $rules
     * @param array<string, mixed> $ruleOptions
     */
    public function __construct(
        private readonly FileDiscoveryInterface $fileDiscovery,
        private readonly FileParserInterface $fileParser,
        /** @phpstan-ignore-next-line */
        private readonly NamespaceDetectorInterface $namespaceDetector,
        private readonly CompositeCollector $compositeCollector,
        iterable $rules,
        private readonly array $ruleOptions = [],
    ) {
        $this->rules = $rules instanceof Traversable
            ? iterator_to_array($rules, false)
            : array_values($rules);

        // Create aggregator with collectors from CompositeCollector
        $this->aggregator = new MetricAggregator($this->compositeCollector->getCollectors());
    }

    /**
     * @param string|list<string> $paths
     */
    public function analyze(string|array $paths): AnalysisResult
    {
        $startTime = microtime(true);

        $repository = new InMemoryMetricRepository();
        $filesAnalyzed = 0;
        $filesSkipped = 0;

        // Phase 1: Collection
        foreach ($this->fileDiscovery->discover($paths) as $file) {
            try {
                $ast = $this->fileParser->parse($file);

                // Reset collectors before processing new file
                $this->compositeCollector->reset();

                // Collect metrics
                $metrics = $this->compositeCollector->collect($file, $ast);

                // Store file-level metrics
                $fileSymbol = SymbolPath::forFile($file->getPathname());
                $repository->add($fileSymbol, $metrics, $file->getPathname(), 1);

                // Extract and register method-level metrics from specialized collectors
                $this->registerMethodMetrics($repository, $file->getPathname());

                $filesAnalyzed++;
            } catch (ParseException) {
                $filesSkipped++;
            }
        }

        // Phase 2: Aggregation
        $this->aggregator->aggregate($repository);

        // Phase 3: Analysis
        $context = new AnalysisContext($repository, $this->ruleOptions);
        $violations = $this->runRules($context);

        // Phase 4: Return result
        $duration = microtime(true) - $startTime;

        return new AnalysisResult(
            violations: $violations,
            filesAnalyzed: $filesAnalyzed,
            filesSkipped: $filesSkipped,
            duration: $duration,
            metrics: $repository,
        );
    }

    /**
     * @return list<Violation>
     */
    private function runRules(AnalysisContext $context): array
    {
        $violations = [];

        foreach ($this->rules as $rule) {
            $ruleViolations = $rule->analyze($context);
            $violations = [...$violations, ...$ruleViolations];
        }

        return $violations;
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
}
