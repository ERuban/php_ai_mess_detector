<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Console\Command;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\Loader\ConfigLoaderInterface;
use AiMessDetector\Configuration\RuleOptionsParser;
use AiMessDetector\Configuration\RuleOptionsParserFactory;
use AiMessDetector\Infrastructure\Cache\CacheInterface;
use AiMessDetector\Infrastructure\Console\CliOptionsParser;
use AiMessDetector\Infrastructure\DependencyInjection\ContainerFactory;
use AiMessDetector\Reporting\Formatter\FormatterRegistryInterface;
use AiMessDetector\Reporting\ReportBuilder;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityRule;
use AiMessDetector\Rules\Size\NamespaceSizeRule;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'analyze',
    description: 'Analyze PHP code for complexity and structural issues',
)]
final class AnalyzeCommand extends Command
{
    public function __construct(
        private readonly ?ConfigLoaderInterface $configLoader = null,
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
                'Output format (text, json, checkstyle)',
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
            )
            ->addOption(
                'cc-warning',
                null,
                InputOption::VALUE_REQUIRED,
                'Cyclomatic complexity warning threshold',
            )
            ->addOption(
                'cc-error',
                null,
                InputOption::VALUE_REQUIRED,
                'Cyclomatic complexity error threshold',
            )
            ->addOption(
                'ns-warning',
                null,
                InputOption::VALUE_REQUIRED,
                'Namespace size warning threshold',
            )
            ->addOption(
                'ns-error',
                null,
                InputOption::VALUE_REQUIRED,
                'Namespace size error threshold',
            )
            ->addOption(
                'disable-rule',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Disable a rule',
            )
            ->addOption(
                'only-rule',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Run only specified rules',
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
        // Create RuleOptionsParser with aliases from known rules
        $ruleOptionsParserFactory = new RuleOptionsParserFactory();
        $ruleOptionsParser = $ruleOptionsParserFactory->createFromClasses([
            CyclomaticComplexityRule::class,
            NamespaceSizeRule::class,
        ]);
        $cliParser = new CliOptionsParser($ruleOptionsParser);

        // Load base configuration from file if specified
        $config = $this->loadConfiguration($input);

        // Merge CLI overrides
        $configOverrides = $cliParser->parseConfigOverrides($input);
        if ($configOverrides !== []) {
            $config = $config->merge($configOverrides);
        }

        // Parse rule options
        $ruleOptions = $cliParser->parseRuleOptions($input);

        // Build container
        $containerFactory = new ContainerFactory();
        $container = $containerFactory->create($config, $ruleOptions);

        // Clear cache if requested
        if ($input->getOption('clear-cache')) {
            /** @var CacheInterface $cache */
            $cache = $container->get(CacheInterface::class);
            $cache->clear();
            $output->writeln('<info>Cache cleared.</info>');
        }

        // Get paths
        /** @var list<string> $paths */
        $paths = $input->getArgument('paths');

        // Run analysis
        /** @var Analyzer $analyzer */
        $analyzer = $container->get(Analyzer::class);
        $result = $analyzer->analyze($paths);

        // Format output
        /** @var FormatterRegistryInterface $formatterRegistry */
        $formatterRegistry = $container->get(FormatterRegistryInterface::class);

        /** @var string $format */
        $format = $input->getOption('format') ?? AnalysisConfiguration::DEFAULT_FORMAT;
        $formatter = $formatterRegistry->get($format);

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

    private function loadConfiguration(InputInterface $input): AnalysisConfiguration
    {
        $configPath = $input->getOption('config');

        if ($configPath !== null && $this->configLoader !== null) {
            $configData = $this->configLoader->load($configPath);

            return AnalysisConfiguration::fromArray($configData);
        }

        // Try default config file locations
        $defaultPaths = ['aimd.yaml', 'aimd.yml', '.aimd.yaml', '.aimd.yml'];

        if ($this->configLoader !== null) {
            foreach ($defaultPaths as $path) {
                if (file_exists($path)) {
                    $configData = $this->configLoader->load($path);

                    return AnalysisConfiguration::fromArray($configData);
                }
            }
        }

        return new AnalysisConfiguration();
    }
}
