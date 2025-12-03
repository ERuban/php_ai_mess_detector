<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Rules\Complexity;

use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CyclomaticComplexityOptions::class)]
final class CyclomaticComplexityOptionsTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $options = new CyclomaticComplexityOptions();

        self::assertTrue($options->enabled);
        self::assertSame(10, $options->warningThreshold);
        self::assertSame(20, $options->errorThreshold);
        self::assertTrue($options->isEnabled());
    }

    public function testCustomValues(): void
    {
        $options = new CyclomaticComplexityOptions(
            enabled: false,
            warningThreshold: 15,
            errorThreshold: 30,
        );

        self::assertFalse($options->enabled);
        self::assertSame(15, $options->warningThreshold);
        self::assertSame(30, $options->errorThreshold);
        self::assertFalse($options->isEnabled());
    }

    public function testFromArrayWithDefaults(): void
    {
        $options = CyclomaticComplexityOptions::fromArray([]);

        self::assertTrue($options->enabled);
        self::assertSame(10, $options->warningThreshold);
        self::assertSame(20, $options->errorThreshold);
    }

    public function testFromArrayWithCustomValues(): void
    {
        $options = CyclomaticComplexityOptions::fromArray([
            'enabled' => false,
            'warningThreshold' => 25,
            'errorThreshold' => 50,
        ]);

        self::assertFalse($options->enabled);
        self::assertSame(25, $options->warningThreshold);
        self::assertSame(50, $options->errorThreshold);
    }

    public function testFromArrayHandlesStringValues(): void
    {
        $options = CyclomaticComplexityOptions::fromArray([
            'enabled' => '1',
            'warningThreshold' => '15',
            'errorThreshold' => '30',
        ]);

        self::assertTrue($options->enabled);
        self::assertSame(15, $options->warningThreshold);
        self::assertSame(30, $options->errorThreshold);
    }

    #[DataProvider('severityProvider')]
    public function testGetSeverity(int $value, ?Severity $expected): void
    {
        $options = new CyclomaticComplexityOptions(
            warningThreshold: 10,
            errorThreshold: 20,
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
            'between warning and error' => [15, Severity::Warning],
            'at error boundary' => [20, Severity::Error],
            'above error' => [30, Severity::Error],
        ];
    }

    public function testGetSeverityWithCustomThresholds(): void
    {
        $options = new CyclomaticComplexityOptions(
            warningThreshold: 5,
            errorThreshold: 15,
        );

        self::assertNull($options->getSeverity(4));
        self::assertSame(Severity::Warning, $options->getSeverity(5));
        self::assertSame(Severity::Warning, $options->getSeverity(14));
        self::assertSame(Severity::Error, $options->getSeverity(15));
    }

    public function testGetSeverityWithFloatValue(): void
    {
        $options = new CyclomaticComplexityOptions(
            warningThreshold: 10,
            errorThreshold: 20,
        );

        self::assertNull($options->getSeverity(9.9));
        self::assertSame(Severity::Warning, $options->getSeverity(10.0));
        self::assertSame(Severity::Error, $options->getSeverity(20.5));
    }
}
