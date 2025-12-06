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
use AiMessDetector\Configuration\RuleOptionsFactory;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use AiMessDetector\Core\Namespace_\NamespaceDetectorInterface;
use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Infrastructure\Ast\CachedFileParser;
use AiMessDetector\Infrastructure\Ast\FileParserFactory;
use AiMessDetector\Infrastructure\Ast\PhpFileParser;
use AiMessDetector\Infrastructure\Cache\CacheInterface;
use AiMessDetector\Infrastructure\Cache\CacheKeyGenerator;
use AiMessDetector\Infrastructure\Cache\FileCache;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\CollectorCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\FormatterCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\RuleCompilerPass;
use AiMessDetector\Infrastructure\Rule\RuleRegistryInterface;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use AiMessDetector\Reporting\Formatter\FormatterRegistry;
use AiMessDetector\Reporting\Formatter\FormatterRegistryInterface;
use AiMessDetector\Reporting\Formatter\TextFormatter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Factory for creating the analysis DI container.
 *
 * This container is created at runtime with configuration from CLI options.
 * Rules are registered dynamically based on RuleRegistry.
 */
final class ContainerFactory
{
    public function __construct(
        private readonly RuleRegistryInterface $ruleRegistry,
    ) {}

    /**
     * Create a fully configured container.
     *
     * @param array<string, mixed> $ruleOptions
     */
    public function create(
        AnalysisConfiguration $config,
        array $ruleOptions = [],
    ): ContainerBuilder {
        $container = new ContainerBuilder();

        // Register configuration provider (runtime-configurable)
        $this->registerConfigurationProvider($container, $config, $ruleOptions);

        // Register rule options factory with CLI options
        $ruleOptionsFactory = new RuleOptionsFactory();
        foreach ($ruleOptions as $ruleName => $options) {
            $ruleOptionsFactory->setCliOptions($ruleName, $options);
        }
        $container->register(RuleOptionsFactory::class)
            ->setSynthetic(true);
        $container->set(RuleOptionsFactory::class, $ruleOptionsFactory);

        // Register cache infrastructure
        $this->registerCache($container, $config);

        // Register parser infrastructure
        $this->registerParsers($container);

        // Register namespace detection
        $this->registerNamespaceDetection($container, $config);

        // Register collectors
        $this->registerCollectors($container);

        // Register analysis components
        $this->registerAnalysis($container);

        // Register rules dynamically from registry
        $this->registerRules($container);

        // Register formatters
        $this->registerFormatters($container);

        // Add compiler passes
        $container->addCompilerPass(new CollectorCompilerPass());
        $container->addCompilerPass(new RuleCompilerPass());
        $container->addCompilerPass(new FormatterCompilerPass());

        // Compile container
        $container->compile();

        return $container;
    }

    /**
     * @param array<string, mixed> $ruleOptions
     */
    private function registerConfigurationProvider(
        ContainerBuilder $container,
        AnalysisConfiguration $config,
        array $ruleOptions,
    ): void {
        // Register AnalysisConfiguration (needed by FileParserFactory)
        $container->register(AnalysisConfiguration::class)
            ->setSynthetic(true);
        $container->set(AnalysisConfiguration::class, $config);

        // Create and configure the provider
        $configProvider = new ConfigurationProvider();
        $configProvider->setConfiguration($config);
        $configProvider->setRuleOptions($ruleOptions);

        // Register interface directly with pre-configured instance
        // (Using interface as service ID for cleaner DI)
        $container->register(ConfigurationProviderInterface::class)
            ->setSynthetic(true)
            ->setPublic(true);
        $container->set(ConfigurationProviderInterface::class, $configProvider);
    }

    private function registerCache(ContainerBuilder $container, AnalysisConfiguration $config): void
    {
        $container->register(CacheKeyGenerator::class);

        $container->register(FileCache::class)
            ->setArguments([$config->cacheDir]);

        $container->setAlias(CacheInterface::class, FileCache::class)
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
                new Reference(AnalysisConfiguration::class),
            ]);

        // Register FileParserInterface using factory
        $container->register(FileParserInterface::class)
            ->setFactory([new Reference(FileParserFactory::class), 'create']);
    }

    private function registerNamespaceDetection(ContainerBuilder $container, AnalysisConfiguration $config): void
    {
        $container->register(TokenizerNamespaceDetector::class);

        $composerPath = $config->composerJsonPath ?? 'composer.json';
        $container->register(Psr4NamespaceDetector::class)
            ->setArguments([$composerPath]);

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

    /**
     * Registers rules dynamically from the registry.
     */
    private function registerRules(ContainerBuilder $container): void
    {
        foreach ($this->ruleRegistry->getAll() as $rule) {
            $this->registerRule($container, $rule);
        }
    }

    private function registerRule(ContainerBuilder $container, RuleInterface $rule): void
    {
        $ruleClass = $rule::class;
        $ruleName = $rule->getName();
        $optionsClass = $rule::getOptionsClass();

        // Normalize rule name for service ID (replace dashes with underscores)
        $serviceIdSuffix = str_replace('-', '_', $ruleName);
        $optionsServiceId = 'aimd.rule.' . $serviceIdSuffix . '.options';

        // Register options with factory
        $container->register($optionsServiceId, $optionsClass)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([$ruleName, $optionsClass]);

        // Register rule with options
        $container->register($ruleClass)
            ->setArguments([new Reference($optionsServiceId)])
            ->addTag(RuleCompilerPass::TAG);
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
}
