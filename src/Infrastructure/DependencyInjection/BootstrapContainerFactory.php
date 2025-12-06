<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\DependencyInjection;

use AiMessDetector\Configuration\Loader\ConfigLoaderInterface;
use AiMessDetector\Configuration\Loader\YamlConfigLoader;
use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Infrastructure\Console\Command\AnalyzeCommand;
use AiMessDetector\Infrastructure\Rule\RuleRegistry;
use AiMessDetector\Infrastructure\Rule\RuleRegistryInterface;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityOptions;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityRule;
use AiMessDetector\Rules\Size\NamespaceSizeOptions;
use AiMessDetector\Rules\Size\NamespaceSizeRule;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Creates bootstrap container for CLI infrastructure.
 *
 * This lightweight container provides:
 * - RuleRegistry with all available rules (for CLI option discovery)
 * - ConfigLoader for reading configuration files
 * - AnalyzeCommand with injected dependencies
 *
 * The bootstrap container is created before CLI parsing, allowing dynamic
 * registration of rule-specific CLI options based on RuleInterface::getCliAliases().
 */
final class BootstrapContainerFactory
{
    private const TAG_RULE = 'aimd.rule';

    public function create(): ContainerBuilder
    {
        $container = new ContainerBuilder();

        // Autoconfigure: all RuleInterface implementations get tagged
        $container->registerForAutoconfiguration(RuleInterface::class)
            ->addTag(self::TAG_RULE);

        // Register rules with default options (for metadata only)
        $this->registerRules($container);

        // RuleRegistry collects all tagged rules
        $container->register(RuleRegistry::class)
            ->setArguments([new TaggedIteratorArgument(self::TAG_RULE)]);
        $container->setAlias(RuleRegistryInterface::class, RuleRegistry::class);

        // ConfigLoader
        $container->register(YamlConfigLoader::class);
        $container->setAlias(ConfigLoaderInterface::class, YamlConfigLoader::class);

        // AnalyzeCommand
        $container->register(AnalyzeCommand::class)
            ->setArguments([
                new Reference(RuleRegistryInterface::class),
                new Reference(ConfigLoaderInterface::class),
            ])
            ->setPublic(true);

        $container->compile();

        return $container;
    }

    /**
     * Registers all known rules with default options.
     *
     * Rules are instantiated with default options to extract metadata
     * (name, CLI aliases) without requiring runtime configuration.
     */
    private function registerRules(ContainerBuilder $container): void
    {
        // CyclomaticComplexityRule
        $container->register(CyclomaticComplexityRule::class)
            ->setArguments([CyclomaticComplexityOptions::fromArray([])])
            ->addTag(self::TAG_RULE);

        // NamespaceSizeRule
        $container->register(NamespaceSizeRule::class)
            ->setArguments([NamespaceSizeOptions::fromArray([])])
            ->addTag(self::TAG_RULE);
    }
}
