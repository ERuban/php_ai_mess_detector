<?php

declare(strict_types=1);

namespace AiMessDetector\Rules\Size;

use AiMessDetector\Core\Rule\RuleOptionsInterface;

/**
 * Options for NamespaceSizeRule.
 */
final readonly class NamespaceSizeOptions implements RuleOptionsInterface
{
    public function __construct(
        public bool $enabled = true,
        public int $warningThreshold = 10,
        public int $errorThreshold = 15,
        public bool $countInterfaces = true,
        public bool $countTraits = true,
        public bool $countEnums = true,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            enabled: (bool) ($config['enabled'] ?? true),
            warningThreshold: (int) ($config['warningThreshold'] ?? 10),
            errorThreshold: (int) ($config['errorThreshold'] ?? 15),
            countInterfaces: (bool) ($config['countInterfaces'] ?? true),
            countTraits: (bool) ($config['countTraits'] ?? true),
            countEnums: (bool) ($config['countEnums'] ?? true),
        );
    }
}
