<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\DependencyInjection;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Analysis\AnalyzerInterface;
use AiMessDetector\Analysis\Collector\CompositeCollector;
use AiMessDetector\Analysis\Dependency\DependencyCollector;
use AiMessDetector\Analysis\Dependency\DependencyGraphBuilder;
use AiMessDetector\Analysis\Discovery\FileDiscoveryInterface;
use AiMessDetector\Analysis\Discovery\FinderFileDiscovery;
use AiMessDetector\Analysis\Namespace_\ChainNamespaceDetector;
use AiMessDetector\Analysis\Namespace_\Psr4NamespaceDetector;
use AiMessDetector\Analysis\Namespace_\TokenizerNamespaceDetector;
use AiMessDetector\Analysis\Parallel\ParallelCollector;
use AiMessDetector\Analysis\Parallel\Strategy\ParallelStrategyInterface;
use AiMessDetector\Analysis\Parallel\Strategy\PcntlForkStrategy;
use AiMessDetector\Analysis\Parallel\Strategy\SequentialStrategy;
use AiMessDetector\Analysis\Parallel\Strategy\StrategySelector;
use AiMessDetector\Analysis\Parallel\WorkerCountDetector;
use AiMessDetector\Analysis\Repository\InMemoryMetricRepository;
use AiMessDetector\Analysis\RuleExecutor;
use AiMessDetector\Analysis\RuleExecutorInterface;
use AiMessDetector\Baseline\BaselineGenerator;
use AiMessDetector\Baseline\BaselineLoader;
use AiMessDetector\Baseline\BaselineWriter;
use AiMessDetector\Baseline\Suppression\SuppressionFilter;
use AiMessDetector\Baseline\ViolationHasher;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationHolder;
use AiMessDetector\Configuration\ConfigurationProviderInterface;
use AiMessDetector\Configuration\Loader\ConfigLoaderInterface;
use AiMessDetector\Configuration\Loader\YamlConfigLoader;
use AiMessDetector\Configuration\RuleOptionsFactory;
use AiMessDetector\Core\Ast\FileParserInterface;
use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use AiMessDetector\Core\Metric\DerivedCollectorInterface;
use AiMessDetector\Core\Metric\GlobalContextCollectorInterface;
use AiMessDetector\Core\Metric\MetricCollectorInterface;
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
use AiMessDetector\Infrastructure\Console\Command\BaselineCleanupCommand;
use AiMessDetector\Infrastructure\Console\Command\GraphExportCommand;
use AiMessDetector\Infrastructure\Console\Command\HookInstallCommand;
use AiMessDetector\Infrastructure\Console\Command\HookStatusCommand;
use AiMessDetector\Infrastructure\Console\Command\HookUninstallCommand;
use AiMessDetector\Infrastructure\Console\Progress\DelegatingProgressReporter;
use AiMessDetector\Infrastructure\Console\Progress\ProgressReporterHolder;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\CollectorCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\FormatterCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\GlobalCollectorCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\RuleCompilerPass;
use AiMessDetector\Infrastructure\DependencyInjection\CompilerPass\RuleRegistryCompilerPass;
use AiMessDetector\Infrastructure\Logging\DelegatingLogger;
use AiMessDetector\Infrastructure\Logging\LoggerFactory;
use AiMessDetector\Infrastructure\Logging\LoggerHolder;
use AiMessDetector\Infrastructure\Rule\RuleRegistry;
use AiMessDetector\Infrastructure\Rule\RuleRegistryInterface;
use AiMessDetector\Reporting\Formatter\FormatterInterface;
use AiMessDetector\Reporting\Formatter\FormatterRegistry;
use AiMessDetector\Reporting\Formatter\FormatterRegistryInterface;
use AiMessDetector\Rules\Architecture\CircularDependencyOptions;
use AiMessDetector\Rules\Architecture\CircularDependencyRule;
use AiMessDetector\Rules\Complexity\CognitiveComplexityOptions;
use AiMessDetector\Rules\Complexity\CognitiveComplexityRule;
use AiMessDetector\Rules\Complexity\ComplexityOptions;
use AiMessDetector\Rules\Complexity\ComplexityRule;
use AiMessDetector\Rules\Complexity\NpathComplexityOptions;
use AiMessDetector\Rules\Complexity\NpathComplexityRule;
use AiMessDetector\Rules\Coupling\CouplingOptions;
use AiMessDetector\Rules\Coupling\CouplingRule;
use AiMessDetector\Rules\Coupling\DistanceOptions;
use AiMessDetector\Rules\Coupling\DistanceRule;
use AiMessDetector\Rules\Maintainability\MaintainabilityOptions;
use AiMessDetector\Rules\Maintainability\MaintainabilityRule;
use AiMessDetector\Rules\Size\PropertyCountOptions;
use AiMessDetector\Rules\Size\PropertyCountRule;
use AiMessDetector\Rules\Size\SizeOptions;
use AiMessDetector\Rules\Size\SizeRule;
use AiMessDetector\Rules\Structure\InheritanceOptions;
use AiMessDetector\Rules\Structure\InheritanceRule;
use AiMessDetector\Rules\Structure\LcomOptions;
use AiMessDetector\Rules\Structure\LcomRule;
use AiMessDetector\Rules\Structure\NocOptions;
use AiMessDetector\Rules\Structure\NocRule;
use AiMessDetector\Rules\Structure\WmcOptions;
use AiMessDetector\Rules\Structure\WmcRule;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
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

        // Autoconfigure: all collector interfaces get auto-tagged
        $container->registerForAutoconfiguration(MetricCollectorInterface::class)
            ->addTag(CollectorCompilerPass::TAG);

        $container->registerForAutoconfiguration(DerivedCollectorInterface::class)
            ->addTag(CollectorCompilerPass::TAG_DERIVED);

        $container->registerForAutoconfiguration(GlobalContextCollectorInterface::class)
            ->addTag(GlobalCollectorCompilerPass::TAG);

        // Autoconfigure: all formatters get auto-tagged
        $container->registerForAutoconfiguration(FormatterInterface::class)
            ->addTag(FormatterCompilerPass::TAG);

        // Register configuration provider (runtime-configurable)
        $this->registerConfigurationHolder($container);

        // Register logging infrastructure (runtime-configurable)
        $this->registerLogging($container);

        // Register progress reporting (runtime-configurable)
        $this->registerProgress($container);

        // Register cache infrastructure
        $this->registerCache($container);

        // Register parser infrastructure
        $this->registerParsers($container);

        // Register namespace detection
        $this->registerNamespaceDetection($container);

        // Register collectors
        $this->registerCollectors($container);

        // Register parallel collection infrastructure
        $this->registerParallel($container);

        // Register rules statically
        $this->registerRules($container);

        // Register rule registry (collects rule classes via compiler pass)
        $this->registerRuleRegistry($container);

        // Register analysis components
        $this->registerAnalysis($container);

        // Register formatters
        $this->registerFormatters($container);

        // Register baseline components
        $this->registerBaseline($container);

        // Register CLI infrastructure
        $this->registerCli($container);

        // Add compiler passes
        $container->addCompilerPass(new CollectorCompilerPass());
        $container->addCompilerPass(new GlobalCollectorCompilerPass());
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
    private function registerConfigurationHolder(ContainerBuilder $container): void
    {
        // RuleOptionsFactory - mutable, can be configured with CLI options at runtime
        $container->register(RuleOptionsFactory::class)
            ->setSynthetic(true)
            ->setPublic(true);
        $container->set(RuleOptionsFactory::class, new RuleOptionsFactory());

        // ConfigurationHolder - mutable, configured at runtime with merged config
        $configProvider = new ConfigurationHolder();
        $configProvider->setConfiguration(new AnalysisConfiguration());

        $container->register(ConfigurationProviderInterface::class)
            ->setSynthetic(true)
            ->setPublic(true);
        $container->set(ConfigurationProviderInterface::class, $configProvider);
    }

    /**
     * Registers logging infrastructure.
     *
     * LoggerHolder is a mutable singleton that holds the current logger.
     * It's initialized with NullLogger and can be reconfigured at runtime
     * in AnalyzeCommand based on CLI options (-v, --log-file, etc.).
     *
     * DelegatingLogger proxies all log calls to LoggerHolder::getLogger(),
     * allowing runtime logger configuration while services are created at compile time.
     */
    private function registerLogging(ContainerBuilder $container): void
    {
        // LoggerFactory for creating loggers
        $container->register(LoggerFactory::class)
            ->setPublic(true);

        // LoggerHolder - mutable, holds current logger
        $container->register(LoggerHolder::class)
            ->setSynthetic(true)
            ->setPublic(true);
        $container->set(LoggerHolder::class, new LoggerHolder());

        // DelegatingLogger - proxies to LoggerHolder
        $container->register(DelegatingLogger::class)
            ->setArguments([new Reference(LoggerHolder::class)]);
    }

    /**
     * Registers progress reporting infrastructure.
     *
     * ProgressReporterHolder is a mutable singleton that holds the current progress reporter.
     * It's initialized with NullProgressReporter and can be reconfigured at runtime
     * in AnalyzeCommand based on CLI options (--no-progress, -q, TTY detection).
     *
     * DelegatingProgressReporter proxies all progress calls to ProgressReporterHolder::getReporter(),
     * allowing runtime progress reporter configuration while services are created at compile time.
     */
    private function registerProgress(ContainerBuilder $container): void
    {
        // ProgressReporterHolder - mutable, holds current progress reporter
        $container->register(ProgressReporterHolder::class)
            ->setSynthetic(true)
            ->setPublic(true);
        $container->set(ProgressReporterHolder::class, new ProgressReporterHolder());

        // DelegatingProgressReporter - proxies to ProgressReporterHolder
        $container->register(DelegatingProgressReporter::class)
            ->setArguments([new Reference(ProgressReporterHolder::class)]);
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
        $container->register(PhpFileParser::class)
            ->setArguments([
                '$parser' => null,
                '$logger' => new Reference(DelegatingLogger::class),
            ]);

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
        $srcDir = \dirname(__DIR__, 2); // src/
        $loader = new PhpFileLoader($container, new FileLocator($srcDir));

        // Auto-register all metric collectors from src/Metrics/*
        // Classes implementing MetricCollectorInterface, DerivedCollectorInterface,
        // or GlobalContextCollectorInterface will be auto-tagged via registerForAutoconfiguration
        $prototype = (new Definition())->setAutoconfigured(true);
        $loader->registerClasses(
            $prototype,
            'AiMessDetector\\Metrics\\',
            $srcDir . '/Metrics/*',
            $srcDir . '/Metrics/{Abstract*.php,*Interface.php,*Visitor.php,*ClassData.php,*Metrics.php,*Calculator.php}',
        );

        // Auto-register global context collectors from src/Metrics/Coupling/*
        // (These implement GlobalContextCollectorInterface and are auto-tagged)

        // CompositeCollector will be populated by compiler pass
        $container->register(CompositeCollector::class)
            ->setArguments([[], []]);

        // Dependency collector for coupling analysis
        $container->register(DependencyCollector::class);
        $container->setAlias(DependencyCollectorInterface::class, DependencyCollector::class);
    }

    private function registerParallel(ContainerBuilder $container): void
    {
        // WorkerCountDetector for auto-detecting CPU cores
        $container->register(WorkerCountDetector::class);

        // PcntlForkStrategy for Unix systems
        $container->register(PcntlForkStrategy::class);

        // SequentialStrategy as fallback
        $container->register(SequentialStrategy::class);

        // StrategySelector chooses best available strategy
        $container->register(StrategySelector::class)
            ->setArguments([
                new Reference(PcntlForkStrategy::class),
                new Reference(SequentialStrategy::class),
            ]);

        // ParallelStrategyInterface uses selector factory
        $container->register(ParallelStrategyInterface::class)
            ->setFactory([new Reference(StrategySelector::class), 'select']);

        // ParallelCollector is optional and will be null if workers=0
        // Workers count will be determined at runtime from CLI options or config
        // For now, register it as null and it will be set via factory if needed
        $container->register(ParallelCollector::class)
            ->setArguments([
                new Reference(CompositeCollector::class),
                new Reference(FileParserInterface::class),
                new Reference(ParallelStrategyInterface::class),
                4, // Default workers - will be overridden from config/CLI
            ]);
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
        // ComplexityRule (hierarchical: method + class levels)
        $container->register('aimd.rule.complexity.options', ComplexityOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([ComplexityRule::NAME, ComplexityOptions::class])
            ->setLazy(true);

        $container->register(ComplexityRule::class)
            ->setArguments([new Reference('aimd.rule.complexity.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // CognitiveComplexityRule (hierarchical: method + class levels)
        $container->register('aimd.rule.cognitive.options', CognitiveComplexityOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([CognitiveComplexityRule::NAME, CognitiveComplexityOptions::class])
            ->setLazy(true);

        $container->register(CognitiveComplexityRule::class)
            ->setArguments([new Reference('aimd.rule.cognitive.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // NpathComplexityRule (hierarchical: method + class levels)
        $container->register('aimd.rule.npath.options', NpathComplexityOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([NpathComplexityRule::NAME, NpathComplexityOptions::class])
            ->setLazy(true);

        $container->register(NpathComplexityRule::class)
            ->setArguments([new Reference('aimd.rule.npath.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // SizeRule (hierarchical: class + namespace levels)
        $container->register('aimd.rule.size.options', SizeOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([SizeRule::NAME, SizeOptions::class])
            ->setLazy(true);

        $container->register(SizeRule::class)
            ->setArguments([new Reference('aimd.rule.size.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // MaintainabilityRule (method level)
        $container->register('aimd.rule.maintainability.options', MaintainabilityOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([MaintainabilityRule::NAME, MaintainabilityOptions::class])
            ->setLazy(true);

        $container->register(MaintainabilityRule::class)
            ->setArguments([new Reference('aimd.rule.maintainability.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // LcomRule (class level)
        $container->register('aimd.rule.lcom.options', LcomOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([LcomRule::NAME, LcomOptions::class])
            ->setLazy(true);

        $container->register(LcomRule::class)
            ->setArguments([new Reference('aimd.rule.lcom.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // InheritanceRule (class level)
        $container->register('aimd.rule.inheritance.options', InheritanceOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([InheritanceRule::NAME, InheritanceOptions::class])
            ->setLazy(true);

        $container->register(InheritanceRule::class)
            ->setArguments([new Reference('aimd.rule.inheritance.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // WmcRule (class level)
        $container->register('aimd.rule.wmc.options', WmcOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([WmcRule::NAME, WmcOptions::class])
            ->setLazy(true);

        $container->register(WmcRule::class)
            ->setArguments([new Reference('aimd.rule.wmc.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // PropertyCountRule (class level)
        $container->register('aimd.rule.propertyCount.options', PropertyCountOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([PropertyCountRule::NAME, PropertyCountOptions::class])
            ->setLazy(true);

        $container->register(PropertyCountRule::class)
            ->setArguments([new Reference('aimd.rule.propertyCount.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // NocRule (class level - number of children)
        $container->register('aimd.rule.noc.options', NocOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([NocRule::NAME, NocOptions::class])
            ->setLazy(true);

        $container->register(NocRule::class)
            ->setArguments([new Reference('aimd.rule.noc.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // CouplingRule (hierarchical: class + namespace levels)
        $container->register('aimd.rule.coupling.options', CouplingOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([CouplingRule::NAME, CouplingOptions::class])
            ->setLazy(true);

        $container->register(CouplingRule::class)
            ->setArguments([new Reference('aimd.rule.coupling.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // DistanceRule (namespace level - distance from main sequence)
        $container->register('aimd.rule.distance.options', DistanceOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([DistanceRule::NAME, DistanceOptions::class])
            ->setLazy(true);

        $container->register(DistanceRule::class)
            ->setArguments([new Reference('aimd.rule.distance.options')])
            ->addTag(RuleCompilerPass::TAG)
            ->setLazy(true);

        // CircularDependencyRule (architecture level)
        $container->register('aimd.rule.circular.options', CircularDependencyOptions::class)
            ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
            ->setArguments([CircularDependencyRule::NAME, CircularDependencyOptions::class])
            ->setLazy(true);

        $container->register(CircularDependencyRule::class)
            ->setArguments([new Reference('aimd.rule.circular.options')])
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

        // Analyzer uses RuleExecutor and ConfigurationHolder
        // Global collectors will be injected by GlobalCollectorCompilerPass
        $container->register(Analyzer::class)
            ->setArguments([
                '$fileDiscovery' => new Reference(FileDiscoveryInterface::class),
                '$fileParser' => new Reference(FileParserInterface::class),
                '$compositeCollector' => new Reference(CompositeCollector::class),
                '$ruleExecutor' => new Reference(RuleExecutorInterface::class),
                '$configurationProvider' => new Reference(ConfigurationProviderInterface::class),
                '$dependencyCollector' => new Reference(DependencyCollectorInterface::class),
                '$globalCollectors' => [], // Will be set by GlobalCollectorCompilerPass
                '$graphBuilder' => null,
                '$parallelCollector' => new Reference(ParallelCollector::class),
                '$logger' => new Reference(DelegatingLogger::class),
                '$progress' => new Reference(DelegatingProgressReporter::class),
            ])
            ->setPublic(true);

        $container->setAlias(AnalyzerInterface::class, Analyzer::class);
    }

    private function registerFormatters(ContainerBuilder $container): void
    {
        $srcDir = \dirname(__DIR__, 2); // src/
        $loader = new PhpFileLoader($container, new FileLocator($srcDir));

        // Auto-register all formatters from src/Reporting/Formatter/*
        // Classes implementing FormatterInterface will be auto-tagged via registerForAutoconfiguration
        $prototype = (new Definition())->setAutoconfigured(true);
        $loader->registerClasses(
            $prototype,
            'AiMessDetector\\Reporting\\Formatter\\',
            $srcDir . '/Reporting/Formatter/*',
            $srcDir . '/Reporting/Formatter/{*Interface.php,FormatterRegistry.php}',
        );

        // FormatterRegistry will be populated by compiler pass
        $container->register(FormatterRegistry::class)
            ->setArguments([[]]);

        $container->setAlias(FormatterRegistryInterface::class, FormatterRegistry::class)
            ->setPublic(true);
    }

    private function registerBaseline(ContainerBuilder $container): void
    {
        // ViolationHasher - generates stable hashes for violations
        $container->register(ViolationHasher::class);

        // BaselineLoader - loads baseline from JSON file
        $container->register(BaselineLoader::class);

        // BaselineWriter - writes baseline to JSON file
        $container->register(BaselineWriter::class);

        // BaselineGenerator - generates baseline from violations
        $container->register(BaselineGenerator::class)
            ->setArguments([new Reference(ViolationHasher::class)]);

        // SuppressionFilter - filters violations based on @aimd-ignore tags
        $container->register(SuppressionFilter::class);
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
                new Reference(BaselineLoader::class),
                new Reference(BaselineWriter::class),
                new Reference(BaselineGenerator::class),
                new Reference(ViolationHasher::class),
                new Reference(SuppressionFilter::class),
                new Reference(LoggerFactory::class),
                new Reference(LoggerHolder::class),
                new Reference(ProgressReporterHolder::class),
            ])
            ->setPublic(true);

        // BaselineCleanupCommand
        $container->register(BaselineCleanupCommand::class)
            ->setArguments([
                new Reference(BaselineLoader::class),
                new Reference(BaselineWriter::class),
            ])
            ->setPublic(true);

        // HookInstallCommand (no dependencies)
        $container->register(HookInstallCommand::class)
            ->setPublic(true);

        // HookUninstallCommand (no dependencies)
        $container->register(HookUninstallCommand::class)
            ->setPublic(true);

        // HookStatusCommand (no dependencies)
        $container->register(HookStatusCommand::class)
            ->setPublic(true);

        // GraphExportCommand
        $container->register(DependencyGraphBuilder::class);

        $container->register(GraphExportCommand::class)
            ->setArguments([
                new Reference(FileDiscoveryInterface::class),
                new Reference(FileParserInterface::class),
                new Reference(DependencyCollectorInterface::class),
                new Reference(DependencyGraphBuilder::class),
                new Reference(DelegatingLogger::class),
            ])
            ->setPublic(true);
    }
}
