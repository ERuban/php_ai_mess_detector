<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\DependencyInjection\CompilerPass;

use AiMessDetector\Analysis\Analyzer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Collects all services tagged with 'aimd.global_collector'
 * and injects them into Analyzer.
 */
final class GlobalCollectorCompilerPass implements CompilerPassInterface
{
    public const string TAG = 'aimd.global_collector';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(Analyzer::class)) {
            return;
        }

        $definition = $container->getDefinition(Analyzer::class);

        // Collect global collectors
        $collectors = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $collectors[] = new Reference($id);
        }

        // Set as 7th argument ($globalCollectors)
        $definition->setArgument('$globalCollectors', $collectors);
    }
}
