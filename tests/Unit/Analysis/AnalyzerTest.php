<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Analysis\Discovery\FileDiscoveryInterface;
use AiMessDetector\Analysis\RuleExecution\RuleExecutorInterface;
use AiMessDetector\Configuration\ConfigurationProviderInterface;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use AiMessDetector\Core\Exception\ParseException;
use AiMessDetector\Core\Metric\GlobalContextCollectorInterface;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricCollectorInterface;
use AiMessDetector\Core\Progress\ProgressReporter;
use ArrayIterator;
use PhpParser\NodeVisitorAbstract;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SplFileInfo;

/**
 * Unit tests for Analyzer class.
 *
 * These tests focus on testing Analyzer's orchestration logic with mocked dependencies.
 * Integration tests (tests/Integration/Analysis/AnalyzerTest.php) test the full pipeline.
 */
#[CoversClass(Analyzer::class)]
final class AnalyzerTest extends TestCase
{
    private FileDiscoveryInterface&MockObject $fileDiscovery;
    private FileParserInterface&MockObject $fileParser;
    private RuleExecutorInterface&MockObject $ruleExecutor;
    private ConfigurationProviderInterface&MockObject $configurationProvider;
    private LoggerInterface&MockObject $logger;
    private ProgressReporter&MockObject $progress;

    protected function setUp(): void
    {
        $this->fileDiscovery = $this->createMock(FileDiscoveryInterface::class);
        $this->fileParser = $this->createMock(FileParserInterface::class);
        $this->ruleExecutor = $this->createMock(RuleExecutorInterface::class);
        $this->configurationProvider = $this->createMock(ConfigurationProviderInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->progress = $this->createMock(ProgressReporter::class);

        $this->configurationProvider->method('getRuleOptions')->willReturn([]);
        $this->ruleExecutor->method('execute')->willReturn([]);
    }

    #[Test]
    public function itHandlesEmptyFileList(): void
    {
        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator([]));

        $this->progress->expects(self::once())->method('start')->with(0);
        $this->progress->expects(self::once())->method('finish');

        $analyzer = $this->createAnalyzer();

        $result = $analyzer->analyze('/path/to/src');

        self::assertSame(0, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);
        self::assertSame([], $result->violations);
    }

    #[Test]
    public function itHandlesSingleFileSuccessfully(): void
    {
        $file = new SplFileInfo('/tmp/test.php');

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator([$file]));
        $this->fileParser->method('parse')->willReturn([]);

        $this->progress->expects(self::once())->method('start')->with(1);
        $this->progress->expects(self::once())->method('advance');
        $this->progress->expects(self::once())->method('finish');

        $analyzer = $this->createAnalyzer();

        $result = $analyzer->analyze('/path/to/src');

        self::assertSame(1, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);
    }

    #[Test]
    public function itSkipsFileWithParseException(): void
    {
        $file = new SplFileInfo('/tmp/invalid.php');

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator([$file]));
        $this->fileParser->method('parse')->willThrowException(
            new ParseException('/tmp/invalid.php', 'Syntax error'),
        );

        $this->logger->expects(self::once())->method('warning');

        $analyzer = $this->createAnalyzer();

        $result = $analyzer->analyze('/path/to/src');

        self::assertSame(0, $result->filesAnalyzed);
        self::assertSame(1, $result->filesSkipped);
    }

    #[Test]
    public function itUsesCustomFileDiscovery(): void
    {
        $customDiscovery = $this->createMock(FileDiscoveryInterface::class);
        $customDiscovery->method('discover')->willReturn(new ArrayIterator([]));

        $this->fileDiscovery->expects(self::never())->method('discover');

        $analyzer = $this->createAnalyzer();

        $analyzer->analyze('/path/to/src', $customDiscovery);
    }

    #[Test]
    public function itResetsDependencyCollectorBeforeAnalysis(): void
    {
        $file = new SplFileInfo('/tmp/test.php');

        $dependencyCollector = $this->createMock(DependencyCollectorInterface::class);
        $dependencyCollector->expects(self::once())->method('reset');
        $dependencyCollector->method('getAllDependencies')->willReturn([]);

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator([$file]));
        $this->fileParser->method('parse')->willReturn([]);

        $analyzer = $this->createAnalyzer($dependencyCollector);

        $analyzer->analyze('/path/to/src');
    }

    #[Test]
    public function itCollectsDependenciesWhenCollectorProvided(): void
    {
        $file = new SplFileInfo('/tmp/test.php');
        $ast = [];

        $dependencyCollector = $this->createMock(DependencyCollectorInterface::class);
        $dependencyCollector->method('reset');
        $dependencyCollector->expects(self::once())->method('collectFromFile')->with($file, $ast);
        $dependencyCollector->method('getAllDependencies')->willReturn([]);

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator([$file]));
        $this->fileParser->method('parse')->willReturn($ast);

        $analyzer = $this->createAnalyzer($dependencyCollector);

        $analyzer->analyze('/path/to/src');
    }

    #[Test]
    public function itResetsCompositeCollectorForEachFile(): void
    {
        $files = [
            new SplFileInfo('/tmp/file1.php'),
            new SplFileInfo('/tmp/file2.php'),
        ];

        $collector = $this->createMock(MetricCollectorInterface::class);
        $collector->method('provides')->willReturn(['ccn']);
        $collector->method('getVisitor')->willReturn(new class extends NodeVisitorAbstract {});
        $collector->method('collect')->willReturn(new MetricBag());
        $collector->expects(self::exactly(2))->method('reset'); // Once per file

        $compositeCollector = new CompositeCollector([$collector]);

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator($files));
        $this->fileParser->method('parse')->willReturn([]);

        $analyzer = new Analyzer(
            fileDiscovery: $this->fileDiscovery,
            fileParser: $this->fileParser,
            compositeCollector: $compositeCollector,
            ruleExecutor: $this->ruleExecutor,
            configurationProvider: $this->configurationProvider,
            logger: $this->logger,
            progress: $this->progress,
        );

        $analyzer->analyze('/path/to/src');
    }

    #[Test]
    public function itRunsGlobalCollectorsAfterCollection(): void
    {
        $file = new SplFileInfo('/tmp/test.php');

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator([$file]));
        $this->fileParser->method('parse')->willReturn([]);

        $globalCollector = $this->createMock(GlobalContextCollectorInterface::class);
        $globalCollector->method('getName')->willReturn('test-collector');
        $globalCollector->method('requires')->willReturn([]);
        $globalCollector->method('provides')->willReturn(['test-metric']);
        $globalCollector->method('getMetricDefinitions')->willReturn([]);
        $globalCollector->expects(self::once())->method('calculate');

        $analyzer = $this->createAnalyzer(globalCollectors: [$globalCollector]);

        $analyzer->analyze('/path/to/src');
    }

    #[Test]
    public function itLogsAnalysisPhases(): void
    {
        $file = new SplFileInfo('/tmp/test.php');

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator([$file]));
        $this->fileParser->method('parse')->willReturn([]);

        // Expect multiple log calls for different phases
        $this->logger->expects(self::atLeast(3))->method('info');
        $this->logger->expects(self::atLeast(2))->method('debug');

        $analyzer = $this->createAnalyzer();

        $analyzer->analyze('/path/to/src');
    }

    #[Test]
    public function itHandlesMultipleFiles(): void
    {
        $files = array_map(
            static fn(int $i) => new SplFileInfo("/tmp/file{$i}.php"),
            range(1, 5),
        );

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator($files));
        $this->fileParser->method('parse')->willReturn([]);

        $this->progress->expects(self::once())->method('start')->with(5);
        $this->progress->expects(self::exactly(5))->method('advance');

        $analyzer = $this->createAnalyzer();

        $result = $analyzer->analyze('/path/to/src');

        self::assertSame(5, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);
    }

    #[Test]
    public function itHandlesMixedSuccessAndFailures(): void
    {
        $files = [
            new SplFileInfo('/tmp/valid1.php'),
            new SplFileInfo('/tmp/invalid.php'),
            new SplFileInfo('/tmp/valid2.php'),
        ];

        $this->fileDiscovery->method('discover')->willReturn(new ArrayIterator($files));
        $this->fileParser->method('parse')->willReturnCallback(
            static function (SplFileInfo $file): array {
                if ($file->getPathname() === '/tmp/invalid.php') {
                    throw new ParseException('/tmp/invalid.php', 'Syntax error');
                }

                return [];
            },
        );

        $analyzer = $this->createAnalyzer();

        $result = $analyzer->analyze('/path/to/src');

        self::assertSame(2, $result->filesAnalyzed);
        self::assertSame(1, $result->filesSkipped);
    }

    /**
     * @param iterable<GlobalContextCollectorInterface> $globalCollectors
     */
    private function createAnalyzer(
        ?DependencyCollectorInterface $dependencyCollector = null,
        iterable $globalCollectors = [],
    ): Analyzer {
        $compositeCollector = new CompositeCollector([]);

        return new Analyzer(
            fileDiscovery: $this->fileDiscovery,
            fileParser: $this->fileParser,
            compositeCollector: $compositeCollector,
            ruleExecutor: $this->ruleExecutor,
            configurationProvider: $this->configurationProvider,
            dependencyCollector: $dependencyCollector,
            globalCollectors: $globalCollectors,
            logger: $this->logger,
            progress: $this->progress,
        );
    }
}
