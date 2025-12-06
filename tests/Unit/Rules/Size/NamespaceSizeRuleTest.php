<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Rules\Size;

use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleCategory;
use AiMessDetector\Core\Symbol\SymbolInfo;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Rules\Size\NamespaceSizeOptions;
use AiMessDetector\Rules\Size\NamespaceSizeRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NamespaceSizeRule::class)]
#[CoversClass(NamespaceSizeOptions::class)]
final class NamespaceSizeRuleTest extends TestCase
{
    public function testGetName(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        self::assertSame('namespace-size', $rule->getName());
    }

    public function testGetDescription(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        self::assertSame(
            'Checks if namespace has too many classes',
            $rule->getDescription(),
        );
    }

    public function testGetCategory(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        self::assertSame(RuleCategory::Size, $rule->getCategory());
    }

    public function testRequires(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        self::assertSame(['classCount'], $rule->requires());
    }

    public function testGetOptionsClass(): void
    {
        self::assertSame(
            NamespaceSizeOptions::class,
            NamespaceSizeRule::getOptionsClass(),
        );
    }

    public function testAnalyzeReturnsEmptyWhenDisabled(): void
    {
        $rule = new NamespaceSizeRule(
            new NamespaceSizeOptions(enabled: false),
        );

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->expects(self::never())->method('all');

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeReturnsEmptyWhenNoNamespaces(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([]);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeReturnsEmptyWhenBelowThreshold(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        $symbolPath = SymbolPath::forNamespace('App\Service');
        $namespaceInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 0);

        $metricBag = new MetricBag();
        $metricBag->set('classCount.sum', 5);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([$namespaceInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeReturnsEmptyWhenNamespaceHasZeroClasses(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        $symbolPath = SymbolPath::forNamespace('App\Service');
        $namespaceInfo = new SymbolInfo($symbolPath, 'src/Service/functions.php', 0);

        $metricBag = new MetricBag();
        $metricBag->set('classCount.sum', 0);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([$namespaceInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeReturnsEmptyWhenNoClassCountMetric(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        $symbolPath = SymbolPath::forNamespace('App\Service');
        $namespaceInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 0);

        $metricBag = new MetricBag();
        // No classCount.sum set

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([$namespaceInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);

        self::assertSame([], $rule->analyze($context));
    }

    public function testAnalyzeGeneratesWarningWhenAboveWarningThreshold(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        $symbolPath = SymbolPath::forNamespace('App\Service');
        $namespaceInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 0);

        $metricBag = new MetricBag();
        $metricBag->set('classCount.sum', 12);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([$namespaceInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        self::assertCount(1, $violations);
        self::assertSame(Severity::Warning, $violations[0]->severity);
        self::assertSame('Namespace has 12 classes', $violations[0]->message);
        self::assertSame(12, $violations[0]->metricValue);
        self::assertSame('namespace-size', $violations[0]->ruleName);
        self::assertSame('src/Service/UserService.php', $violations[0]->location->file);
        self::assertNull($violations[0]->location->line);
    }

    public function testAnalyzeGeneratesErrorWhenAboveErrorThreshold(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        $symbolPath = SymbolPath::forNamespace('App\Service');
        $namespaceInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 0);

        $metricBag = new MetricBag();
        $metricBag->set('classCount.sum', 20);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([$namespaceInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        self::assertCount(1, $violations);
        self::assertSame(Severity::Error, $violations[0]->severity);
        self::assertSame('Namespace has 20 classes', $violations[0]->message);
        self::assertSame(20, $violations[0]->metricValue);
    }

    public function testAnalyzeWithCustomThresholds(): void
    {
        $rule = new NamespaceSizeRule(
            new NamespaceSizeOptions(
                warningThreshold: 3,
                errorThreshold: 5,
            ),
        );

        $symbolPath = SymbolPath::forNamespace('App\Service');
        $namespaceInfo = new SymbolInfo($symbolPath, 'src/Service/UserService.php', 0);

        $metricBag = new MetricBag();
        $metricBag->set('classCount.sum', 4);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([$namespaceInfo]);
        $repository->method('get')
            ->with($symbolPath)
            ->willReturn($metricBag);

        $context = new AnalysisContext($repository);
        $violations = $rule->analyze($context);

        self::assertCount(1, $violations);
        self::assertSame(Severity::Warning, $violations[0]->severity);
    }

    public function testAnalyzeMultipleNamespaces(): void
    {
        $rule = new NamespaceSizeRule(new NamespaceSizeOptions());

        $symbolPath1 = SymbolPath::forNamespace('App\Service');
        $symbolPath2 = SymbolPath::forNamespace('App\Repository');
        $symbolPath3 = SymbolPath::forNamespace('App\Controller');

        $namespaceInfos = [
            new SymbolInfo($symbolPath1, 'src/Service/UserService.php', 0),
            new SymbolInfo($symbolPath2, 'src/Repository/UserRepository.php', 0),
            new SymbolInfo($symbolPath3, 'src/Controller/UserController.php', 0),
        ];

        $metricBag1 = new MetricBag();
        $metricBag1->set('classCount.sum', 5); // Below threshold

        $metricBag2 = new MetricBag();
        $metricBag2->set('classCount.sum', 12); // Warning

        $metricBag3 = new MetricBag();
        $metricBag3->set('classCount.sum', 18); // Error

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn($namespaceInfos);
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
        self::assertSame(12, $violations[0]->metricValue);
        self::assertSame(Severity::Error, $violations[1]->severity);
        self::assertSame(18, $violations[1]->metricValue);
    }

    public function testOptionsFromArray(): void
    {
        $options = NamespaceSizeOptions::fromArray([
            'enabled' => false,
            'warningThreshold' => 20,
            'errorThreshold' => 30,
            'countInterfaces' => false,
            'countTraits' => false,
            'countEnums' => false,
        ]);

        self::assertFalse($options->enabled);
        self::assertSame(20, $options->warningThreshold);
        self::assertSame(30, $options->errorThreshold);
        self::assertFalse($options->countInterfaces);
        self::assertFalse($options->countTraits);
        self::assertFalse($options->countEnums);
    }

    public function testOptionsFromArrayWithDefaults(): void
    {
        $options = NamespaceSizeOptions::fromArray([]);

        self::assertTrue($options->enabled);
        self::assertSame(10, $options->warningThreshold);
        self::assertSame(15, $options->errorThreshold);
        self::assertTrue($options->countInterfaces);
        self::assertTrue($options->countTraits);
        self::assertTrue($options->countEnums);
    }

    #[DataProvider('thresholdBoundaryDataProvider')]
    public function testThresholdBoundaries(
        int $classCount,
        int $warningThreshold,
        int $errorThreshold,
        ?Severity $expectedSeverity,
    ): void {
        $rule = new NamespaceSizeRule(
            new NamespaceSizeOptions(
                warningThreshold: $warningThreshold,
                errorThreshold: $errorThreshold,
            ),
        );

        $symbolPath = SymbolPath::forNamespace('App\Test');
        $namespaceInfo = new SymbolInfo($symbolPath, 'test.php', 0);

        $metricBag = new MetricBag();
        $metricBag->set('classCount.sum', $classCount);

        $repository = $this->createMock(MetricRepositoryInterface::class);
        $repository->method('all')
            ->with(SymbolType::Namespace_)
            ->willReturn([$namespaceInfo]);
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
        yield 'below warning threshold' => [9, 10, 15, null];
        yield 'at warning threshold' => [10, 10, 15, Severity::Warning];
        yield 'above warning, below error' => [12, 10, 15, Severity::Warning];
        yield 'at error threshold' => [15, 10, 15, Severity::Error];
        yield 'above error threshold' => [20, 10, 15, Severity::Error];
    }
}
