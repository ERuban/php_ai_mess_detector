<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\DependencyInjection;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Analysis\AnalyzerInterface;
use AiMessDetector\Analysis\Collector\CompositeCollector;
use AiMessDetector\Analysis\Discovery\FileDiscoveryInterface;
use AiMessDetector\Analysis\Discovery\FinderFileDiscovery;
use AiMessDetector\Analysis\Namespace_\ChainNamespaceDetector;
use AiMessDetector\Analysis\Namespace_\Psr4NamespaceDetector;
use AiMessDetector\Analysis\Namespace_\TokenizerNamespaceDetector;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Analysis\RuleExecutor;
use AiMessDetector\Analysis\RuleExecutorInterface;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationProvider;
use AiMessDetector\Configuration\ConfigurationProviderInterface;
use AiMessDetector\Configuration\Loader\ConfigLoaderInterface;
use AiMessDetector\Configuration\Loader\YamlConfigLoader;
use AiMessDetector\Configuration\RuleOptionsFactory;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use AiMessDetector\Core\Namespace_\NamespaceDetectorInterface;
use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Infrastructure\Ast\CachedFileParser;
use AiMessDetector\Infrastructure\Ast\FileParserFactory;
use AiMessDetector\Infrastructure\Ast\PhpFileParser;
use AiMessDetector\Infrastructure\Cache\CacheFactory;
use AiMessDetector\Infrastructure\Cache\CacheInterface;
use AiMessDetector\Infrastructure\Cache\CacheKeyGenerator;
use AiMessDetector\Infrastructure\Console\Command\AnalyzeCommand;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\CollectorCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\FormatterCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\RuleCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\RuleRegistryCompilerPass;
use AiMessDetector\Infrastructure\Rule\RuleRegistry;
use AiMessDetector\Infrastructure\Rule\RuleRegistryInterface;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use AiMessDetector\Reporting\Formatter\FormatterRegistry;
use AiMessDetector\Reporting\Formatter\FormatterRegistryInterface;
use AiMessDetector\Reporting\Formatter\TextFormatter;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityOptions;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityRule;
use AiMessDetector\Rules\Size\NamespaceSizeOptions;
use AiMessDetector\Rules\Size\NamespaceSizeRule;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Unified factory for creating the DI container.
 *
 * This single container provides all services needed for both CLI and analysis:
 * - RuleRegistry with rule classes (for CLI option discovery)
 * - ConfigLoader for reading configuration files
 * - AnalyzeCommand with injected dependencies
 * - All analysis services (Analyzer, Collectors, Rules, etc.)
 *
 * Runtime configuration is handled through ConfigurationProviderInterface and
 * RuleOptionsFactory, which can be configured after container creation but
 * before rules are instantiated (rules are lazy-loaded).
 */
final class ContainerFactory
{
    /**
     * Create a fully configured container.
     *
     * The container is created with default configuration. Runtime configuration
     * (from CLI or config file) should be set through:
     * - ConfigurationProviderInterface::setConfiguration()
     * - RuleOptionsFactory::setCliOptions()
     *
     * These must be called BEFORE rules are used (e.g., before Analyzer::analyze()).
     */
    public function create(): ContainerBuilder
    {
        $container = new ContainerBuilder();

        // Autoconfigure: all RuleInterface implementations get tagged and made lazy
        $container->registerForAutoconfiguration(RuleInterface::class)
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // Register configuration provider (runtime-configurable)
        $this->registerConfigurationProvider($container);

        // Register cache infrastructure
        $this->registerCache($container);

        // Register parser infrastructure
        $this->registerParsers($container);

        // Register namespace detection
        $this->registerNamespaceDetection($container);

        // Register collectors
        $this->registerCollectors($container);

        // Register rules statically
        $this->registerRules($container);

        // Register rule registry (collects rule classes via compiler pass)
        $this->registerRuleRegistry($container);

        // Register analysis components
        $this->registerAnalysis($container);

        // Register formatters
        $this->registerFormatters($container);

        // Register CLI infrastructure
        $this->registerCli($container);

        // Add compiler passes
        $container->addCompilerPass(new CollectorCompilerPass());
        $container->addCompilerPass(new RuleRegistryCompilerPass());
        $container->addCompilerPass(new RuleCompilerPass());
        $container->addCompilerPass(new FormatterCompilerPass());

        // Compile container
        $container->compile();

        return $container;
    }

    /**
     * Registers configuration providers as mutable singletons.
     *
     * These are initialized with defaults and can be reconfigured at runtime
     * through setConfiguration()/setCliOptions() before rules are instantiated.
     */
    private function registerConfigurationProvider(ContainerBuilder $container): void
    {
        // RuleOptionsFactory - mutable, can be configured with CLI options at runtime
        $container->register(RuleOptionsFactory::class)
            ->setSynthetic(true)
            ->setPublic(true);
        $container->set(RuleOptionsFactory::class, new RuleOptionsFactory());

        // ConfigurationProvider - mutable, configured at runtime with merged config
        $configProvider = new ConfigurationProvider();
        $configProvider->setConfiguration(new AnalysisConfiguration());

        $container->register(ConfigurationProviderInterface::class)
            ->setSynthetic(true)
            ->setPublic(true);
        $container->set(ConfigurationProviderInterface::class, $configProvider);
    }

    private function registerCache(ContainerBuilder $container): void
    {
        $container->register(CacheKeyGenerator::class);

        // CacheFactory creates FileCache lazily based on runtime configuration
        $container->register(CacheFactory::class)
            ->setArguments([new Reference(ConfigurationProviderInterface::class)])
            ->setPublic(true);

        // CacheInterface is created through factory
        $container->register(CacheInterface::class)
            ->setFactory([new Reference(CacheFactory::class), 'create'])
            ->setPublic(true);
    }

    private function registerParsers(ContainerBuilder $container): void
    {
        $container->register(PhpFileParser::class);

        $container->register(CachedFileParser::class)
            ->setArguments([
                new Reference(PhpFileParser::class),
                new Reference(CacheInterface::class),
                new Reference(CacheKeyGenerator::class),
            ]);

        $container->register(FileParserFactory::class)
            ->setArguments([
                new Reference(PhpFileParser::class),
                new Reference(CacheInterface::class),
                new Reference(CacheKeyGenerator::class),
                new Reference(ConfigurationProviderInterface::class),
            ]);

        // Register FileParserInterface using factory
        $container->register(FileParserInterface::class)
            ->setFactory([new Reference(FileParserFactory::class), 'create']);
    }

    private function registerNamespaceDetection(ContainerBuilder $container): void
    {
        $container->register(TokenizerNamespaceDetector::class);

        // Use default composer.json path; runtime config can override PSR-4 mappings
        $container->register(Psr4NamespaceDetector::class)
            ->setArguments(['composer.json']);

        // Chain detector with PSR-4 first, then tokenizer as fallback
        $container->register(ChainNamespaceDetector::class)
            ->setArguments([[
                new Reference(Psr4NamespaceDetector::class),
                new Reference(TokenizerNamespaceDetector::class),
            ]]);

        $container->setAlias(NamespaceDetectorInterface::class, ChainNamespaceDetector::class);
    }

    private function registerCollectors(ContainerBuilder $container): void
    {
        $container->register(CyclomaticComplexityCollector::class)
            ->addTag(CollectorCompilerPass::TAG);

        $container->register(ClassCountCollector::class)
            ->addTag(CollectorCompilerPass::TAG);

        $container->register(LocCollector::class)
            ->addTag(CollectorCompilerPass::TAG);

        // CompositeCollector will be populated by compiler pass
        $container->register(CompositeCollector::class)
            ->setArguments([[]]);
    }

    /**
     * Registers all rules statically with their options factories.
     *
     * Both rules and their options are marked as lazy to ensure they are only
     * instantiated when accessed. This allows RuleOptionsFactory to be configured
     * at runtime BEFORE rules read their options.
     */
    private function registerRules(ContainerBuilder $container): void
    {
        // CyclomaticComplexityRule
        $container->register('aimd.rule.cyclomatic_complexity.options', CyclomaticComplexityOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([CyclomaticComplexityRule::NAME, CyclomaticComplexityOptions::class])
            ->setLazy(true);

        $container->register(CyclomaticComplexityRule::class)
            ->setArguments([new Reference('aimd.rule.cyclomatic_complexity.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // NamespaceSizeRule
        $container->register('aimd.rule.namespace_size.options', NamespaceSizeOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([NamespaceSizeRule::NAME, NamespaceSizeOptions::class])
            ->setLazy(true);

        $container->register(NamespaceSizeRule::class)
            ->setArguments([new Reference('aimd.rule.namespace_size.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);
    }

    private function registerRuleRegistry(ContainerBuilder $container): void
    {
        // RuleRegistry will have rule classes injected by RuleRegistryCompilerPass
        $container->register(RuleRegistry::class)
            ->setArguments(['$ruleClasses' => []])
            ->setPublic(true);

        $container->setAlias(RuleRegistryInterface::class, RuleRegistry::class)
            ->setPublic(true);
    }

    private function registerAnalysis(ContainerBuilder $container): void
    {
        $container->register(FinderFileDiscovery::class);
        $container->setAlias(FileDiscoveryInterface::class, FinderFileDiscovery::class);

        $container->register(InMemoryMetricRepository::class);
        $container->setAlias(MetricRepositoryInterface::class, InMemoryMetricRepository::class);

        // RuleExecutor will have rules injected by compiler pass
        $container->register(RuleExecutor::class)
            ->setArguments([
                '$rules' => [], // Will be set by RuleCompilerPass
                '$configurationProvider' => new Reference(ConfigurationProviderInterface::class),
            ]);
        $container->setAlias(RuleExecutorInterface::class, RuleExecutor::class);

        // Analyzer uses RuleExecutor and ConfigurationProvider
        $container->register(Analyzer::class)
            ->setArguments([
                '$fileDiscovery' => new Reference(FileDiscoveryInterface::class),
                '$fileParser' => new Reference(FileParserInterface::class),
                '$namespaceDetector' => new Reference(NamespaceDetectorInterface::class),
                '$compositeCollector' => new Reference(CompositeCollector::class),
                '$ruleExecutor' => new Reference(RuleExecutorInterface::class),
                '$configurationProvider' => new Reference(ConfigurationProviderInterface::class),
            ])
            ->setPublic(true);

        $container->setAlias(AnalyzerInterface::class, Analyzer::class);
    }

    private function registerFormatters(ContainerBuilder $container): void
    {
        $container->register(TextFormatter::class)
            ->addTag(FormatterCompilerPass::TAG);

        // FormatterRegistry will be populated by compiler pass
        $container->register(FormatterRegistry::class)
            ->setArguments([[]]);

        $container->setAlias(FormatterRegistryInterface::class, FormatterRegistry::class)
            ->setPublic(true);
    }

    private function registerCli(ContainerBuilder $container): void
    {
        // ConfigLoader
        $container->register(YamlConfigLoader::class);
        $container->setAlias(ConfigLoaderInterface::class, YamlConfigLoader::class);

        // AnalyzeCommand with all dependencies injected
        $container->register(AnalyzeCommand::class)
            ->setArguments([
                new Reference(RuleRegistryInterface::class),
                new Reference(ConfigLoaderInterface::class),
                new Reference(AnalyzerInterface::class),
                new Reference(FormatterRegistryInterface::class),
                new Reference(CacheFactory::class),
                new Reference(ConfigurationProviderInterface::class),
                new Reference(RuleOptionsFactory::class),
            ])
            ->setPublic(true);
    }
}
