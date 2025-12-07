<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Aggregator;

use AiMessDetector\Analysis\Aggregator\MetricAggregator;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MetricAggregator::class)]
final class MetricAggregatorTest extends TestCase
{
    #[Test]
    public function itAggregatesMetricsByNamespace(): void
    {
        $repository = new InMemoryMetricRepository();

        // Add methods with CCN
        $method1Metrics = new MetricBag();
        $method1Metrics->set('ccn', 5);
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'UserService', 'find'),
            $method1Metrics,
            'src/Service/UserService.php',
            10,
        );

        $method2Metrics = new MetricBag();
        $method2Metrics->set('ccn', 3);
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'UserService', 'save'),
            $method2Metrics,
            'src/Service/UserService.php',
            30,
        );

        $aggregator = $this->createAggregator();
        $aggregator->aggregate($repository);

        // Check class-level aggregation
        $classMetrics = $repository->get(SymbolPath::forClass('App\\Service', 'UserService'));
        self::assertSame(8, (int) $classMetrics->get('ccn.sum')); // 5 + 3
        self::assertEquals(4.0, $classMetrics->get('ccn.avg')); // (5 + 3) / 2 - use assertEquals for int/float comparison
        self::assertSame(5, (int) $classMetrics->get('ccn.max'));
        self::assertSame(2, $classMetrics->get('symbolMethodCount')); // 2 methods in class

        // Check namespace-level aggregation
        $nsMetrics = $repository->get(SymbolPath::forNamespace('App\\Service'));
        self::assertInstanceOf(MetricBag::class, $nsMetrics);
        self::assertSame(2, $nsMetrics->get('symbolMethodCount'));
        self::assertSame(8, (int) $nsMetrics->get('ccn.sum')); // Sum of class ccn.sum
        self::assertEquals(8.0, $nsMetrics->get('ccn.avg')); // Avg of class ccn.sum (only one class with sum 8)
        self::assertSame(8, (int) $nsMetrics->get('ccn.max'));
    }

    #[Test]
    public function itAggregatesMethodCountAtClassLevel(): void
    {
        $repository = new InMemoryMetricRepository();

        // Class with 3 methods
        $method1 = new MetricBag();
        $method1->set('ccn', 2);
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'OrderService', 'create'),
            $method1,
            'src/Service/OrderService.php',
            10,
        );

        $method2 = new MetricBag();
        $method2->set('ccn', 5);
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'OrderService', 'update'),
            $method2,
            'src/Service/OrderService.php',
            30,
        );

        $method3 = new MetricBag();
        $method3->set('ccn', 8);
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'OrderService', 'delete'),
            $method3,
            'src/Service/OrderService.php',
            50,
        );

        $aggregator = $this->createAggregator();
        $aggregator->aggregate($repository);

        // Check class-level metrics
        $classMetrics = $repository->get(SymbolPath::forClass('App\\Service', 'OrderService'));

        // Method count
        self::assertSame(3, $classMetrics->get('symbolMethodCount'));

        // CCN aggregations
        self::assertSame(15, (int) $classMetrics->get('ccn.sum')); // 2 + 5 + 8
        self::assertEquals(5.0, $classMetrics->get('ccn.avg')); // (2 + 5 + 8) / 3
        self::assertSame(8, (int) $classMetrics->get('ccn.max')); // max is 8
    }

    #[Test]
    public function itAggregatesProjectLevelMetrics(): void
    {
        $repository = new InMemoryMetricRepository();

        // Namespace 1
        $method1 = new MetricBag();
        $method1->set('ccn', 4);
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'ServiceA', 'execute'),
            $method1,
            'src/Service/ServiceA.php',
            10,
        );

        // Namespace 2
        $method2 = new MetricBag();
        $method2->set('ccn', 6);
        $repository->add(
            SymbolPath::forMethod('App\\Repository', 'RepoA', 'find'),
            $method2,
            'src/Repository/RepoA.php',
            10,
        );

        $aggregator = $this->createAggregator();
        $aggregator->aggregate($repository);

        // Project level (empty namespace)
        $projectMetrics = $repository->get(SymbolPath::forNamespace(''));

        self::assertInstanceOf(MetricBag::class, $projectMetrics);
        self::assertSame(2, $projectMetrics->get('symbolMethodCount'));
        self::assertSame(10, (int) $projectMetrics->get('ccn.sum')); // 4 + 6
        self::assertSame(6, (int) $projectMetrics->get('ccn.max'));
    }

    #[Test]
    public function itHandlesEmptyRepository(): void
    {
        $repository = new InMemoryMetricRepository();

        $aggregator = $this->createAggregator();
        $aggregator->aggregate($repository);

        // No namespaces, so no project metrics
        $projectMetrics = $repository->get(SymbolPath::forNamespace(''));

        // Empty MetricBag is returned for non-existent symbols
        self::assertInstanceOf(MetricBag::class, $projectMetrics);
        self::assertSame([], $projectMetrics->all());
    }

    #[Test]
    public function itHandlesNamespaceWithoutMethods(): void
    {
        $repository = new InMemoryMetricRepository();

        // Add file-level metrics only (no methods)
        $fileMetrics = new MetricBag();
        $fileMetrics->set('loc', 50);
        $fileMetrics->set('classCount', 1);
        $repository->add(
            SymbolPath::forFile('src/Entity/User.php'),
            $fileMetrics,
            'src/Entity/User.php',
            1,
        );

        // Add a class placeholder to register namespace
        $classMetrics = new MetricBag();
        $repository->add(
            SymbolPath::forClass('App\\Entity', 'User'),
            $classMetrics,
            'src/Entity/User.php',
            1,
        );

        $aggregator = $this->createAggregator();
        $aggregator->aggregate($repository);

        $nsMetrics = $repository->get(SymbolPath::forNamespace('App\\Entity'));

        self::assertInstanceOf(MetricBag::class, $nsMetrics);
        self::assertSame(0, $nsMetrics->get('symbolMethodCount'));
        // CCN aggregation won't have values since there are no methods
        self::assertNull($nsMetrics->get('ccn.sum'));
    }

    #[Test]
    public function itAggregatesLocMetrics(): void
    {
        $repository = new InMemoryMetricRepository();

        // Add file with LOC metrics
        $file1Metrics = new MetricBag();
        $file1Metrics->set('loc', 100);
        $file1Metrics->set('lloc', 80);
        $file1Metrics->set('cloc', 10);
        $repository->add(
            SymbolPath::forFile('src/Service/ServiceA.php'),
            $file1Metrics,
            'src/Service/ServiceA.php',
            1,
        );

        // Add class to register namespace
        $classMetrics = new MetricBag();
        $repository->add(
            SymbolPath::forClass('App\\Service', 'ServiceA'),
            $classMetrics,
            'src/Service/ServiceA.php',
            1,
        );

        $aggregator = $this->createAggregator();
        $aggregator->aggregate($repository);

        $nsMetrics = $repository->get(SymbolPath::forNamespace('App\\Service'));

        // LOC metrics should be aggregated
        self::assertSame(100, (int) $nsMetrics->get('loc.sum'));
        self::assertSame(80, (int) $nsMetrics->get('lloc.sum'));
        self::assertSame(10, (int) $nsMetrics->get('cloc.sum'));
    }

    #[Test]
    public function itAggregatesClassCountMetrics(): void
    {
        $repository = new InMemoryMetricRepository();

        // Add files with class counts
        $file1Metrics = new MetricBag();
        $file1Metrics->set('classCount', 2);
        $file1Metrics->set('interfaceCount', 1);
        $repository->add(
            SymbolPath::forFile('src/Service/Services.php'),
            $file1Metrics,
            'src/Service/Services.php',
            1,
        );

        // Add class to register namespace
        $classMetrics = new MetricBag();
        $repository->add(
            SymbolPath::forClass('App\\Service', 'ServiceA'),
            $classMetrics,
            'src/Service/Services.php',
            1,
        );

        $aggregator = $this->createAggregator();
        $aggregator->aggregate($repository);

        $nsMetrics = $repository->get(SymbolPath::forNamespace('App\\Service'));

        self::assertSame(2, (int) $nsMetrics->get('classCount.sum'));
        self::assertSame(1, (int) $nsMetrics->get('interfaceCount.sum'));
    }

    private function createAggregator(): MetricAggregator
    {
        return new MetricAggregator([
            new CyclomaticComplexityCollector(),
            new ClassCountCollector(),
            new LocCollector(),
        ]);
    }
}
