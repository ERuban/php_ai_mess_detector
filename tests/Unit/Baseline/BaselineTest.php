<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Baseline;

use AiMessDetector\Baseline\Baseline;
use AiMessDetector\Baseline\BaselineEntry;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Baseline::class)]
final class BaselineTest extends TestCase
{
    public function testContainsReturnsTrueForExistingViolation(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [
                    new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar'),
                ],
            ],
        );

        self::assertTrue($baseline->contains('src/Foo.php', 'a1b2c3d4'));
    }

    public function testContainsReturnsFalseForNonExistingViolation(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [
                    new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar'),
                ],
            ],
        );

        self::assertFalse($baseline->contains('src/Foo.php', 'different'));
    }

    public function testContainsReturnsFalseForNonExistingFile(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [
                    new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar'),
                ],
            ],
        );

        self::assertFalse($baseline->contains('src/Bar.php', 'a1b2c3d4'));
    }

    public function testCountReturnsCorrectTotal(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [
                    new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar'),
                    new BaselineEntry('size', 'e5f6g7h8', 10, 'App\Foo'),
                ],
                'src/Bar.php' => [
                    new BaselineEntry('coupling', 'i9j0k1l2', 20, 'App\Bar'),
                ],
            ],
        );

        self::assertSame(3, $baseline->count());
    }

    public function testCountReturnsZeroForEmptyBaseline(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [],
        );

        self::assertSame(0, $baseline->count());
    }

    public function testDiffReturnsResolvedViolations(): void
    {
        $entry1 = new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar');
        $entry2 = new BaselineEntry('size', 'e5f6g7h8', 10, 'App\Foo');
        $entry3 = new BaselineEntry('coupling', 'i9j0k1l2', 20, 'App\Bar');

        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [$entry1, $entry2],
                'src/Bar.php' => [$entry3],
            ],
        );

        // Current run has only entry1 and entry3 (entry2 was fixed)
        $currentHashes = [
            'src/Foo.php' => ['a1b2c3d4'],
            'src/Bar.php' => ['i9j0k1l2'],
        ];

        $resolved = $baseline->diff($currentHashes);

        self::assertArrayHasKey('src/Foo.php', $resolved);
        self::assertCount(1, $resolved['src/Foo.php']);
        self::assertSame($entry2, $resolved['src/Foo.php'][0]);
    }

    public function testDiffReturnsEmptyWhenNothingResolved(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [
                    new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar'),
                ],
            ],
        );

        $currentHashes = [
            'src/Foo.php' => ['a1b2c3d4'],
        ];

        $resolved = $baseline->diff($currentHashes);

        self::assertEmpty($resolved);
    }

    public function testGetStaleFilesReturnsNonExistentFiles(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [
                    new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar'),
                ],
                'src/Bar.php' => [
                    new BaselineEntry('size', 'e5f6g7h8', 10, 'App\Bar'),
                ],
                'src/Deleted.php' => [
                    new BaselineEntry('coupling', 'i9j0k1l2', 20, 'App\Deleted'),
                ],
            ],
        );

        $existingFiles = ['src/Foo.php', 'src/Bar.php'];

        $staleFiles = $baseline->getStaleFiles($existingFiles);

        self::assertSame(['src/Deleted.php'], $staleFiles);
    }

    public function testGetStaleFilesReturnsEmptyWhenAllFilesExist(): void
    {
        $baseline = new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: [
                'src/Foo.php' => [
                    new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\Foo::bar'),
                ],
            ],
        );

        $existingFiles = ['src/Foo.php'];

        $staleFiles = $baseline->getStaleFiles($existingFiles);

        self::assertEmpty($staleFiles);
    }
}
