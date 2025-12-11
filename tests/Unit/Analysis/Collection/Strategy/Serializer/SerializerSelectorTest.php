<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Collection\Strategy\Serializer;

use AiMessDetector\Analysis\Collection\Strategy\Serializer\IgbinarySerializer;
use AiMessDetector\Analysis\Collection\Strategy\Serializer\PhpSerializer;
use AiMessDetector\Analysis\Collection\Strategy\Serializer\SerializerInterface;
use AiMessDetector\Analysis\Collection\Strategy\Serializer\SerializerSelector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SerializerSelector::class)]
final class SerializerSelectorTest extends TestCase
{
    public function testSelectHighestPriorityAvailable(): void
    {
        // Создаём моки сериализаторов с разными приоритетами
        $lowPriority = $this->createMock(SerializerInterface::class);
        $lowPriority->method('isAvailable')->willReturn(true);
        $lowPriority->method('getPriority')->willReturn(10);

        $highPriority = $this->createMock(SerializerInterface::class);
        $highPriority->method('isAvailable')->willReturn(true);
        $highPriority->method('getPriority')->willReturn(100);

        $mediumPriority = $this->createMock(SerializerInterface::class);
        $mediumPriority->method('isAvailable')->willReturn(true);
        $mediumPriority->method('getPriority')->willReturn(50);

        $selector = new SerializerSelector([
            $lowPriority,
            $highPriority,
            $mediumPriority,
        ]);

        $selected = $selector->select();

        self::assertSame($highPriority, $selected);
    }

    public function testSkipsUnavailableSerializers(): void
    {
        $unavailable = $this->createMock(SerializerInterface::class);
        $unavailable->method('isAvailable')->willReturn(false);
        $unavailable->method('getPriority')->willReturn(100);

        $available = $this->createMock(SerializerInterface::class);
        $available->method('isAvailable')->willReturn(true);
        $available->method('getPriority')->willReturn(50);

        $selector = new SerializerSelector([
            $unavailable,
            $available,
        ]);

        $selected = $selector->select();

        self::assertSame($available, $selected);
    }

    public function testThrowsExceptionWhenNoSerializersAvailable(): void
    {
        $unavailable1 = $this->createMock(SerializerInterface::class);
        $unavailable1->method('isAvailable')->willReturn(false);

        $unavailable2 = $this->createMock(SerializerInterface::class);
        $unavailable2->method('isAvailable')->willReturn(false);

        $selector = new SerializerSelector([
            $unavailable1,
            $unavailable2,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No serializer available');

        $selector->select();
    }

    public function testThrowsExceptionWhenEmptyArray(): void
    {
        $selector = new SerializerSelector([]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No serializer available');

        $selector->select();
    }

    public function testCreateDefaultContainsBothSerializers(): void
    {
        $selector = SerializerSelector::createDefault();
        $selected = $selector->select();

        // Должен выбрать один из доступных сериализаторов
        self::assertInstanceOf(SerializerInterface::class, $selected);

        // Если igbinary доступен — выберет его (приоритет 100)
        // Иначе выберет PhpSerializer (приоритет 0)
        if (\extension_loaded('igbinary')) {
            self::assertInstanceOf(IgbinarySerializer::class, $selected);
        } else {
            self::assertInstanceOf(PhpSerializer::class, $selected);
        }
    }

    public function testDefaultSelectorAlwaysHasAtLeastPhpSerializer(): void
    {
        $selector = SerializerSelector::createDefault();

        // PhpSerializer всегда доступен, поэтому select() не должен бросить исключение
        $selected = $selector->select();

        self::assertTrue($selected->isAvailable());
    }

    public function testPriorityOrderingWithEqualPriorities(): void
    {
        $serializer1 = $this->createMock(SerializerInterface::class);
        $serializer1->method('isAvailable')->willReturn(true);
        $serializer1->method('getPriority')->willReturn(50);

        $serializer2 = $this->createMock(SerializerInterface::class);
        $serializer2->method('isAvailable')->willReturn(true);
        $serializer2->method('getPriority')->willReturn(50);

        $selector = new SerializerSelector([
            $serializer1,
            $serializer2,
        ]);

        $selected = $selector->select();

        // При одинаковом приоритете должен выбрать один из них
        // (порядок зависит от стабильности сортировки)
        self::assertContains($selected, [$serializer1, $serializer2]);
    }
}
