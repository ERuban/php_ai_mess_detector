<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Rules\Size;

use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Rules\Size\NamespaceSizeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NamespaceSizeOptions::class)]
final class NamespaceSizeOptionsTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $options = new NamespaceSizeOptions();

        self::assertTrue($options->enabled);
        self::assertSame(10, $options->warningThreshold);
        self::assertSame(15, $options->errorThreshold);
        self::assertTrue($options->countInterfaces);
        self::assertTrue($options->countTraits);
        self::assertTrue($options->countEnums);
        self::assertTrue($options->isEnabled());
    }

    public function testCustomValues(): void
    {
        $options = new NamespaceSizeOptions(
            enabled: false,
            warningThreshold: 20,
            errorThreshold: 30,
            countInterfaces: false,
            countTraits: false,
            countEnums: false,
        );

        self::assertFalse($options->enabled);
        self::assertSame(20, $options->warningThreshold);
        self::assertSame(30, $options->errorThreshold);
        self::assertFalse($options->countInterfaces);
        self::assertFalse($options->countTraits);
        self::assertFalse($options->countEnums);
        self::assertFalse($options->isEnabled());
    }

    public function testFromArrayWithDefaults(): void
    {
        $options = NamespaceSizeOptions::fromArray([]);

        self::assertTrue($options->enabled);
        self::assertSame(10, $options->warningThreshold);
        self::assertSame(15, $options->errorThreshold);
        self::assertTrue($options->countInterfaces);
        self::assertTrue($options->countTraits);
        self::assertTrue($options->countEnums);
    }

    public function testFromArrayWithCustomValues(): void
    {
        $options = NamespaceSizeOptions::fromArray([
            'enabled' => false,
            'warningThreshold' => 25,
            'errorThreshold' => 50,
            'countInterfaces' => false,
            'countTraits' => false,
            'countEnums' => false,
        ]);

        self::assertFalse($options->enabled);
        self::assertSame(25, $options->warningThreshold);
        self::assertSame(50, $options->errorThreshold);
        self::assertFalse($options->countInterfaces);
        self::assertFalse($options->countTraits);
        self::assertFalse($options->countEnums);
    }

    public function testFromArrayHandlesStringValues(): void
    {
        $options = NamespaceSizeOptions::fromArray([
            'enabled' => '1',
            'warningThreshold' => '20',
            'errorThreshold' => '30',
            'countInterfaces' => '0',
            'countTraits' => '',
            'countEnums' => 'true',
        ]);

        self::assertTrue($options->enabled);
        self::assertSame(20, $options->warningThreshold);
        self::assertSame(30, $options->errorThreshold);
        self::assertFalse($options->countInterfaces);
        self::assertFalse($options->countTraits);
        self::assertTrue($options->countEnums);
    }

    #[DataProvider('severityProvider')]
    public function testGetSeverity(int $value, ?Severity $expected): void
    {
        $options = new NamespaceSizeOptions(
            warningThreshold: 10,
            errorThreshold: 15,
        );

        self::assertSame($expected, $options->getSeverity($value));
    }

    /**
     * @return array<string, array{int, ?Severity}>
     */
    public static function severityProvider(): array
    {
        return [
            'below warning' => [5, null],
            'at warning boundary' => [10, Severity::Warning],
            'between warning and error' => [12, Severity::Warning],
            'at error boundary' => [15, Severity::Error],
            'above error' => [20, Severity::Error],
        ];
    }

    public function testGetSeverityWithCustomThresholds(): void
    {
        $options = new NamespaceSizeOptions(
            warningThreshold: 5,
            errorThreshold: 10,
        );

        self::assertNull($options->getSeverity(4));
        self::assertSame(Severity::Warning, $options->getSeverity(5));
        self::assertSame(Severity::Warning, $options->getSeverity(9));
        self::assertSame(Severity::Error, $options->getSeverity(10));
    }
}
