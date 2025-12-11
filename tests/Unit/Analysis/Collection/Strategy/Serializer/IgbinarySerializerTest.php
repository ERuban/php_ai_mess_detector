<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Collection\Strategy\Serializer;

use AiMessDetector\Analysis\Collection\Strategy\Serializer\IgbinarySerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(IgbinarySerializer::class)]
#[RequiresPhpExtension('igbinary')]
final class IgbinarySerializerTest extends TestCase
{
    private IgbinarySerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new IgbinarySerializer();
    }

    public function testIsAvailable(): void
    {
        // Тест запускается только если расширение доступно
        self::assertTrue($this->serializer->isAvailable());
    }

    public function testGetPriority(): void
    {
        // Высокий приоритет — используется по умолчанию
        self::assertSame(100, $this->serializer->getPriority());
    }

    public function testSerializeScalar(): void
    {
        $data = 42;
        $serialized = $this->serializer->serialize($data);

        $expected = igbinary_serialize($data);
        self::assertNotNull($expected);
        self::assertSame($expected, $serialized);
    }

    public function testUnserializeScalar(): void
    {
        $data = 42;
        $serialized = igbinary_serialize($data);
        self::assertNotNull($serialized);
        $unserialized = $this->serializer->unserialize($serialized);

        self::assertSame($data, $unserialized);
    }

    public function testSerializeArray(): void
    {
        $data = ['foo' => 'bar', 'nested' => ['a' => 1, 'b' => 2]];
        $serialized = $this->serializer->serialize($data);

        $expected = igbinary_serialize($data);
        self::assertNotNull($expected);
        self::assertSame($expected, $serialized);
    }

    public function testUnserializeArray(): void
    {
        $data = ['foo' => 'bar', 'nested' => ['a' => 1, 'b' => 2]];
        $serialized = igbinary_serialize($data);
        self::assertNotNull($serialized);
        $unserialized = $this->serializer->unserialize($serialized);

        self::assertSame($data, $unserialized);
    }

    public function testSerializeObject(): void
    {
        $data = new stdClass();
        $data->property = 'value';
        $serialized = $this->serializer->serialize($data);

        $expected = igbinary_serialize($data);
        self::assertNotNull($expected);
        self::assertSame($expected, $serialized);
    }

    public function testUnserializeObject(): void
    {
        $data = new stdClass();
        $data->property = 'value';
        $serialized = igbinary_serialize($data);
        self::assertNotNull($serialized);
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

    public function testIsSmallerThanPhpSerialize(): void
    {
        // Igbinary должен давать меньший размер
        $data = array_fill(0, 100, 'test string value');

        $igbinarySerialized = $this->serializer->serialize($data);
        $phpSerialized = serialize($data);

        self::assertLessThan(
            \strlen($phpSerialized),
            \strlen($igbinarySerialized),
            'Igbinary serialization should produce smaller output than PHP serialize',
        );
    }
}
