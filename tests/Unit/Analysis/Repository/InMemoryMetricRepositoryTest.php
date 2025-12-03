<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Repository;

use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Metric\AggregatedMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\SymbolType;
use AiMessDetector\Core\Violation\SymbolPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryMetricRepository::class)]
final class InMemoryMetricRepositoryTest extends TestCase
{
    #[Test]
    public function itStoresAndRetrievesMetrics(): void
    {
        $repository = new InMemoryMetricRepository();

        $symbol = SymbolPath::forMethod('App\\Service', 'UserService', 'calculate');
        $metrics = new MetricBag();
        $metrics->set('ccn', 5);

        $repository->add($symbol, $metrics, 'src/Service/UserService.php', 42);

        $retrieved = $repository->get($symbol);

        self::assertInstanceOf(MetricBag::class, $retrieved);
        self::assertSame(5, $retrieved->get('ccn'));
    }

    #[Test]
    public function itReturnsEmptyMetricBagForUnknownSymbol(): void
    {
        $repository = new InMemoryMetricRepository();

        $retrieved = $repository->get(SymbolPath::forClass('Unknown', 'Class'));

        self::assertInstanceOf(MetricBag::class, $retrieved);
        self::assertSame([], $retrieved->all());
    }

    #[Test]
    public function itStoresAndRetrievesAggregatedMetrics(): void
    {
        $repository = new InMemoryMetricRepository();

        $symbol = SymbolPath::forNamespace('App\\Service');
        $aggregated = new AggregatedMetrics(
            namespace: 'App\\Service',
            classCount: 10,
            methodCount: 50,
            totalLoc: 1000,
            avgCyclomaticComplexity: 3.5,
            maxCyclomaticComplexity: 15,
            avgLoc: 20.0,
            firstFile: 'src/Service/UserService.php',
        );

        $repository->setAggregated($symbol, $aggregated);

        $retrieved = $repository->get($symbol);

        self::assertInstanceOf(AggregatedMetrics::class, $retrieved);
        self::assertSame(10, $retrieved->classCount);
        self::assertSame(50, $retrieved->methodCount);
    }

    #[Test]
    public function itChecksExistence(): void
    {
        $repository = new InMemoryMetricRepository();

        $existing = SymbolPath::forClass('App', 'Test');
        $repository->add($existing, new MetricBag(), 'test.php', 1);

        self::assertTrue($repository->has($existing));
        self::assertFalse($repository->has(SymbolPath::forClass('Unknown', 'Class')));
    }

    #[Test]
    public function itIteratesOverMethods(): void
    {
        $repository = new InMemoryMetricRepository();

        $method1 = SymbolPath::forMethod('App', 'Service', 'method1');
        $method2 = SymbolPath::forMethod('App', 'Service', 'method2');
        $class = SymbolPath::forClass('App', 'Service');

        $repository->add($method1, new MetricBag(), 'test.php', 10);
        $repository->add($method2, new MetricBag(), 'test.php', 20);
        $repository->add($class, new MetricBag(), 'test.php', 1);

        $methods = iterator_to_array($repository->all(SymbolType::Method), false);

        self::assertCount(2, $methods);
    }

    #[Test]
    public function itIteratesOverClasses(): void
    {
        $repository = new InMemoryMetricRepository();

        $method = SymbolPath::forMethod('App', 'Service', 'method');
        $class1 = SymbolPath::forClass('App', 'Service');
        $class2 = SymbolPath::forClass('App', 'Repository');

        $repository->add($method, new MetricBag(), 'test.php', 10);
        $repository->add($class1, new MetricBag(), 'test.php', 1);
        $repository->add($class2, new MetricBag(), 'test2.php', 1);

        $classes = iterator_to_array($repository->all(SymbolType::Class_), false);

        self::assertCount(2, $classes);
    }

    #[Test]
    public function itIteratesOverNamespaces(): void
    {
        $repository = new InMemoryMetricRepository();

        $ns1 = SymbolPath::forNamespace('App\\Service');
        $ns2 = SymbolPath::forNamespace('App\\Repository');
        $class = SymbolPath::forClass('App\\Service', 'Test');

        $repository->setAggregated($ns1, new AggregatedMetrics(
            'App\\Service',
            5,
            20,
            500,
            2.5,
            10,
            25.0,
            'test.php',
        ));
        $repository->setAggregated($ns2, new AggregatedMetrics(
            'App\\Repository',
            3,
            15,
            300,
            2.0,
            8,
            20.0,
            'test2.php',
        ));
        $repository->add($class, new MetricBag(), 'test.php', 1);

        $namespaces = iterator_to_array($repository->all(SymbolType::Namespace_), false);

        self::assertCount(2, $namespaces);
    }

    #[Test]
    public function itReturnsAllNamespaces(): void
    {
        $repository = new InMemoryMetricRepository();

        $repository->add(
            SymbolPath::forClass('App\\Service', 'UserService'),
            new MetricBag(),
            'src/Service/UserService.php',
            1,
        );
        $repository->add(
            SymbolPath::forClass('App\\Repository', 'UserRepository'),
            new MetricBag(),
            'src/Repository/UserRepository.php',
            1,
        );
        $repository->add(
            SymbolPath::forClass('App\\Service', 'OrderService'),
            new MetricBag(),
            'src/Service/OrderService.php',
            1,
        );

        $namespaces = $repository->getNamespaces();

        self::assertSame(['App\\Repository', 'App\\Service'], $namespaces);
    }

    #[Test]
    public function itReturnsSymbolsForNamespace(): void
    {
        $repository = new InMemoryMetricRepository();

        $repository->add(
            SymbolPath::forClass('App\\Service', 'UserService'),
            new MetricBag(),
            'src/Service/UserService.php',
            1,
        );
        $repository->add(
            SymbolPath::forClass('App\\Repository', 'UserRepository'),
            new MetricBag(),
            'src/Repository/UserRepository.php',
            1,
        );
        $repository->add(
            SymbolPath::forMethod('App\\Service', 'UserService', 'find'),
            new MetricBag(),
            'src/Service/UserService.php',
            10,
        );

        $serviceSymbols = iterator_to_array($repository->forNamespace('App\\Service'), false);

        self::assertCount(2, $serviceSymbols);
    }
}
