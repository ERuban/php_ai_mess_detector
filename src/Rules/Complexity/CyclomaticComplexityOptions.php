<?php

declare(strict_types=1);

namespace AiMessDetector\Rules\Complexity;

use AiMessDetector\Core\Rule\RuleOptionsInterface;

/**
 * Options for CyclomaticComplexityRule.
 */
final readonly class CyclomaticComplexityOptions implements RuleOptionsInterface
{
    public function __construct(
        public bool $enabled = true,
        public int $warningThreshold = 10,
        public int $errorThreshold = 20,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            enabled: (bool) ($config['enabled'] ?? true),
            warningThreshold: (int) ($config['warningThreshold'] ?? 10),
            errorThreshold: (int) ($config['errorThreshold'] ?? 20),
        );
    }
}
