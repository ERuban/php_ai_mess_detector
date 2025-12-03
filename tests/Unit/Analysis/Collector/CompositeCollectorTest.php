<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Collector;

use AiMessDetector\Analysis\Collector\CompositeCollector;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricCollectorInterface;
use Generator;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SplFileInfo;
use stdClass;

#[CoversClass(CompositeCollector::class)]
final class CompositeCollectorTest extends TestCase
{
    #[Test]
    public function itMergesMetricsFromAllCollectors(): void
    {
        $metrics1 = new MetricBag();
        $metrics1->set('loc', 100);

        $metrics2 = new MetricBag();
        $metrics2->set('ccn', 5);

        $collector1 = $this->createCollector('loc', $metrics1);
        $collector2 = $this->createCollector('ccn', $metrics2);

        $composite = new CompositeCollector([$collector1, $collector2]);
        $result = $composite->collect(new SplFileInfo(__FILE__), []);

        self::assertSame(100, $result->get('loc'));
        self::assertSame(5, $result->get('ccn'));
    }

    #[Test]
    public function itReturnsEmptyBagWithNoCollectors(): void
    {
        $composite = new CompositeCollector([]);
        $result = $composite->collect(new SplFileInfo(__FILE__), []);

        self::assertSame([], $result->all());
    }

    #[Test]
    public function itResetsAllCollectors(): void
    {
        $collector1 = $this->createMock(MetricCollectorInterface::class);
        $collector1->expects(self::once())->method('reset');
        $collector1->method('getVisitor')->willReturn(new class extends NodeVisitorAbstract {});

        $collector2 = $this->createMock(MetricCollectorInterface::class);
        $collector2->expects(self::once())->method('reset');
        $collector2->method('getVisitor')->willReturn(new class extends NodeVisitorAbstract {});

        $composite = new CompositeCollector([$collector1, $collector2]);
        $composite->reset();
    }

    #[Test]
    public function itExposesCollectors(): void
    {
        $collector1 = $this->createCollector('test1', new MetricBag());
        $collector2 = $this->createCollector('test2', new MetricBag());

        $composite = new CompositeCollector([$collector1, $collector2]);

        self::assertCount(2, $composite->getCollectors());
    }

    #[Test]
    public function itAcceptsIterableOfCollectors(): void
    {
        $metrics = new MetricBag();
        $metrics->set('from_generator', 42);

        $collector = $this->createCollector('gen', $metrics);

        $generator = (static function () use ($collector): Generator {
            yield $collector;
        })();

        $composite = new CompositeCollector($generator);
        $result = $composite->collect(new SplFileInfo(__FILE__), []);

        self::assertSame(42, $result->get('from_generator'));
    }

    #[Test]
    public function itTraversesAstWithAllVisitors(): void
    {
        $callTracker = new stdClass();
        $callTracker->visitor1Called = false;
        $callTracker->visitor2Called = false;

        $visitor1 = new TrackingVisitor($callTracker, 'visitor1Called');
        $visitor2 = new TrackingVisitor($callTracker, 'visitor2Called');

        $collector1 = $this->createMock(MetricCollectorInterface::class);
        $collector1->method('getVisitor')->willReturn($visitor1);
        $collector1->method('collect')->willReturn(new MetricBag());

        $collector2 = $this->createMock(MetricCollectorInterface::class);
        $collector2->method('getVisitor')->willReturn($visitor2);
        $collector2->method('collect')->willReturn(new MetricBag());

        $composite = new CompositeCollector([$collector1, $collector2]);
        $composite->collect(new SplFileInfo(__FILE__), []);

        self::assertTrue($callTracker->visitor1Called);
        self::assertTrue($callTracker->visitor2Called);
    }

    private function createCollector(string $name, MetricBag $metrics): MetricCollectorInterface
    {
        $collector = $this->createMock(MetricCollectorInterface::class);
        $collector->method('getName')->willReturn($name);
        $collector->method('getVisitor')->willReturn(new class extends NodeVisitorAbstract {});
        $collector->method('collect')->willReturn($metrics);

        return $collector;
    }
}

/**
 * @internal
 */
final class TrackingVisitor extends NodeVisitorAbstract
{
    public function __construct(
        private readonly stdClass $tracker,
        private readonly string $property,
    ) {}

    /**
     * @param Node[] $nodes
     */
    public function beforeTraverse(array $nodes): ?array
    {
        $this->tracker->{$this->property} = true;

        return null;
    }
}
