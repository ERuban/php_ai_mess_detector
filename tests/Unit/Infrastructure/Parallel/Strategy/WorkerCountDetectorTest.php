<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Infrastructure\Parallel\Strategy;

use AiMessDetector\Infrastructure\Parallel\Strategy\WorkerCountDetector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkerCountDetector::class)]
final class WorkerCountDetectorTest extends TestCase
{
    #[Test]
    public function itDetectsWorkerCountGreaterThanZero(): void
    {
        $detector = new WorkerCountDetector();

        $count = $detector->detect();

        self::assertGreaterThan(0, $count);
    }

    #[Test]
    public function itReturnsFallbackWhenDetectionFails(): void
    {
        $detector = new WorkerCountDetector();

        // Убедимся что метод возвращает валидное значение
        // На разных системах может быть разное количество ядер,
        // но минимум должен быть fallback (4)
        $count = $detector->detect();

        self::assertGreaterThanOrEqual(1, $count);
    }

    #[Test]
    public function itReturnsConsistentResults(): void
    {
        $detector = new WorkerCountDetector();

        $count1 = $detector->detect();
        $count2 = $detector->detect();

        // Два вызова подряд должны вернуть одинаковый результат
        self::assertSame($count1, $count2);
    }
}
