<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Console\Command;

use AiMessDetector\Analysis\AnalyzerInterface;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationProviderInterface;
use AiMessDetector\Configuration\Exception\ConfigLoadException;
use AiMessDetector\Configuration\Loader\ConfigLoaderInterface;
use AiMessDetector\Configuration\RuleOptionsFactory;
use AiMessDetector\Configuration\RuleOptionsParserFactory;
use AiMessDetector\Infrastructure\Cache\CacheFactory;
use AiMessDetector\Infrastructure\Console\CliOptionsParser;
use AiMessDetector\Infrastructure\Rule\Exception\ConflictingCliAliasException;
use AiMessDetector\Infrastructure\Rule\RuleRegistryInterface;
use AiMessDetector\Reporting\Formatter\FormatterRegistryInterface;
use AiMessDetector\Reporting\ReportBuilder;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(
    name: 'analyze',
    description: 'Analyze PHP code for complexity and structural issues',
)]
final class AnalyzeCommand extends Command
{
    public function __construct(
        private readonly RuleRegistryInterface $ruleRegistry,
        private readonly ConfigLoaderInterface $configLoader,
        private readonly AnalyzerInterface $analyzer,
        private readonly FormatterRegistryInterface $formatterRegistry,
        private readonly CacheFactory $cacheFactory,
        private readonly ConfigurationProviderInterface $configurationProvider,
        private readonly RuleOptionsFactory $ruleOptionsFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'paths',
                InputArgument::REQUIRED | InputArgument::IS_ARRAY,
                'Paths to analyze',
            )
            ->addOption(
                'config',
                'c',
                InputOption::VALUE_REQUIRED,
                'Path to configuration file',
            )
            ->addOption(
                'format',
                'f',
                InputOption::VALUE_REQUIRED,
                'Output format (text)',
                AnalysisConfiguration::DEFAULT_FORMAT,
            )
            ->addOption(
                'no-cache',
                null,
                InputOption::VALUE_NONE,
                'Disable caching',
            )
            ->addOption(
                'cache-dir',
                null,
                InputOption::VALUE_REQUIRED,
                'Cache directory',
                AnalysisConfiguration::DEFAULT_CACHE_DIR,
            )
            ->addOption(
                'clear-cache',
                null,
                InputOption::VALUE_NONE,
                'Clear cache before analysis',
            );

        // Dynamic rule options from registry
        foreach ($this->ruleRegistry->getAllCliAliases() as $alias => $info) {
            $this->addOption(
                $alias,
                null,
                InputOption::VALUE_REQUIRED,
                \sprintf('[%s] %s', $info['rule'], $info['option']),
            );
        }

        // Generic rule options
        $this
            ->addOption(
                'disable-rule',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Disable a rule or level (e.g., complexity, complexity.class)',
            )
            ->addOption(
                'only-rule',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Run only specified rules or levels (e.g., complexity, complexity.method)',
            )
            ->addOption(
                'rule-opt',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Rule-specific option (format: rule-name:option=value)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            return $this->doExecute($input, $output);
        } catch (ConflictingCliAliasException $e) {
            $output->writeln(\sprintf(
                '<error>CLI alias conflict: "%s" is used by both "%s" and "%s" rules</error>',
                $e->alias,
                $e->firstRule,
                $e->secondRule,
            ));

            return self::FAILURE;
        } catch (ConfigLoadException $e) {
            $output->writeln(\sprintf(
                '<error>Configuration error: %s</error>',
                $e->getMessage(),
            ));

            return self::FAILURE;
        } catch (InvalidArgumentException $e) {
            $output->writeln(\sprintf('<error>%s</error>', $e->getMessage()));

            return self::FAILURE;
        } catch (Throwable $e) {
            $output->writeln(\sprintf(
                '<error>Unexpected error: %s</error>',
                $e->getMessage(),
            ));

            if ($output->isVerbose()) {
                $output->writeln('');
                $output->writeln('<comment>Stack trace:</comment>');
                $output->writeln($e->getTraceAsString());
            }

            return self::FAILURE;
        }
    }

    /**
     * Executes the analysis.
     *
     * Separated from execute() to keep error handling at the top level.
     */
    private function doExecute(InputInterface $input, OutputInterface $output): int
    {
        // Create RuleOptionsParser with aliases from registry (uses reflection, no instantiation)
        $ruleOptionsParserFactory = new RuleOptionsParserFactory();
        $ruleOptionsParser = $ruleOptionsParserFactory->createFromClasses($this->ruleRegistry->getClasses());
        $cliParser = new CliOptionsParser($ruleOptionsParser);

        // Load base configuration from file if specified
        $config = $this->loadConfiguration($input);

        // Merge CLI overrides
        $configOverrides = $cliParser->parseConfigOverrides($input);
        if ($configOverrides !== []) {
            $config = $config->merge($configOverrides);
        }

        // Parse rule options from CLI
        $ruleOptions = $cliParser->parseRuleOptions($input);

        // Configure runtime providers BEFORE rules are instantiated
        // (Rules are lazy and will be created on first access with these options)
        $this->configureRuntime($config, $ruleOptions);

        // Clear cache if requested
        if ($input->getOption('clear-cache')) {
            $cache = $this->cacheFactory->create();
            $cache->clear();
            $output->writeln('<info>Cache cleared.</info>');
        }

        // Get paths
        /** @var list<string> $paths */
        $paths = $input->getArgument('paths');

        // Run analysis (rules are instantiated here with configured options)
        $result = $this->analyzer->analyze($paths);

        // Format output
        /** @var string $format */
        $format = $input->getOption('format') ?? AnalysisConfiguration::DEFAULT_FORMAT;
        $formatter = $this->formatterRegistry->get($format);

        // Build and output report
        $report = ReportBuilder::create()
            ->addViolations($result->violations)
            ->filesAnalyzed($result->filesAnalyzed)
            ->filesSkipped($result->filesSkipped)
            ->duration($result->duration)
            ->build();
        $output->write($formatter->format($report));

        return $result->getExitCode();
    }

    /**
     * Configure runtime providers with merged configuration.
     *
     * This must be called BEFORE rules are accessed (they are lazy-loaded).
     *
     * @param array<string, array<string, mixed>> $ruleOptions
     */
    private function configureRuntime(AnalysisConfiguration $config, array $ruleOptions): void
    {
        // Update ConfigurationHolder with merged config
        $this->configurationProvider->setConfiguration($config);
        $this->configurationProvider->setRuleOptions($ruleOptions);

        // Update RuleOptionsFactory with CLI options
        foreach ($ruleOptions as $ruleName => $options) {
            $this->ruleOptionsFactory->setCliOptions($ruleName, $options);
        }
    }

    private function loadConfiguration(InputInterface $input): AnalysisConfiguration
    {
        $configPath = $input->getOption('config');

        if ($configPath !== null) {
            $configData = $this->configLoader->load($configPath);

            return AnalysisConfiguration::fromArray($configData);
        }

        // Try default config file locations
        $defaultPaths = ['aimd.yaml', 'aimd.yml', '.aimd.yaml', '.aimd.yml'];

        foreach ($defaultPaths as $path) {
            if (file_exists($path)) {
                $configData = $this->configLoader->load($path);

                return AnalysisConfiguration::fromArray($configData);
            }
        }

        return new AnalysisConfiguration();
    }
}
