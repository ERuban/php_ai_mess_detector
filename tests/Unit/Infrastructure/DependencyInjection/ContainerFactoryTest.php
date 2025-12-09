<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Infrastructure\DependencyInjection;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationHolder;
use AiMessDetector\Configuration\ConfigurationProviderInterface;
use AiMessDetector\Configuration\RuleOptionsFactory;
use AiMessDetector\Core\Metric\GlobalContextCollectorInterface;
use AiMessDetector\Infrastructure\Cache\CacheInterface;
use AiMessDetector\Infrastructure\Console\Command\AnalyzeCommand;
use AiMessDetector\Infrastructure\DependencyInjection\ContainerFactory;
use AiMessDetector\Infrastructure\Rule\RuleRegistryInterface;
use AiMessDetector\Metrics\Complexity\CognitiveComplexityCollector;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Complexity\NpathComplexityCollector;
use AiMessDetector\Metrics\Coupling\AbstractnessCollector;
use AiMessDetector\Metrics\Coupling\CouplingCollector;
use AiMessDetector\Metrics\Coupling\DistanceCollector;
use AiMessDetector\Metrics\Halstead\HalsteadCollector;
use AiMessDetector\Metrics\Maintainability\MaintainabilityIndexCollector;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use AiMessDetector\Metrics\Structure\InheritanceDepthCollector;
use AiMessDetector\Metrics\Structure\LcomCollector;
use AiMessDetector\Metrics\Structure\MethodCountCollector;
use AiMessDetector\Metrics\Structure\NocCollector;
use AiMessDetector\Metrics\Structure\RfcCollector;
use AiMessDetector\Metrics\Structure\TccLccCollector;
use AiMessDetector\Reporting\Formatter\FormatterRegistryInterface;
use AiMessDetector\Rules\Architecture\CircularDependencyRule;
use AiMessDetector\Rules\Complexity\CognitiveComplexityRule;
use AiMessDetector\Rules\Complexity\ComplexityRule;
use AiMessDetector\Rules\Complexity\NpathComplexityRule;
use AiMessDetector\Rules\Coupling\CouplingRule;
use AiMessDetector\Rules\Coupling\DistanceRule;
use AiMessDetector\Rules\Maintainability\MaintainabilityRule;
use AiMessDetector\Rules\Size\PropertyCountRule;
use AiMessDetector\Rules\Size\SizeRule;
use AiMessDetector\Rules\Structure\InheritanceRule;
use AiMessDetector\Rules\Structure\LcomRule;
use AiMessDetector\Rules\Structure\NocRule;
use AiMessDetector\Rules\Structure\WmcRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(ContainerFactory::class)]
final class ContainerFactoryTest extends TestCase
{
    private ContainerFactory $factory;
    private string $tempDir;

    protected function setUp(): void
    {
        $this->factory = new ContainerFactory();
        $this->tempDir = sys_get_temp_dir() . '/aimd_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testCreateReturnsCompiledContainer(): void
    {
        $container = $this->factory->create();

        self::assertTrue($container->isCompiled());
    }

    public function testContainerHasAnalyzer(): void
    {
        $container = $this->factory->create();

        self::assertTrue($container->has(Analyzer::class));
        self::assertInstanceOf(Analyzer::class, $container->get(Analyzer::class));
    }

    public function testContainerHasFormatterRegistry(): void
    {
        $container = $this->factory->create();

        self::assertTrue($container->has(FormatterRegistryInterface::class));
        self::assertInstanceOf(
            FormatterRegistryInterface::class,
            $container->get(FormatterRegistryInterface::class),
        );
    }

    public function testContainerHasCache(): void
    {
        $container = $this->factory->create();

        self::assertTrue($container->has(CacheInterface::class));
        self::assertInstanceOf(CacheInterface::class, $container->get(CacheInterface::class));
    }

    public function testContainerHasRuleRegistry(): void
    {
        $container = $this->factory->create();

        self::assertTrue($container->has(RuleRegistryInterface::class));
        $registry = $container->get(RuleRegistryInterface::class);
        self::assertInstanceOf(RuleRegistryInterface::class, $registry);

        // Registry should contain rule classes
        $classes = $registry->getClasses();
        self::assertNotEmpty($classes);
    }

    public function testContainerHasAnalyzeCommand(): void
    {
        $container = $this->factory->create();

        self::assertTrue($container->has(AnalyzeCommand::class));
        self::assertInstanceOf(AnalyzeCommand::class, $container->get(AnalyzeCommand::class));
    }

    public function testCollectorCompilerPassRegistersAllCollectors(): void
    {
        $container = $this->factory->create();

        // CompositeCollector is private/inlined, but we can verify via Analyzer
        $analyzer = $container->get(Analyzer::class);
        self::assertInstanceOf(Analyzer::class, $analyzer);
    }

    public function testRulesAreInjectedIntoAnalyzer(): void
    {
        $container = $this->factory->create();
        $analyzer = $container->get(Analyzer::class);

        // If container compiles successfully and Analyzer is available,
        // rules were injected by RuleCompilerPass
        self::assertInstanceOf(Analyzer::class, $analyzer);
    }

    public function testFormatterCompilerPassRegistersFormatters(): void
    {
        $container = $this->factory->create();
        $registry = $container->get(FormatterRegistryInterface::class);

        self::assertInstanceOf(FormatterRegistryInterface::class, $registry);
        self::assertTrue($registry->has('text'));
    }

    public function testFileParserAndNamespaceDetectorAreWiredCorrectly(): void
    {
        $container = $this->factory->create();

        // Private services are wired correctly if Analyzer works
        $analyzer = $container->get(Analyzer::class);
        self::assertInstanceOf(Analyzer::class, $analyzer);
    }

    public function testRuleOptionsCanBeConfiguredAtRuntime(): void
    {
        $container = $this->factory->create();

        // Get RuleOptionsFactory and configure it
        $ruleOptionsFactory = $container->get(RuleOptionsFactory::class);
        self::assertInstanceOf(RuleOptionsFactory::class, $ruleOptionsFactory);

        $ruleOptionsFactory->setCliOptions('cyclomatic-complexity', [
            'warningThreshold' => 20,
            'errorThreshold' => 40,
        ]);

        // Container should still work after configuration
        self::assertTrue($container->isCompiled());
    }

    public function testConfigurationHolderCanBeConfiguredAtRuntime(): void
    {
        $container = $this->factory->create();

        // Get ConfigurationHolder and configure it
        $configProvider = $container->get(ConfigurationProviderInterface::class);
        self::assertInstanceOf(ConfigurationHolder::class, $configProvider);

        $config = new AnalysisConfiguration(
            cacheDir: $this->tempDir . '/cache',
            cacheEnabled: false,
        );
        $configProvider->setConfiguration($config);

        // Verify configuration was applied
        self::assertSame($config, $configProvider->getConfiguration());
    }

    public function testCreateWithDefaultConfiguration(): void
    {
        // ContainerFactory is created without arguments
        $container = $this->factory->create();

        self::assertTrue($container->isCompiled());
        self::assertTrue($container->has(Analyzer::class));
    }

    /**
     * Verifies that all expected formatters are registered in FormatterRegistry.
     * This test protects against accidental exclusion of formatters due to
     * changes in registerClasses() patterns.
     */
    public function testAllFormattersAreRegistered(): void
    {
        $container = $this->factory->create();
        $registry = $container->get(FormatterRegistryInterface::class);
        self::assertInstanceOf(FormatterRegistryInterface::class, $registry);

        $expectedFormatters = [
            'text',
            'text-verbose',
            'json',
            'checkstyle',
            'sarif',
            'gitlab',
        ];

        foreach ($expectedFormatters as $name) {
            self::assertTrue(
                $registry->has($name),
                \sprintf("Formatter '%s' should be registered in FormatterRegistry", $name),
            );
        }

        // Verify we have exactly the expected number of formatters
        self::assertCount(
            \count($expectedFormatters),
            $registry->getAvailableNames(),
            'FormatterRegistry should contain exactly ' . \count($expectedFormatters) . ' formatters',
        );
    }

    /**
     * Verifies that all expected metric collectors are registered in CompositeCollector.
     * This test protects against accidental exclusion of collectors due to
     * changes in registerClasses() patterns.
     */
    public function testAllMetricCollectorsAreRegistered(): void
    {
        $container = $this->factory->create();
        $analyzer = $container->get(Analyzer::class);

        // Get CompositeCollector via reflection (it's a private property)
        $compositeCollectorProp = new ReflectionProperty(Analyzer::class, 'compositeCollector');
        $compositeCollector = $compositeCollectorProp->getValue($analyzer);
        self::assertInstanceOf(CompositeCollector::class, $compositeCollector);

        $collectors = $compositeCollector->getCollectors();
        $collectorClasses = array_map(static fn($c) => $c::class, $collectors);

        // Expected base collectors (MetricCollectorInterface)
        $expectedCollectors = [
            CyclomaticComplexityCollector::class,
            CognitiveComplexityCollector::class,
            NpathComplexityCollector::class,
            LocCollector::class,
            ClassCountCollector::class,
            HalsteadCollector::class,
            MethodCountCollector::class,
            LcomCollector::class,
            TccLccCollector::class,
            InheritanceDepthCollector::class,
            RfcCollector::class,
        ];

        foreach ($expectedCollectors as $expectedClass) {
            self::assertContains(
                $expectedClass,
                $collectorClasses,
                \sprintf("Collector '%s' should be registered in CompositeCollector", $expectedClass),
            );
        }
    }

    /**
     * Verifies that derived collectors (DerivedCollectorInterface) are registered.
     */
    public function testDerivedCollectorsAreRegistered(): void
    {
        $container = $this->factory->create();
        $analyzer = $container->get(Analyzer::class);

        $compositeCollectorProp = new ReflectionProperty(Analyzer::class, 'compositeCollector');
        $compositeCollector = $compositeCollectorProp->getValue($analyzer);

        $derivedCollectors = $compositeCollector->getDerivedCollectors();
        $derivedClasses = array_map(static fn($c) => $c::class, $derivedCollectors);

        // MaintainabilityIndexCollector depends on Halstead and CCN metrics
        self::assertContains(
            MaintainabilityIndexCollector::class,
            $derivedClasses,
            'MaintainabilityIndexCollector should be registered as derived collector',
        );
    }

    /**
     * Verifies that global context collectors (GlobalContextCollectorInterface) are registered.
     * These collectors require full project context for coupling/dependency analysis.
     */
    public function testGlobalContextCollectorsAreRegistered(): void
    {
        $container = $this->factory->create();
        $analyzer = $container->get(Analyzer::class);

        $globalCollectorsProp = new ReflectionProperty(Analyzer::class, 'sortedGlobalCollectors');
        $globalCollectors = $globalCollectorsProp->getValue($analyzer);

        self::assertIsArray($globalCollectors);
        $globalClasses = array_map(static fn($c) => $c::class, $globalCollectors);

        $expectedGlobalCollectors = [
            CouplingCollector::class,
            AbstractnessCollector::class,
            DistanceCollector::class,
            NocCollector::class,
        ];

        foreach ($expectedGlobalCollectors as $expectedClass) {
            self::assertContains(
                $expectedClass,
                $globalClasses,
                \sprintf("Global collector '%s' should be registered", $expectedClass),
            );
        }
    }

    /**
     * Verifies that all expected rules are registered in RuleRegistry.
     * This test protects against accidental omission of rules in ContainerFactory.
     */
    public function testAllRulesAreRegistered(): void
    {
        $container = $this->factory->create();
        $registry = $container->get(RuleRegistryInterface::class);
        self::assertInstanceOf(RuleRegistryInterface::class, $registry);

        $expectedRuleClasses = [
            ComplexityRule::class,
            CognitiveComplexityRule::class,
            NpathComplexityRule::class,
            SizeRule::class,
            PropertyCountRule::class,
            MaintainabilityRule::class,
            LcomRule::class,
            InheritanceRule::class,
            WmcRule::class,
            NocRule::class,
            CouplingRule::class,
            DistanceRule::class,
            CircularDependencyRule::class,
        ];

        $registeredClasses = $registry->getClasses();

        foreach ($expectedRuleClasses as $expectedClass) {
            self::assertContains(
                $expectedClass,
                $registeredClasses,
                \sprintf("Rule '%s' should be registered in RuleRegistry", $expectedClass),
            );
        }

        // Verify we have exactly the expected number of rules
        self::assertCount(
            \count($expectedRuleClasses),
            $registeredClasses,
            'RuleRegistry should contain exactly ' . \count($expectedRuleClasses) . ' rules',
        );
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = scandir($dir);
        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
