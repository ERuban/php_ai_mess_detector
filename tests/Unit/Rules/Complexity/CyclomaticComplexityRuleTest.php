<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Rules\Complexity;

use AiMessDetector\Core\Metric\AggregatedMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use AiMessDetector\Core\Metric\SymbolInfo;
use AiMessDetector\Core\Metric\SymbolType;
use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleCategory;
use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityOptions;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CyclomaticComplexityRule::class)]
#[CoversClass(CyclomaticComplexityOptions::class)]
final class CyclomaticComplexityRuleTest extends TestCase
{
    public function testGetName(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        self::assertSame('cyclomatic-complexity', $rule->getName());
    }

    public function testGetDescription(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        self::assertSame(
            'Checks if method cyclomatic complexity exceeds thresholds',
            $rule->getDescription(),
        );
    }

    public function testGetCategory(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        self::assertSame(RuleCategory::Complexity, $rule->getCategory());
    }

    public function testRequires(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        self::assertSame(['ccn'], $rule->requires());
    }

    public function testGetOptionsClass(): void
    {
        self::assertSame(
            CyclomaticComplexityOptions::class,
            CyclomaticComplexityRule::getOptionsClass(),
        );
    }

    public function testAnalyzeReturnsEmptyWhenDisabled(): void
    {
        $rule = new CyclomaticComplexityRule(
            new CyclomaticComplexityOptions(enabled: false),
        );

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->expects(self::never())->method('all');

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeReturnsEmptyWhenNoMethods(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([]);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeReturnsEmptyWhenBelowThreshold(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        $symbolPath = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
        $methodInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 10);

        $metricBag = new MetricBag();
        $metricBag->set('ccn', 5);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([$methodInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeGeneratesWarningWhenAboveWarningThreshold(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        $symbolPath = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
        $methodInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 10);

        $metricBag = new MetricBag();
        $metricBag->set('ccn', 15);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([$methodInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        self::assertCount(1, $violations);
        self::assertSame(Severity::Warning, $violations[0]->severity);
        self::assertSame('Cyclomatic complexity is 15', $violations[0]->message);
        self::assertSame(15, $violations[0]->metricValue);
        self::assertSame('cyclomatic-complexity', $violations[0]->ruleName);
        self::assertSame('src/Service/UserService.php', $violations[0]->location->file);
        self::assertSame(10, $violations[0]->location->line);
    }

    public function testAnalyzeGeneratesErrorWhenAboveErrorThreshold(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        $symbolPath = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
        $methodInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 10);

        $metricBag = new MetricBag();
        $metricBag->set('ccn', 25);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([$methodInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        self::assertCount(1, $violations);
        self::assertSame(Severity::Error, $violations[0]->severity);
        self::assertSame('Cyclomatic complexity is 25', $violations[0]->message);
        self::assertSame(25, $violations[0]->metricValue);
    }

    public function testAnalyzeWithCustomThresholds(): void
    {
        $rule = new CyclomaticComplexityRule(
            new CyclomaticComplexityOptions(
                warningThreshold: 5,
                errorThreshold: 10,
            ),
        );

        $symbolPath = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
        $methodInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 10);

        $metricBag = new MetricBag();
        $metricBag->set('ccn', 7);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([$methodInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        self::assertCount(1, $violations);
        self::assertSame(Severity::Warning, $violations[0]->severity);
    }

    public function testAnalyzeSkipsMethodsWithoutMetric(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        $symbolPath = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
        $methodInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 10);

        $metricBag = new MetricBag();
        // No ccn metric set

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([$methodInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeSkipsNonMetricBagResults(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        $symbolPath = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
        $methodInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 10);

        $aggregatedMetrics = new AggregatedMetrics(
            namespace: 'App\Service',
            classCount: 1,
            methodCount: 1,
            totalLoc: 100,
            avgCyclomaticComplexity: 5.0,
            maxCyclomaticComplexity: 5,
            avgLoc: 100.0,
            firstFile: 'src/Service/UserService.php',
        );

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([$methodInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($aggregatedMetrics);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeMultipleMethods(): void
    {
        $rule = new CyclomaticComplexityRule(new CyclomaticComplexityOptions());

        $symbolPath1 = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
        $symbolPath2 = SymbolPath::forMethod('App\Service', 'UserService', 'process');
        $symbolPath3 = SymbolPath::forMethod('App\Service', 'UserService', 'validate');

        $methodInfos = [
            new SymbolInfo($symbolPath1, 'src/Service/UserService.php', 10),
            new SymbolInfo($symbolPath2, 'src/Service/UserService.php', 30),
            new SymbolInfo($symbolPath3, 'src/Service/UserService.php', 50),
        ];

        $metricBag1 = new MetricBag();
        $metricBag1->set('ccn', 5); // Below threshold

        $metricBag2 = new MetricBag();
        $metricBag2->set('ccn', 15); // Warning

        $metricBag3 = new MetricBag();
        $metricBag3->set('ccn', 25); // Error

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn($methodInfos);
        $repository->method('get')
            ->willReturnCallback(fn(SymbolPath $path) => match ($path) {
                $symbolPath1 => $metricBag1,
                $symbolPath2 => $metricBag2,
                $symbolPath3 => $metricBag3,
                default => new MetricBag(),
            });

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        self::assertCount(2, $violations);
        self::assertSame(Severity::Warning, $violations[0]->severity);
        self::assertSame(15, $violations[0]->metricValue);
        self::assertSame(Severity::Error, $violations[1]->severity);
        self::assertSame(25, $violations[1]->metricValue);
    }

    public function testOptionsFromArray(): void
    {
        $options = CyclomaticComplexityOptions::fromArray([
            'enabled' => false,
            'warningThreshold' => 15,
            'errorThreshold' => 30,
        ]);

        self::assertFalse($options->enabled);
        self::assertSame(15, $options->warningThreshold);
        self::assertSame(30, $options->errorThreshold);
    }

    public function testOptionsFromArrayWithDefaults(): void
    {
        $options = CyclomaticComplexityOptions::fromArray([]);

        self::assertTrue($options->enabled);
        self::assertSame(10, $options->warningThreshold);
        self::assertSame(20, $options->errorThreshold);
    }

    #[DataProvider('thresholdBoundaryDataProvider')]
    public function testThresholdBoundaries(
        int $ccn,
        int $warningThreshold,
        int $errorThreshold,
        ?Severity $expectedSeverity,
    ): void {
        $rule = new CyclomaticComplexityRule(
            new CyclomaticComplexityOptions(
                warningThreshold: $warningThreshold,
                errorThreshold: $errorThreshold,
            ),
        );

        $symbolPath = SymbolPath::forMethod('App', 'Test', 'method');
        $methodInfo = new SymbolInfo($symbolPath, 'test.php', 1);

        $metricBag = new MetricBag();
        $metricBag->set('ccn', $ccn);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Method)
            ->willReturn([$methodInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        if ($expectedSeverity === null) {
            self::assertCount(0, $violations);
        } else {
            self::assertCount(1, $violations);
            self::assertSame($expectedSeverity, $violations[0]->severity);
        }
    }

    /**
     * @return iterable<string, array{int, int, int, ?Severity}>
     */
    public static function thresholdBoundaryDataProvider(): iterable
    {
        yield 'below warning threshold' => [9, 10, 20, null];
        yield 'at warning threshold' => [10, 10, 20, Severity::Warning];
        yield 'above warning, below error' => [15, 10, 20, Severity::Warning];
        yield 'at error threshold' => [20, 10, 20, Severity::Error];
        yield 'above error threshold' => [30, 10, 20, Severity::Error];
    }
}
