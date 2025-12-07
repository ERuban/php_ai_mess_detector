<?php

declare(strict_types=1);

namespace AiMessDetector\Metrics\Halstead;

use AiMessDetector\Core\Metric\AggregationStrategy;
use AiMessDetector\Core\Metric\MethodMetricsProviderInterface;
use AiMessDetector\Core\Metric\MethodWithMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricDefinition;
use AiMessDetector\Core\Metric\SymbolLevel;
use AiMessDetector\Metrics\AbstractCollector;
use Override;
use SplFileInfo;

/**
 * Collects Halstead complexity metrics for methods and functions.
 *
 * Halstead metrics measure program complexity based on operators and operands:
 * - halstead.volume: information content of the code
 * - halstead.difficulty: error-proneness
 * - halstead.effort: mental effort required
 * - halstead.bugs: estimated number of bugs
 * - halstead.time: estimated implementation time
 */
final class HalsteadCollector extends AbstractCollector implements MethodMetricsProviderInterface
{
    private const NAME = 'halstead';

    private const METRIC_VOLUME = 'halstead.volume';
    private const METRIC_DIFFICULTY = 'halstead.difficulty';
    private const METRIC_EFFORT = 'halstead.effort';
    private const METRIC_BUGS = 'halstead.bugs';
    private const METRIC_TIME = 'halstead.time';

    public function __construct()
    {
        $this->visitor = new HalsteadVisitor();
    }

    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @return list<string>
     */
    public function provides(): array
    {
        return [
            self::METRIC_VOLUME,
            self::METRIC_DIFFICULTY,
            self::METRIC_EFFORT,
            self::METRIC_BUGS,
            self::METRIC_TIME,
        ];
    }

    /**
     * @param \PhpParser\Node[] $ast
     */
    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        $bag = new MetricBag();

        \assert($this->visitor instanceof HalsteadVisitor);

        foreach ($this->visitor->getMetrics() as $fqn => $halstead) {
            $bag = $bag
                ->with(self::METRIC_VOLUME . ':' . $fqn, $halstead->volume())
                ->with(self::METRIC_DIFFICULTY . ':' . $fqn, $halstead->difficulty())
                ->with(self::METRIC_EFFORT . ':' . $fqn, $halstead->effort())
                ->with(self::METRIC_BUGS . ':' . $fqn, $halstead->bugs())
                ->with(self::METRIC_TIME . ':' . $fqn, $halstead->time());
        }

        return $bag;
    }

    /**
     * @return list<MethodWithMetrics>
     */
    public function getMethodsWithMetrics(): array
    {
        \assert($this->visitor instanceof HalsteadVisitor);

        return $this->visitor->getMethodsWithMetrics();
    }

    /**
     * @return list<MetricDefinition>
     */
    #[Override]
    public function getMetricDefinitions(): array
    {
        $aggregations = [
            SymbolLevel::Class_->value => [
                AggregationStrategy::Average,
                AggregationStrategy::Max,
            ],
            SymbolLevel::Namespace_->value => [
                AggregationStrategy::Average,
                AggregationStrategy::Max,
            ],
            SymbolLevel::Project->value => [
                AggregationStrategy::Average,
                AggregationStrategy::Max,
            ],
        ];

        return [
            new MetricDefinition(
                name: self::METRIC_VOLUME,
                collectedAt: SymbolLevel::Method,
                aggregations: $aggregations,
            ),
            new MetricDefinition(
                name: self::METRIC_DIFFICULTY,
                collectedAt: SymbolLevel::Method,
                aggregations: $aggregations,
            ),
            new MetricDefinition(
                name: self::METRIC_EFFORT,
                collectedAt: SymbolLevel::Method,
                aggregations: $aggregations,
            ),
            new MetricDefinition(
                name: self::METRIC_BUGS,
                collectedAt: SymbolLevel::Method,
                aggregations: [
                    SymbolLevel::Class_->value => [
                        AggregationStrategy::Sum,
                        AggregationStrategy::Max,
                    ],
                    SymbolLevel::Namespace_->value => [
                        AggregationStrategy::Sum,
                        AggregationStrategy::Max,
                    ],
                    SymbolLevel::Project->value => [
                        AggregationStrategy::Sum,
                    ],
                ],
            ),
            new MetricDefinition(
                name: self::METRIC_TIME,
                collectedAt: SymbolLevel::Method,
                aggregations: [
                    SymbolLevel::Class_->value => [
                        AggregationStrategy::Sum,
                        AggregationStrategy::Max,
                    ],
                    SymbolLevel::Namespace_->value => [
                        AggregationStrategy::Sum,
                        AggregationStrategy::Max,
                    ],
                    SymbolLevel::Project->value => [
                        AggregationStrategy::Sum,
                    ],
                ],
            ),
        ];
    }
}
