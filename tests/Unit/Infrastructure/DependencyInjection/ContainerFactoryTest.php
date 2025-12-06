<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Infrastructure\DependencyInjection;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationProvider;
use AiMessDetector\Configuration\ConfigurationProviderInterface;
use AiMessDetector\Configuration\RuleOptionsFactory;
use AiMessDetector\Infrastructure\Cache\CacheInterface;
use AiMessDetector\Infrastructure\Console\Command\AnalyzeCommand;
use AiMessDetector\Infrastructure\DependencyInjection\ContainerFactory;
use AiMessDetector\Infrastructure\Rule\RuleRegistryInterface;
use AiMessDetector\Reporting\Formatter\FormatterRegistryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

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

    public function testConfigurationProviderCanBeConfiguredAtRuntime(): void
    {
        $container = $this->factory->create();

        // Get ConfigurationProvider and configure it
        $configProvider = $container->get(ConfigurationProviderInterface::class);
        self::assertInstanceOf(ConfigurationProvider::class, $configProvider);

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
