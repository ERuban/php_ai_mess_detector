<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Aggregator;

use AiMessDetector\Analysis\Aggregator\MetricAggregator;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Metric\AggregatedMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Violation\SymbolPath;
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

        // Add class
        $classMetrics = new MetricBag();
        $classMetrics->set('loc', 100);
        $repository->add(
            SymbolPath::forClass('App\\Service', 'UserService'),
            $classMetrics,
            'src/Service/UserService.php',
            1,
        );

        // Add methods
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

        $aggregator = new MetricAggregator();
        $aggregator->aggregate($repository);

        $nsMetrics = $repository->get(SymbolPath::forNamespace('App\\Service'));

        self::assertInstanceOf(AggregatedMetrics::class, $nsMetrics);
        self::assertSame(1, $nsMetrics->classCount);
        self::assertSame(2, $nsMetrics->methodCount);
        self::assertSame(100, $nsMetrics->totalLoc);
        self::assertSame(4.0, $nsMetrics->avgCyclomaticComplexity); // (5 + 3) / 2
        self::assertSame(5, $nsMetrics->maxCyclomaticComplexity);
    }

    #[Test]
    public function itAggregatesProjectLevelMetrics(): void
    {
        $repository = new InMemoryMetricRepository();

        // Namespace 1
        $class1 = new MetricBag();
        $class1->set('loc', 100);
        $repository->add(
            SymbolPath::forClass('App\\Service', 'ServiceA'),
            $class1,
            'src/Service/ServiceA.php',
            1,
        );

        $method1 = new MetricBag();
        $method1->set('ccn', 4);
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'ServiceA', 'execute'),
            $method1,
            'src/Service/ServiceA.php',
            10,
        );

        // Namespace 2
        $class2 = new MetricBag();
        $class2->set('loc', 200);
        $repository->add(
            SymbolPath::forClass('App\\Repository', 'RepoA'),
            $class2,
            'src/Repository/RepoA.php',
            1,
        );

        $method2 = new MetricBag();
        $method2->set('ccn', 6);
        $repository->add(
            SymbolPath::forMethod('App\\Repository', 'RepoA', 'find'),
            $method2,
            'src/Repository/RepoA.php',
            10,
        );

        $aggregator = new MetricAggregator();
        $aggregator->aggregate($repository);

        // Project level (empty namespace)
        $projectMetrics = $repository->get(SymbolPath::forNamespace(''));

        self::assertInstanceOf(AggregatedMetrics::class, $projectMetrics);
        self::assertSame(2, $projectMetrics->classCount);
        self::assertSame(2, $projectMetrics->methodCount);
        self::assertSame(300, $projectMetrics->totalLoc);
        self::assertSame(5.0, $projectMetrics->avgCyclomaticComplexity); // (4 + 6) / 2
        self::assertSame(6, $projectMetrics->maxCyclomaticComplexity);
    }

    #[Test]
    public function itHandlesEmptyRepository(): void
    {
        $repository = new InMemoryMetricRepository();

        $aggregator = new MetricAggregator();
        $aggregator->aggregate($repository);

        $projectMetrics = $repository->get(SymbolPath::forNamespace(''));

        self::assertInstanceOf(AggregatedMetrics::class, $projectMetrics);
        self::assertSame(0, $projectMetrics->classCount);
        self::assertSame(0, $projectMetrics->methodCount);
        self::assertSame(0.0, $projectMetrics->avgCyclomaticComplexity);
    }

    #[Test]
    public function itHandlesNamespaceWithoutMethods(): void
    {
        $repository = new InMemoryMetricRepository();

        $classMetrics = new MetricBag();
        $classMetrics->set('loc', 50);
        $repository->add(
            SymbolPath::forClass('App\\Entity', 'User'),
            $classMetrics,
            'src/Entity/User.php',
            1,
        );

        $aggregator = new MetricAggregator();
        $aggregator->aggregate($repository);

        $nsMetrics = $repository->get(SymbolPath::forNamespace('App\\Entity'));

        self::assertInstanceOf(AggregatedMetrics::class, $nsMetrics);
        self::assertSame(1, $nsMetrics->classCount);
        self::assertSame(0, $nsMetrics->methodCount);
        self::assertSame(0.0, $nsMetrics->avgCyclomaticComplexity);
        self::assertSame(0, $nsMetrics->maxCyclomaticComplexity);
    }
}
