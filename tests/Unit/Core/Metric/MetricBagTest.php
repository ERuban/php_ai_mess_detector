<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Core\Metric;

use AiMessDetector\Core\Metric\MetricBag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MetricBag::class)]
final class MetricBagTest extends TestCase
{
    public function testSetAndGet(): void
    {
        $bag = new MetricBag();
        $bag->set('complexity', 5);
        $bag->set('loc', 100.5);

        self::assertSame(5, $bag->get('complexity'));
        self::assertSame(100.5, $bag->get('loc'));
    }

    public function testGetReturnsNullForNonexistentMetric(): void
    {
        $bag = new MetricBag();

        self::assertNull($bag->get('nonexistent'));
    }

    public function testHas(): void
    {
        $bag = new MetricBag();
        $bag->set('complexity', 5);

        self::assertTrue($bag->has('complexity'));
        self::assertFalse($bag->has('nonexistent'));
    }

    public function testAll(): void
    {
        $bag = new MetricBag();
        $bag->set('complexity', 5);
        $bag->set('loc', 100);

        self::assertSame(
            ['complexity' => 5, 'loc' => 100],
            $bag->all(),
        );
    }

    public function testMerge(): void
    {
        $bag1 = new MetricBag();
        $bag1->set('complexity', 5);
        $bag1->set('loc', 100);

        $bag2 = new MetricBag();
        $bag2->set('npath', 10);
        $bag2->set('loc', 200); // Override

        $merged = $bag1->merge($bag2);

        self::assertSame(5, $merged->get('complexity'));
        self::assertSame(200, $merged->get('loc')); // Value from $bag2
        self::assertSame(10, $merged->get('npath'));
    }

    public function testMergeDoesNotModifyOriginalBags(): void
    {
        $bag1 = new MetricBag();
        $bag1->set('complexity', 5);

        $bag2 = new MetricBag();
        $bag2->set('loc', 100);

        $bag1->merge($bag2);

        self::assertFalse($bag1->has('loc'));
        self::assertFalse($bag2->has('complexity'));
    }

    public function testWithPrefix(): void
    {
        $bag = new MetricBag();
        $bag->set('complexity', 5);
        $bag->set('loc', 100);

        $prefixed = $bag->withPrefix('method.');

        self::assertSame(5, $prefixed->get('method.complexity'));
        self::assertSame(100, $prefixed->get('method.loc'));
        self::assertNull($prefixed->get('complexity'));
    }

    public function testSerializeAndUnserialize(): void
    {
        $bag = new MetricBag();
        $bag->set('complexity', 5);
        $bag->set('loc', 100.5);

        $serialized = serialize($bag);
        /** @var MetricBag $unserialized */
        $unserialized = unserialize($serialized);

        self::assertSame(5, $unserialized->get('complexity'));
        self::assertSame(100.5, $unserialized->get('loc'));
    }
}
