<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\DependencyInjection\CompilerPass;

use AiMessDetector\Analysis\Aggregation\GlobalCollectorRunner;
use AiMessDetector\Analysis\Analyzer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Collects all services tagged with 'aimd.global_collector'
 * and injects them into GlobalCollectorRunner and Analyzer (for backward compatibility).
 */
final class GlobalCollectorCompilerPass implements CompilerPassInterface
{
    public const string TAG = 'aimd.global_collector';

    public function process(ContainerBuilder $container): void
    {
        // Collect global collectors
        $collectors = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $collectors[] = new Reference($id);
        }

        // Inject into GlobalCollectorRunner (new architecture)
        if ($container->hasDefinition(GlobalCollectorRunner::class)) {
            $definition = $container->getDefinition(GlobalCollectorRunner::class);
            $definition->setArgument('$collectors', $collectors);
        }

        // Inject into Analyzer (backward compatibility)
        if ($container->hasDefinition(Analyzer::class)) {
            $definition = $container->getDefinition(Analyzer::class);
            $definition->setArgument('$globalCollectors', $collectors);
        }
    }
}
