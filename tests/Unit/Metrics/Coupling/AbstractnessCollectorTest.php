<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Metrics\Coupling;

use AiMessDetector\Analysis\Dependency\DependencyGraph;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Metrics\Coupling\AbstractnessCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbstractnessCollector::class)]
final class AbstractnessCollectorTest extends TestCase
{
    private AbstractnessCollector $collector;

    protected function setUp(): void
    {
        $this->collector = new AbstractnessCollector();
    }

    #[Test]
    public function getName_returnsAbstractness(): void
    {
        self::assertSame('abstractness', $this->collector->getName());
    }

    #[Test]
    public function requires_returnsRequiredMetrics(): void
    {
        self::assertSame(
            ['classCount.sum', 'abstractClassCount.sum', 'interfaceCount.sum'],
            $this->collector->requires(),
        );
    }

    #[Test]
    public function provides_returnsAbstractness(): void
    {
        self::assertSame(['abstractness'], $this->collector->provides());
    }

    #[Test]
    public function calculate_computesAbstractness(): void
    {
        // Namespace with 10 classes: 2 abstract + 3 interfaces = 5 abstractions
        // Abstractness = 5 / 10 = 0.5
        $repository = new InMemoryMetricRepository();
        $nsPath = SymbolPath::forNamespace('App\\Domain');

        $metrics = (new MetricBag())
            ->with('classCount.sum', 10)
            ->with('abstractClassCount.sum', 2)
            ->with('interfaceCount.sum', 3);

        $repository->add($nsPath, $metrics, '', 0);

        $graph = $this->createEmptyGraph();

        $this->collector->calculate($graph, $repository);

        $result = $repository->get($nsPath);
        self::assertEqualsWithDelta(0.5, $result->get('abstractness'), 0.001);
    }

    #[Test]
    public function calculate_fullyConcreteNamespace(): void
    {
        // All concrete classes, no abstractions
        $repository = new InMemoryMetricRepository();
        $nsPath = SymbolPath::forNamespace('App\\Concrete');

        $metrics = (new MetricBag())
            ->with('classCount.sum', 5)
            ->with('abstractClassCount.sum', 0)
            ->with('interfaceCount.sum', 0);

        $repository->add($nsPath, $metrics, '', 0);

        $graph = $this->createEmptyGraph();

        $this->collector->calculate($graph, $repository);

        $result = $repository->get($nsPath);
        self::assertEqualsWithDelta(0.0, $result->get('abstractness'), 0.001);
    }

    #[Test]
    public function calculate_fullyAbstractNamespace(): void
    {
        // All interfaces, no concrete classes
        $repository = new InMemoryMetricRepository();
        $nsPath = SymbolPath::forNamespace('App\\Contracts');

        $metrics = (new MetricBag())
            ->with('classCount.sum', 5)
            ->with('abstractClassCount.sum', 2)
            ->with('interfaceCount.sum', 3);

        $repository->add($nsPath, $metrics, '', 0);

        $graph = $this->createEmptyGraph();

        $this->collector->calculate($graph, $repository);

        $result = $repository->get($nsPath);
        self::assertEqualsWithDelta(1.0, $result->get('abstractness'), 0.001);
    }

    #[Test]
    public function calculate_emptyNamespace_returnsZero(): void
    {
        $repository = new InMemoryMetricRepository();
        $nsPath = SymbolPath::forNamespace('App\\Empty');

        $metrics = (new MetricBag())
            ->with('classCount.sum', 0)
            ->with('abstractClassCount.sum', 0)
            ->with('interfaceCount.sum', 0);

        $repository->add($nsPath, $metrics, '', 0);

        $graph = $this->createEmptyGraph();

        $this->collector->calculate($graph, $repository);

        $result = $repository->get($nsPath);
        self::assertEqualsWithDelta(0.0, $result->get('abstractness'), 0.001);
    }

    private function createEmptyGraph(): DependencyGraph
    {
        return new DependencyGraph(
            [],
            [],
            [],
            [],
            [],
            [],
            [],
        );
    }
}
