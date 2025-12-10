<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration\Pipeline;

/**
 * Один слой конфигурации от конкретного источника.
 * Содержит только те значения, которые определены на этом слое.
 */
final readonly class ConfigurationLayer
{
    /**
     * @param string $source Источник: "defaults", "composer.json", ".aimd.yaml", "cli"
     * @param array<string, mixed> $values Sparse config values
     */
    public function __construct(
        public string $source,
        public array $values,
    ) {}
}
