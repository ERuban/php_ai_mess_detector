<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Baseline;

use AiMessDetector\Baseline\BaselineGenerator;
use AiMessDetector\Baseline\ViolationHasher;
use AiMessDetector\Core\Violation\Location;
use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Core\Violation\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaselineGenerator::class)]
final class BaselineGeneratorTest extends TestCase
{
    private BaselineGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new BaselineGenerator(new ViolationHasher());
    }

    public function testGeneratesBaselineFromViolations(): void
    {
        $violations = [
            new Violation(
                location: new Location('src/Foo.php', 45),
                symbolPath: SymbolPath::forMethod('App', 'Foo', 'bar'),
                ruleName: 'complexity',
                message: 'Complexity 15 exceeds 10',
                severity: Severity::Warning,
            ),
        ];

        $baseline = $this->generator->generate($violations);

        self::assertSame(1, $baseline->version);
        self::assertCount(1, $baseline->entries);
        self::assertArrayHasKey('src/Foo.php', $baseline->entries);
        self::assertCount(1, $baseline->entries['src/Foo.php']);
    }

    public function testGroupsViolationsByFile(): void
    {
        $violations = [
            new Violation(
                location: new Location('src/Foo.php', 45),
                symbolPath: SymbolPath::forMethod('App', 'Foo', 'bar'),
                ruleName: 'complexity',
                message: 'Test message',
                severity: Severity::Warning,
            ),
            new Violation(
                location: new Location('src/Foo.php', 10),
                symbolPath: SymbolPath::forClass('App', 'Foo'),
                ruleName: 'size',
                message: 'Test message',
                severity: Severity::Warning,
            ),
            new Violation(
                location: new Location('src/Bar.php', 20),
                symbolPath: SymbolPath::forMethod('App', 'Bar', 'baz'),
                ruleName: 'coupling',
                message: 'Test message',
                severity: Severity::Error,
            ),
        ];

        $baseline = $this->generator->generate($violations);

        self::assertCount(2, $baseline->entries);
        self::assertCount(2, $baseline->entries['src/Foo.php']);
        self::assertCount(1, $baseline->entries['src/Bar.php']);
    }

    public function testSortsEntriesByLine(): void
    {
        $violations = [
            new Violation(
                location: new Location('src/Foo.php', 50),
                symbolPath: SymbolPath::forMethod('App', 'Foo', 'third'),
                ruleName: 'complexity',
                message: 'Test message',
                severity: Severity::Warning,
            ),
            new Violation(
                location: new Location('src/Foo.php', 10),
                symbolPath: SymbolPath::forMethod('App', 'Foo', 'first'),
                ruleName: 'complexity',
                message: 'Test message',
                severity: Severity::Warning,
            ),
            new Violation(
                location: new Location('src/Foo.php', 30),
                symbolPath: SymbolPath::forMethod('App', 'Foo', 'second'),
                ruleName: 'complexity',
                message: 'Test message',
                severity: Severity::Warning,
            ),
        ];

        $baseline = $this->generator->generate($violations);

        $entries = $baseline->entries['src/Foo.php'];
        self::assertSame(10, $entries[0]->line);
        self::assertSame(30, $entries[1]->line);
        self::assertSame(50, $entries[2]->line);
    }

    public function testGeneratesEmptyBaselineForNoViolations(): void
    {
        $baseline = $this->generator->generate([]);

        self::assertSame(0, $baseline->count());
        self::assertEmpty($baseline->entries);
    }

    public function testHandlesViolationsWithoutLineNumber(): void
    {
        $violations = [
            new Violation(
                location: new Location('src/Foo.php'),
                symbolPath: SymbolPath::forNamespace('App'),
                ruleName: 'namespace-size',
                message: 'Test message',
                severity: Severity::Warning,
            ),
        ];

        $baseline = $this->generator->generate($violations);

        $entry = $baseline->entries['src/Foo.php'][0];
        self::assertSame(1, $entry->line, 'Should default to line 1 when no line number');
    }
}
