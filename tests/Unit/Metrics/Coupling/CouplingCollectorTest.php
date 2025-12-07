<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Metrics\Coupling;

use AiMessDetector\Analysis\Dependency\DependencyGraphBuilder;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Dependency\Dependency;
use AiMessDetector\Core\Dependency\DependencyType;
use AiMessDetector\Core\Violation\Location;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Metrics\Coupling\CouplingCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CouplingCollector::class)]
final class CouplingCollectorTest extends TestCase
{
    private CouplingCollector $collector;
    private DependencyGraphBuilder $graphBuilder;

    protected function setUp(): void
    {
        $this->collector = new CouplingCollector();
        $this->graphBuilder = new DependencyGraphBuilder();
    }

    #[Test]
    public function getName_returnsCoupling(): void
    {
        self::assertSame('coupling', $this->collector->getName());
    }

    #[Test]
    public function requires_returnsEmptyArray(): void
    {
        self::assertSame([], $this->collector->requires());
    }

    #[Test]
    public function provides_returnsCouplingMetrics(): void
    {
        self::assertSame(['ca', 'ce', 'instability'], $this->collector->provides());
    }

    #[Test]
    public function calculate_computesClassMetrics(): void
    {
        // App\Foo depends on Vendor\Bar and Vendor\Baz (Ce = 2)
        // Nothing depends on App\Foo (Ca = 0)
        $deps = [
            $this->dep('App\\Foo', 'Vendor\\Bar'),
            $this->dep('App\\Foo', 'Vendor\\Baz'),
        ];

        $graph = $this->graphBuilder->build($deps);
        $repository = new InMemoryMetricRepository();

        $this->collector->calculate($graph, $repository);

        $fooPath = SymbolPath::forClass('App', 'Foo');
        $fooMetrics = $repository->get($fooPath);

        self::assertSame(0, $fooMetrics->get('ca'));
        self::assertSame(2, $fooMetrics->get('ce'));
        self::assertEqualsWithDelta(1.0, $fooMetrics->get('instability'), 0.001);
    }

    #[Test]
    public function calculate_computesAfferentCoupling(): void
    {
        // Both App\Foo and App\Baz depend on Vendor\Bar
        // Vendor\Bar has Ca = 2
        $deps = [
            $this->dep('App\\Foo', 'Vendor\\Bar'),
            $this->dep('App\\Baz', 'Vendor\\Bar'),
        ];

        $graph = $this->graphBuilder->build($deps);
        $repository = new InMemoryMetricRepository();

        $this->collector->calculate($graph, $repository);

        $barPath = SymbolPath::forClass('Vendor', 'Bar');
        $barMetrics = $repository->get($barPath);

        self::assertSame(2, $barMetrics->get('ca'));
        self::assertSame(0, $barMetrics->get('ce'));
        self::assertEqualsWithDelta(0.0, $barMetrics->get('instability'), 0.001);
    }

    #[Test]
    public function calculate_computesInstability(): void
    {
        // App\Service has Ca = 1 (App\Controller depends on it)
        // App\Service has Ce = 2 (depends on Vendor\A and Vendor\B)
        // Instability = 2 / (1 + 2) = 0.666...
        $deps = [
            $this->dep('App\\Controller', 'App\\Service'),
            $this->dep('App\\Service', 'Vendor\\A'),
            $this->dep('App\\Service', 'Vendor\\B'),
        ];

        $graph = $this->graphBuilder->build($deps);
        $repository = new InMemoryMetricRepository();

        $this->collector->calculate($graph, $repository);

        $servicePath = SymbolPath::forClass('App', 'Service');
        $serviceMetrics = $repository->get($servicePath);

        self::assertSame(1, $serviceMetrics->get('ca'));
        self::assertSame(2, $serviceMetrics->get('ce'));
        self::assertEqualsWithDelta(0.666, $serviceMetrics->get('instability'), 0.01);
    }

    #[Test]
    public function calculate_computesNamespaceMetrics(): void
    {
        // App namespace has 2 classes (Foo, Baz) that depend on Vendor
        // Ce for App = 2 unique external classes (Vendor\Bar, Vendor\Qux)
        $deps = [
            $this->dep('App\\Foo', 'Vendor\\Bar'),
            $this->dep('App\\Baz', 'Vendor\\Qux'),
        ];

        $graph = $this->graphBuilder->build($deps);
        $repository = new InMemoryMetricRepository();

        $this->collector->calculate($graph, $repository);

        $appNsPath = SymbolPath::forNamespace('App');
        $appNsMetrics = $repository->get($appNsPath);

        self::assertSame(0, $appNsMetrics->get('ca'));
        self::assertSame(2, $appNsMetrics->get('ce'));
        self::assertEqualsWithDelta(1.0, $appNsMetrics->get('instability'), 0.001);
    }

    #[Test]
    public function calculate_isolatedClass_hasZeroInstability(): void
    {
        // A class with no dependencies and no dependents
        // Still appears in the graph as both source and target
        $deps = [
            $this->dep('App\\Foo', 'App\\Bar'),
        ];

        $graph = $this->graphBuilder->build($deps);
        $repository = new InMemoryMetricRepository();

        $this->collector->calculate($graph, $repository);

        // Bar only appears as target, so Ce = 0
        $barPath = SymbolPath::forClass('App', 'Bar');
        $barMetrics = $repository->get($barPath);

        self::assertSame(1, $barMetrics->get('ca'));
        self::assertSame(0, $barMetrics->get('ce'));
        self::assertEqualsWithDelta(0.0, $barMetrics->get('instability'), 0.001);
    }

    #[Test]
    public function calculate_handlesGlobalNamespaceClasses(): void
    {
        $deps = [
            $this->dep('GlobalClass', 'Vendor\\Service'),
        ];

        $graph = $this->graphBuilder->build($deps);
        $repository = new InMemoryMetricRepository();

        $this->collector->calculate($graph, $repository);

        // Global class should be registered with empty namespace
        $globalPath = SymbolPath::forClass('', 'GlobalClass');
        $metrics = $repository->get($globalPath);

        self::assertSame(0, $metrics->get('ca'));
        self::assertSame(1, $metrics->get('ce'));
    }

    private function dep(string $source, string $target): Dependency
    {
        return new Dependency(
            $source,
            $target,
            DependencyType::New_,
            new Location('/test.php', 1),
        );
    }
}
