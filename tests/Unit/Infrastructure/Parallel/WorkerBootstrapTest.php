<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Infrastructure\Parallel;

use AiMessDetector\Analysis\Collection\FileProcessorInterface;
use AiMessDetector\Infrastructure\Ast\CachedFileParser;
use AiMessDetector\Infrastructure\Ast\PhpFileParser;
use AiMessDetector\Infrastructure\Parallel\WorkerBootstrap;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Maintainability\MaintainabilityIndexCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(WorkerBootstrap::class)]
final class WorkerBootstrapTest extends TestCase
{
    private string $tempCacheDir;

    protected function setUp(): void
    {
        WorkerBootstrap::reset();

        // Создаём временную директорию для кеша
        $this->tempCacheDir = sys_get_temp_dir() . '/aimd-test-cache-' . uniqid();
        @mkdir($this->tempCacheDir, 0755, true);
    }

    protected function tearDown(): void
    {
        WorkerBootstrap::reset();

        // Удаляем временную директорию
        if (is_dir($this->tempCacheDir)) {
            $this->removeDirectory($this->tempCacheDir);
        }
    }

    #[Test]
    public function itCreatesFileProcessorOnFirstCall(): void
    {
        $processor = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        self::assertInstanceOf(FileProcessorInterface::class, $processor);
    }

    #[Test]
    public function itCachesProcessorForRepeatedCallsWithSameParameters(): void
    {
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class, LocCollector::class],
            derivedCollectorClasses: [],
            cacheDir: $this->tempCacheDir,
        );

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class, LocCollector::class],
            derivedCollectorClasses: [],
            cacheDir: $this->tempCacheDir,
        );

        self::assertSame($processor1, $processor2, 'Expected same processor instance for identical parameters');
    }

    #[Test]
    public function itCreatesNewProcessorWhenProjectRootChanges(): void
    {
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project-1',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project-2',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        self::assertNotSame($processor1, $processor2, 'Expected different processor instances for different project roots');
    }

    #[Test]
    public function itCreatesNewProcessorWhenCollectorClassesChange(): void
    {
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class, LocCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        self::assertNotSame($processor1, $processor2, 'Expected different processor instances for different collectors');
    }

    #[Test]
    public function itCreatesNewProcessorWhenDerivedCollectorClassesChange(): void
    {
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [MaintainabilityIndexCollector::class],
            cacheDir: null,
        );

        self::assertNotSame($processor1, $processor2, 'Expected different processor instances for different derived collectors');
    }

    #[Test]
    public function itCreatesNewProcessorWhenCacheDirChanges(): void
    {
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: $this->tempCacheDir,
        );

        self::assertNotSame($processor1, $processor2, 'Expected different processor instances for different cache directories');
    }

    #[Test]
    public function itCreatesCachedFileParserWhenCacheDirProvided(): void
    {
        $processor = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: $this->tempCacheDir,
        );

        $parser = $this->getParserFromProcessor($processor);

        self::assertInstanceOf(CachedFileParser::class, $parser, 'Expected CachedFileParser when cacheDir is provided');
    }

    #[Test]
    public function itCreatesPlainFileParserWhenCacheDirIsNull(): void
    {
        $processor = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        $parser = $this->getParserFromProcessor($processor);

        self::assertInstanceOf(PhpFileParser::class, $parser, 'Expected PhpFileParser when cacheDir is null');
    }

    #[Test]
    public function itResetsStaticState(): void
    {
        // Создаём processor и кешируем его
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        // Проверяем, что статический кеш заполнен
        self::assertNotNull($this->getStaticProcessor());
        self::assertNotNull($this->getStaticCacheKey());

        // Сбрасываем
        WorkerBootstrap::reset();

        // Проверяем, что статический кеш очищен
        self::assertNull($this->getStaticProcessor());
        self::assertNull($this->getStaticCacheKey());
    }

    #[Test]
    public function itCreatesNewProcessorAfterReset(): void
    {
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        WorkerBootstrap::reset();

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        self::assertNotSame($processor1, $processor2, 'Expected different processor instances after reset()');
    }

    #[Test]
    public function itHandlesEmptyCollectorLists(): void
    {
        $processor = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        self::assertInstanceOf(FileProcessorInterface::class, $processor);
    }

    #[Test]
    public function itHandlesMultipleCollectors(): void
    {
        $processor = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [
                CyclomaticComplexityCollector::class,
                LocCollector::class,
            ],
            derivedCollectorClasses: [
                MaintainabilityIndexCollector::class,
            ],
            cacheDir: null,
        );

        self::assertInstanceOf(FileProcessorInterface::class, $processor);
    }

    #[Test]
    public function itCachesProcessorEvenWithComplexConfiguration(): void
    {
        $collectorClasses = [
            CyclomaticComplexityCollector::class,
            LocCollector::class,
        ];
        $derivedCollectorClasses = [
            MaintainabilityIndexCollector::class,
        ];

        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: $collectorClasses,
            derivedCollectorClasses: $derivedCollectorClasses,
            cacheDir: $this->tempCacheDir,
        );

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: $collectorClasses,
            derivedCollectorClasses: $derivedCollectorClasses,
            cacheDir: $this->tempCacheDir,
        );

        self::assertSame($processor1, $processor2, 'Expected same processor instance for complex configuration');
    }

    #[Test]
    public function itDetectsCollectorOrderChange(): void
    {
        // Порядок коллекторов НЕ должен влиять на кеш, так как используется md5(implode('|', ...))
        // Но для уверенности проверим, что разный порядок создаёт другой кеш ключ
        $processor1 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [CyclomaticComplexityCollector::class, LocCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        $cacheKey1 = $this->getStaticCacheKey();

        WorkerBootstrap::reset();

        $processor2 = WorkerBootstrap::getFileProcessor(
            projectRoot: '/tmp/test-project',
            collectorClasses: [LocCollector::class, CyclomaticComplexityCollector::class],
            derivedCollectorClasses: [],
            cacheDir: null,
        );

        $cacheKey2 = $this->getStaticCacheKey();

        self::assertNotSame($processor1, $processor2, 'Expected different processor instances for different collector order');
        self::assertNotSame($cacheKey1, $cacheKey2, 'Expected different cache keys for different collector order');
    }

    /**
     * Извлекает parser из FileProcessor через рефлексию.
     */
    private function getParserFromProcessor(FileProcessorInterface $processor): object
    {
        $reflection = new ReflectionClass($processor);
        $property = $reflection->getProperty('parser');

        return $property->getValue($processor);
    }

    /**
     * Получает значение статического свойства $processor через рефлексию.
     */
    private function getStaticProcessor(): ?FileProcessorInterface
    {
        return $this->getStaticProperty('processor');
    }

    /**
     * Получает значение статического свойства $cacheKey через рефлексию.
     */
    private function getStaticCacheKey(): ?string
    {
        return $this->getStaticProperty('cacheKey');
    }

    /**
     * Получает значение статического свойства через рефлексию.
     */
    private function getStaticProperty(string $propertyName): mixed
    {
        $reflection = new ReflectionClass(WorkerBootstrap::class);
        $property = $reflection->getProperty($propertyName);

        return $property->getValue();
    }

    /**
     * Рекурсивно удаляет директорию.
     */
    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir) ?: [], ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . '/' . $file;

            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
