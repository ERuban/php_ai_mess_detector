<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Integration;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Analysis\Collection\Dependency\DependencyCollector;
use AiMessDetector\Analysis\Collection\Dependency\DependencyGraphBuilder;
use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Analysis\Discovery\FinderFileDiscovery;
use AiMessDetector\Analysis\RuleExecution\RuleExecutor;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationHolder;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Infrastructure\Ast\PhpFileParser;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Coupling\AbstractnessCollector;
use AiMessDetector\Metrics\Coupling\CouplingCollector;
use AiMessDetector\Metrics\Coupling\DistanceCollector;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use AiMessDetector\Rules\Coupling\ClassCouplingOptions;
use AiMessDetector\Rules\Coupling\CouplingOptions;
use AiMessDetector\Rules\Coupling\CouplingRule;
use AiMessDetector\Rules\Coupling\DistanceRule;
use AiMessDetector\Rules\Coupling\NamespaceCouplingOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * E2E tests for coupling metrics (PLAN-002).
 *
 * Tests the full pipeline: collection → graph building → coupling metrics → rules.
 */
#[CoversClass(CouplingCollector::class)]
#[CoversClass(AbstractnessCollector::class)]
#[CoversClass(DistanceCollector::class)]
#[CoversClass(DependencyCollector::class)]
#[CoversClass(CouplingRule::class)]
#[CoversClass(DistanceRule::class)]
final class CouplingMetricsTest extends TestCase
{
    private const FIXTURES_PATH = __DIR__ . '/../Fixtures/CouplingProject';

    #[Test]
    public function itCollectsCouplingMetricsForClasses(): void
    {
        $result = $this->analyze();

        // EntityInterface: Ca=1 (AbstractEntity implements it), Ce=0
        $entityMetrics = $result->metrics->get(
            SymbolPath::forClass('Fixtures\CouplingProject\Core', 'EntityInterface'),
        );
        self::assertSame(1, $entityMetrics->get('ca'), 'EntityInterface Ca');
        self::assertSame(0, $entityMetrics->get('ce'), 'EntityInterface Ce');
        self::assertEqualsWithDelta(0.0, $entityMetrics->get('instability'), 0.001, 'EntityInterface Instability');

        // AbstractEntity: Ca=2 (User, Order extend it), Ce=1 (implements EntityInterface)
        $abstractEntityMetrics = $result->metrics->get(
            SymbolPath::forClass('Fixtures\CouplingProject\Core', 'AbstractEntity'),
        );
        self::assertSame(2, $abstractEntityMetrics->get('ca'), 'AbstractEntity Ca');
        self::assertSame(1, $abstractEntityMetrics->get('ce'), 'AbstractEntity Ce');
        // Instability = 1 / (2 + 1) = 0.333...
        self::assertEqualsWithDelta(0.333, $abstractEntityMetrics->get('instability'), 0.01, 'AbstractEntity Instability');

        // User: Ca=1 (UserService uses it), Ce=1 (extends AbstractEntity)
        $userMetrics = $result->metrics->get(
            SymbolPath::forClass('Fixtures\CouplingProject\Domain', 'User'),
        );
        self::assertSame(1, $userMetrics->get('ca'), 'User Ca');
        self::assertSame(1, $userMetrics->get('ce'), 'User Ce');
        self::assertEqualsWithDelta(0.5, $userMetrics->get('instability'), 0.001, 'User Instability');

        // Order: Ca=1 (OrderService uses it), Ce=1 (extends AbstractEntity)
        $orderMetrics = $result->metrics->get(
            SymbolPath::forClass('Fixtures\CouplingProject\Domain', 'Order'),
        );
        self::assertSame(1, $orderMetrics->get('ca'), 'Order Ca');
        self::assertSame(1, $orderMetrics->get('ce'), 'Order Ce');
        self::assertEqualsWithDelta(0.5, $orderMetrics->get('instability'), 0.001, 'Order Instability');

        // UserService: Ca=0, Ce=1 (uses User)
        $userServiceMetrics = $result->metrics->get(
            SymbolPath::forClass('Fixtures\CouplingProject\Service', 'UserService'),
        );
        self::assertSame(0, $userServiceMetrics->get('ca'), 'UserService Ca');
        self::assertSame(1, $userServiceMetrics->get('ce'), 'UserService Ce');
        self::assertEqualsWithDelta(1.0, $userServiceMetrics->get('instability'), 0.001, 'UserService Instability');

        // StandaloneClass: not in dependency graph (no dependencies)
        // but should still have metrics from file collection
        $standaloneMetrics = $result->metrics->get(
            SymbolPath::forClass('Fixtures\CouplingProject\Isolated', 'StandaloneClass'),
        );
        // Coupling metrics are null for isolated classes not in the dependency graph
        self::assertNull($standaloneMetrics->get('ca'), 'StandaloneClass has no Ca (isolated)');
        self::assertNull($standaloneMetrics->get('ce'), 'StandaloneClass has no Ce (isolated)');
    }

    #[Test]
    public function itCollectsCouplingMetricsForNamespaces(): void
    {
        $result = $this->analyze();

        // Core namespace: incoming deps from Domain (User, Order)
        // Ca = 2 (User depends on AbstractEntity, Order depends on AbstractEntity)
        // Ce = 0 (no dependencies to other namespaces)
        $coreMetrics = $result->metrics->get(
            SymbolPath::forNamespace('Fixtures\CouplingProject\Core'),
        );
        self::assertSame(2, $coreMetrics->get('ca'), 'Core namespace Ca');
        self::assertSame(0, $coreMetrics->get('ce'), 'Core namespace Ce');
        self::assertEqualsWithDelta(0.0, $coreMetrics->get('instability'), 0.001, 'Core namespace Instability');

        // Domain namespace: depends on Core (AbstractEntity)
        // Ce = 1 (depends on Core via AbstractEntity)
        // Ca = 2 (UserService depends on User, OrderService depends on Order)
        $domainMetrics = $result->metrics->get(
            SymbolPath::forNamespace('Fixtures\CouplingProject\Domain'),
        );
        self::assertSame(2, $domainMetrics->get('ca'), 'Domain namespace Ca');
        self::assertSame(1, $domainMetrics->get('ce'), 'Domain namespace Ce');
        // Instability = 1 / (2 + 1) = 0.333
        self::assertEqualsWithDelta(0.333, $domainMetrics->get('instability'), 0.01, 'Domain namespace Instability');

        // Service namespace: depends on Domain
        // Ce = 2 (unique external classes: User, Order - both from Domain)
        // Ca = 0 (nobody depends on Service)
        $serviceMetrics = $result->metrics->get(
            SymbolPath::forNamespace('Fixtures\CouplingProject\Service'),
        );
        self::assertSame(0, $serviceMetrics->get('ca'), 'Service namespace Ca');
        self::assertSame(2, $serviceMetrics->get('ce'), 'Service namespace Ce (User + Order)');
        self::assertEqualsWithDelta(1.0, $serviceMetrics->get('instability'), 0.001, 'Service namespace Instability');

        // Isolated namespace: not in dependency graph (no dependencies)
        // Namespace coupling metrics only exist if classes have dependencies
        $isolatedMetrics = $result->metrics->get(
            SymbolPath::forNamespace('Fixtures\CouplingProject\Isolated'),
        );
        // Isolated namespace is collected through file analysis but not coupling
        self::assertNull($isolatedMetrics->get('ca'), 'Isolated namespace has no Ca');
        self::assertNull($isolatedMetrics->get('ce'), 'Isolated namespace has no Ce');
    }

    #[Test]
    public function itGeneratesCouplingViolationsForHighInstability(): void
    {
        $result = $this->analyzeWithRules([
            new CouplingRule(
                new CouplingOptions(
                    class: new ClassCouplingOptions(
                        enabled: true,
                        maxInstabilityWarning: 0.9,
                        maxInstabilityError: 1.0,
                    ),
                    namespace: new NamespaceCouplingOptions(
                        enabled: true,
                        maxInstabilityWarning: 0.9,
                        maxInstabilityError: 1.0,
                    ),
                ),
            ),
        ]);

        // UserService and OrderService have instability = 1.0
        // Service namespace has instability = 1.0
        // Should have violations for these

        // Should have violations for classes with instability = 1.0
        self::assertGreaterThan(
            0,
            \count($result->violations),
            'Should have coupling violations',
        );

        // Should have at least warnings
        self::assertTrue($result->hasWarnings() || $result->hasErrors());
    }

    #[Test]
    public function itCountsAnalyzedFiles(): void
    {
        $result = $this->analyze();

        // 7 files in the fixture project
        self::assertSame(7, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);
    }

    private function analyze(): \AiMessDetector\Analysis\Pipeline\AnalysisResult
    {
        return $this->analyzeWithRules([]);
    }

    /**
     * @param list<\AiMessDetector\Core\Rule\RuleInterface> $rules
     */
    private function analyzeWithRules(array $rules): \AiMessDetector\Analysis\Pipeline\AnalysisResult
    {
        $configurationProvider = new ConfigurationHolder();
        $configurationProvider->setConfiguration(new AnalysisConfiguration());
        $configurationProvider->setRuleOptions([]);

        $ruleExecutor = new RuleExecutor($rules, $configurationProvider);

        $baseCollectors = [
            new CyclomaticComplexityCollector(),
            new ClassCountCollector(),
            new LocCollector(),
        ];

        $globalCollectors = [
            new CouplingCollector(),
            new AbstractnessCollector(),
            new DistanceCollector(),
        ];

        $analyzer = new Analyzer(
            fileDiscovery: new FinderFileDiscovery(),
            fileParser: new PhpFileParser(),
            compositeCollector: new CompositeCollector($baseCollectors),
            ruleExecutor: $ruleExecutor,
            configurationProvider: $configurationProvider,
            dependencyCollector: new DependencyCollector(),
            globalCollectors: $globalCollectors,
            graphBuilder: new DependencyGraphBuilder(),
        );

        return $analyzer->analyze(self::FIXTURES_PATH);
    }
}
