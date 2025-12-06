<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Repository;

use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Symbol\SymbolType;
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
    public function itMergesMetricsForSameSymbol(): void
    {
        $repository = new InMemoryMetricRepository();

        $symbol = SymbolPath::forNamespace('App\\Service');

        // First add
        $metrics1 = new MetricBag();
        $metrics1->set('classCount.sum', 10);
        $metrics1->set('methodCount', 50);
        $repository->add($symbol, $metrics1, 'src/Service/UserService.php', 0);

        // Second add should merge
        $metrics2 = new MetricBag();
        $metrics2->set('ccn.sum', 100);
        $metrics2->set('ccn.avg', 3.5);
        $repository->add($symbol, $metrics2, 'src/Service/UserService.php', 0);

        $retrieved = $repository->get($symbol);

        self::assertInstanceOf(MetricBag::class, $retrieved);
        self::assertSame(10, $retrieved->get('classCount.sum'));
        self::assertSame(50, $retrieved->get('methodCount'));
        self::assertSame(100, $retrieved->get('ccn.sum'));
        self::assertSame(3.5, $retrieved->get('ccn.avg'));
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

        $ns1Metrics = new MetricBag();
        $ns1Metrics->set('classCount.sum', 5);
        $repository->add($ns1, $ns1Metrics, 'test.php', 0);

        $ns2Metrics = new MetricBag();
        $ns2Metrics->set('classCount.sum', 3);
        $repository->add($ns2, $ns2Metrics, 'test2.php', 0);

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
