<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Collection\Strategy\Serializer;

use AiMessDetector\Analysis\Collection\Strategy\Serializer\PhpSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(PhpSerializer::class)]
final class PhpSerializerTest extends TestCase
{
    private PhpSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new PhpSerializer();
    }

    public function testIsAvailable(): void
    {
        // PHP serialize/unserialize всегда доступны
        self::assertTrue($this->serializer->isAvailable());
    }

    public function testGetPriority(): void
    {
        // Низкий приоритет — используется как fallback
        self::assertSame(0, $this->serializer->getPriority());
    }

    public function testSerializeScalar(): void
    {
        $data = 42;
        $serialized = $this->serializer->serialize($data);

        self::assertSame(serialize($data), $serialized);
    }

    public function testUnserializeScalar(): void
    {
        $data = 42;
        $serialized = serialize($data);
        $unserialized = $this->serializer->unserialize($serialized);

        self::assertSame($data, $unserialized);
    }

    public function testSerializeArray(): void
    {
        $data = ['foo' => 'bar', 'nested' => ['a' => 1, 'b' => 2]];
        $serialized = $this->serializer->serialize($data);

        self::assertSame(serialize($data), $serialized);
    }

    public function testUnserializeArray(): void
    {
        $data = ['foo' => 'bar', 'nested' => ['a' => 1, 'b' => 2]];
        $serialized = serialize($data);
        $unserialized = $this->serializer->unserialize($serialized);

        self::assertSame($data, $unserialized);
    }

    public function testSerializeObject(): void
    {
        $data = new stdClass();
        $data->property = 'value';
        $serialized = $this->serializer->serialize($data);

        self::assertSame(serialize($data), $serialized);
    }

    public function testUnserializeObject(): void
    {
        $data = new stdClass();
        $data->property = 'value';
        $serialized = serialize($data);
        $unserialized = $this->serializer->unserialize($serialized);

        self::assertEquals($data, $unserialized);
    }

    public function testRoundTrip(): void
    {
        $data = [
            'string' => 'test',
            'int' => 123,
            'float' => 45.67,
            'bool' => true,
            'null' => null,
            'array' => [1, 2, 3],
            'object' => (object) ['key' => 'value'],
        ];

        $serialized = $this->serializer->serialize($data);
        $unserialized = $this->serializer->unserialize($serialized);

        self::assertEquals($data, $unserialized);
    }
}
