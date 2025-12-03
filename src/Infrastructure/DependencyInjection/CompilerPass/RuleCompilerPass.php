<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\DependencyInjection\CompilerPass;

use AiMessDetector\Analysis\Analyzer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Collects all services tagged with 'aimd.rule' and injects them into Analyzer.
 */
final class RuleCompilerPass implements CompilerPassInterface
{
    public const string TAG = 'aimd.rule';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(Analyzer::class)) {
            return;
        }

        $definition = $container->getDefinition(Analyzer::class);
        $rules = [];

        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $rules[] = new Reference($id);
        }

        $definition->setArgument('$rules', $rules);
    }
}
