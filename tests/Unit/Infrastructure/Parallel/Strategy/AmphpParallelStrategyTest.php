<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Infrastructure\Parallel\Strategy;

use AiMessDetector\Infrastructure\Parallel\Strategy\AmphpParallelStrategy;
use PHPUnit\Framework\TestCase;
use SplFileInfo;

final class AmphpParallelStrategyTest extends TestCase
{
    private AmphpParallelStrategy $strategy;

    protected function setUp(): void
    {
        $this->strategy = new AmphpParallelStrategy();
    }

    public function testIsAvailable(): void
    {
        // amphp/parallel is installed in dev environment
        // It should be available if ext-parallel or pcntl_fork exists
        $isAvailable = $this->strategy->isAvailable();

        // At least on Unix systems with PCNTL it should be available
        if (\function_exists('pcntl_fork') || \extension_loaded('parallel')) {
            self::assertTrue($isAvailable, 'AmphpParallelStrategy should be available when amphp/parallel is installed and pcntl/parallel available');
        } else {
            self::assertFalse($isAvailable, 'AmphpParallelStrategy should not be available without pcntl or parallel extension');
        }
    }

    public function testIsParallelAvailable(): void
    {
        // isParallelAvailable should return same as isAvailable
        self::assertSame($this->strategy->isAvailable(), $this->strategy->isParallelAvailable());
    }

    public function testSetGetWorkerCount(): void
    {
        $this->strategy->setWorkerCount(8);
        self::assertSame(8, $this->strategy->getWorkerCount());
    }

    public function testSetWorkerCountMinimumIsOne(): void
    {
        $this->strategy->setWorkerCount(0);
        self::assertSame(1, $this->strategy->getWorkerCount());

        $this->strategy->setWorkerCount(-5);
        self::assertSame(1, $this->strategy->getWorkerCount());
    }

    public function testExecuteSequentialWhenCannotParallelize(): void
    {
        $file1 = new SplFileInfo(__FILE__);
        $file2 = new SplFileInfo(__DIR__);

        $callCount = 0;
        $processor = function (SplFileInfo $file) use (&$callCount): string {
            $callCount++;
            return $file->getPathname();
        };

        $results = $this->strategy->execute([$file1, $file2], $processor, canParallelize: false);

        self::assertSame(2, $callCount);
        self::assertSame([$file1->getPathname(), $file2->getPathname()], $results);
    }

    public function testExecuteSequentialWhenEmptyFiles(): void
    {
        $callCount = 0;
        $processor = function (SplFileInfo $file) use (&$callCount): string {
            $callCount++;
            return $file->getPathname();
        };

        $results = $this->strategy->execute([], $processor, canParallelize: true);

        self::assertSame(0, $callCount);
        self::assertSame([], $results);
    }

    public function testExecuteFallbackToSequentialForNow(): void
    {
        // Current MVP implementation falls back to sequential even when parallelization is allowed
        // This test verifies that the fallback works correctly
        $file1 = new SplFileInfo(__FILE__);
        $file2 = new SplFileInfo(__DIR__);

        $callCount = 0;
        $processor = function (SplFileInfo $file) use (&$callCount): string {
            $callCount++;
            return $file->getPathname();
        };

        $results = $this->strategy->execute([$file1, $file2], $processor, canParallelize: true);

        self::assertSame(2, $callCount);
        self::assertSame([$file1->getPathname(), $file2->getPathname()], $results);
    }
}
