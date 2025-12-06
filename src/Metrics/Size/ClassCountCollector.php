<?php

declare(strict_types=1);

namespace AiMessDetector\Metrics\Size;

use AiMessDetector\Core\Metric\AggregationStrategy;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricDefinition;
use AiMessDetector\Core\Metric\SymbolLevel;
use AiMessDetector\Metrics\AbstractCollector;
use Override;
use PhpParser\Node;
use SplFileInfo;

/**
 * Collects class, interface, trait, and enum counts for files.
 *
 * Metrics format:
 * - classCount:{path}
 * - interfaceCount:{path}
 * - traitCount:{path}
 * - enumCount:{path}
 *
 * Anonymous classes are ignored.
 */
final class ClassCountCollector extends AbstractCollector
{
    private const NAME = 'class-count';
    private const METRIC_CLASS_COUNT = 'classCount';
    private const METRIC_INTERFACE_COUNT = 'interfaceCount';
    private const METRIC_TRAIT_COUNT = 'traitCount';
    private const METRIC_ENUM_COUNT = 'enumCount';

    public function __construct()
    {
        $this->visitor = new ClassCountVisitor();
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
            self::METRIC_CLASS_COUNT,
            self::METRIC_INTERFACE_COUNT,
            self::METRIC_TRAIT_COUNT,
            self::METRIC_ENUM_COUNT,
        ];
    }

    /**
     * @param Node[] $ast
     */
    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        $bag = new MetricBag();
        $path = $file->getPathname();

        if (!$this->visitor instanceof ClassCountVisitor) {
            return $bag;
        }

        $bag->set(self::METRIC_CLASS_COUNT . ':' . $path, $this->visitor->getClassCount());
        $bag->set(self::METRIC_INTERFACE_COUNT . ':' . $path, $this->visitor->getInterfaceCount());
        $bag->set(self::METRIC_TRAIT_COUNT . ':' . $path, $this->visitor->getTraitCount());
        $bag->set(self::METRIC_ENUM_COUNT . ':' . $path, $this->visitor->getEnumCount());

        return $bag;
    }

    /**
     * @return list<MetricDefinition>
     */
    #[Override]
    public function getMetricDefinitions(): array
    {
        $aggregations = [
            SymbolLevel::Namespace_->value => [
                AggregationStrategy::Sum,
            ],
            SymbolLevel::Project->value => [
                AggregationStrategy::Sum,
            ],
        ];

        return [
            new MetricDefinition(
                name: self::METRIC_CLASS_COUNT,
                collectedAt: SymbolLevel::File,
                aggregations: $aggregations,
            ),
            new MetricDefinition(
                name: self::METRIC_INTERFACE_COUNT,
                collectedAt: SymbolLevel::File,
                aggregations: $aggregations,
            ),
            new MetricDefinition(
                name: self::METRIC_TRAIT_COUNT,
                collectedAt: SymbolLevel::File,
                aggregations: $aggregations,
            ),
            new MetricDefinition(
                name: self::METRIC_ENUM_COUNT,
                collectedAt: SymbolLevel::File,
                aggregations: $aggregations,
            ),
        ];
    }
}
