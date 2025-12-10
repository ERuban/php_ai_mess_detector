<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration\Pipeline;

use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\PathsConfiguration;

/**
 * Полностью разрешённая конфигурация после прохождения pipeline.
 */
final readonly class ResolvedConfiguration
{
    /**
     * @param array<string, mixed> $ruleOptions
     */
    public function __construct(
        public PathsConfiguration $paths,
        public AnalysisConfiguration $analysis,
        public array $ruleOptions,
    ) {}
}
