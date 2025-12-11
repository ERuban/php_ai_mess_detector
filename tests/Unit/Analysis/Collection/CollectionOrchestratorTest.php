<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Collection;

use AiMessDetector\Analysis\Collection\CollectionOrchestrator;
use AiMessDetector\Analysis\Collection\FileProcessingResult;
use AiMessDetector\Analysis\Collection\FileProcessorInterface;
use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Analysis\Collection\Strategy\ExecutionStrategyInterface;
use AiMessDetector\Analysis\Collection\Strategy\StrategySelectorInterface;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Progress\ProgressReporter;
use AiMessDetector\Core\Violation\SymbolPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SplFileInfo;

#[CoversClass(CollectionOrchestrator::class)]
final class CollectionOrchestratorTest extends TestCase
{
    private FileProcessorInterface&MockObject $fileProcessor;
    private ExecutionStrategyInterface&MockObject $strategy;
    private StrategySelectorInterface&MockObject $strategySelector;
    private ProgressReporter&MockObject $progress;
    private LoggerInterface&MockObject $logger;
    private CompositeCollector $compositeCollector;

    protected function setUp(): void
    {
        $this->fileProcessor = $this->createMock(FileProcessorInterface::class);
        $this->strategy = $this->createMock(ExecutionStrategyInterface::class);
        $this->strategySelector = $this->createMock(StrategySelectorInterface::class);
        $this->strategySelector->method('select')->willReturn($this->strategy);
        $this->progress = $this->createMock(ProgressReporter::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->compositeCollector = new CompositeCollector([]);
    }

    #[Test]
    public function itHandlesEmptyFileList(): void
    {
        $orchestrator = $this->createOrchestrator();
        $repository = new InMemoryMetricRepository();

        $result = $orchestrator->collect([], $repository);

        self::assertSame(0, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);
    }

    #[Test]
    public function itCollectsMetricsFromFiles(): void
    {
        $files = [
            new SplFileInfo('/tmp/file1.php'),
            new SplFileInfo('/tmp/file2.php'),
        ];

        $processingResults = [
            FileProcessingResult::success(
                filePath: '/tmp/file1.php',
                fileBag: MetricBag::fromArray(['loc' => 50]),
            ),
            FileProcessingResult::success(
                filePath: '/tmp/file2.php',
                fileBag: MetricBag::fromArray(['loc' => 100]),
            ),
        ];

        $this->strategy->method('execute')->willReturn($processingResults);
        $this->progress->expects(self::once())->method('start')->with(2);
        $this->progress->expects(self::exactly(2))->method('advance');
        $this->progress->expects(self::once())->method('finish');

        $orchestrator = $this->createOrchestrator();
        $repository = new InMemoryMetricRepository();

        $result = $orchestrator->collect($files, $repository);

        self::assertSame(2, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);

        // Check that file metrics were registered
        $fileSymbol1 = SymbolPath::forFile('/tmp/file1.php');
        $fileSymbol2 = SymbolPath::forFile('/tmp/file2.php');

        self::assertTrue($repository->has($fileSymbol1));
        self::assertTrue($repository->has($fileSymbol2));
        self::assertSame(50, $repository->get($fileSymbol1)->get('loc'));
        self::assertSame(100, $repository->get($fileSymbol2)->get('loc'));
    }

    #[Test]
    public function itHandlesProcessingFailures(): void
    {
        $files = [
            new SplFileInfo('/tmp/valid.php'),
            new SplFileInfo('/tmp/invalid.php'),
        ];

        $processingResults = [
            FileProcessingResult::success(
                filePath: '/tmp/valid.php',
                fileBag: MetricBag::fromArray(['loc' => 50]),
            ),
            FileProcessingResult::failure(
                filePath: '/tmp/invalid.php',
                error: 'Syntax error',
            ),
        ];

        $this->strategy->method('execute')->willReturn($processingResults);
        $this->logger->expects(self::once())->method('warning');

        $orchestrator = $this->createOrchestrator();
        $repository = new InMemoryMetricRepository();

        $result = $orchestrator->collect($files, $repository);

        self::assertSame(1, $result->filesAnalyzed);
        self::assertSame(1, $result->filesSkipped);
    }

    #[Test]
    public function itRegistersMethodMetrics(): void
    {
        $files = [new SplFileInfo('/tmp/test.php')];
        $symbolPath = SymbolPath::forMethod('App', 'Service', 'calculate');
        $methodBag = MetricBag::fromArray(['ccn' => 5]);

        $processingResults = [
            FileProcessingResult::success(
                filePath: '/tmp/test.php',
                fileBag: new MetricBag(),
                methodMetrics: [
                    'App::Service::calculate' => [
                        'symbolPath' => $symbolPath,
                        'metrics' => $methodBag,
                        'line' => 15,
                    ],
                ],
            ),
        ];

        $this->strategy->method('execute')->willReturn($processingResults);

        $orchestrator = $this->createOrchestrator();
        $repository = new InMemoryMetricRepository();

        $orchestrator->collect($files, $repository);

        self::assertTrue($repository->has($symbolPath));
        self::assertSame(5, $repository->get($symbolPath)->get('ccn'));
    }

    #[Test]
    public function itRegistersClassMetrics(): void
    {
        $files = [new SplFileInfo('/tmp/test.php')];
        $symbolPath = SymbolPath::forClass('App', 'Service');
        $classBag = MetricBag::fromArray(['wmc' => 25]);

        $processingResults = [
            FileProcessingResult::success(
                filePath: '/tmp/test.php',
                fileBag: new MetricBag(),
                classMetrics: [
                    'App::Service' => [
                        'symbolPath' => $symbolPath,
                        'metrics' => $classBag,
                        'line' => 5,
                    ],
                ],
            ),
        ];

        $this->strategy->method('execute')->willReturn($processingResults);

        $orchestrator = $this->createOrchestrator();
        $repository = new InMemoryMetricRepository();

        $orchestrator->collect($files, $repository);

        self::assertTrue($repository->has($symbolPath));
        self::assertSame(25, $repository->get($symbolPath)->get('wmc'));
    }

    #[Test]
    public function itCollectsDependenciesInSeparatePhase(): void
    {
        $file = new SplFileInfo('/tmp/test.php');
        $files = [$file];
        $dependencyCollector = $this->createMock(DependencyCollectorInterface::class);

        // Phase 1: Metrics collection is always parallelizable
        $this->strategy->expects(self::once())
            ->method('execute')
            ->with(
                $files,
                self::anything(),
                true, // canParallelize is always true now (two-phase approach)
            )
            ->willReturn([
                FileProcessingResult::success('/tmp/test.php', new MetricBag()),
            ]);

        // Phase 2: Dependencies collected separately (via collectDependencies)
        $this->fileProcessor->expects(self::once())
            ->method('collectDependencies')
            ->with($file, $dependencyCollector);

        $orchestrator = $this->createOrchestrator();
        $repository = new InMemoryMetricRepository();

        $orchestrator->collect($files, $repository, $dependencyCollector);
    }

    #[Test]
    public function itSkipsDependencyPhaseWhenNoCollector(): void
    {
        $files = [new SplFileInfo('/tmp/test.php')];

        $this->strategy->expects(self::once())
            ->method('execute')
            ->with(
                $files,
                self::anything(),
                true, // canParallelize should be true
            )
            ->willReturn([
                FileProcessingResult::success('/tmp/test.php', new MetricBag()),
            ]);

        // No collectDependencies call when no dependency collector
        $this->fileProcessor->expects(self::never())
            ->method('collectDependencies');

        $orchestrator = $this->createOrchestrator();
        $repository = new InMemoryMetricRepository();

        $orchestrator->collect($files, $repository);
    }

    private function createOrchestrator(): CollectionOrchestrator
    {
        return new CollectionOrchestrator(
            fileProcessor: $this->fileProcessor,
            strategySelector: $this->strategySelector,
            compositeCollector: $this->compositeCollector,
            progress: $this->progress,
            logger: $this->logger,
        );
    }
}
