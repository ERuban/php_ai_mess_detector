<?php

declare(strict_types=1);

namespace AiMessDetector\Rules\Maintainability;

use AiMessDetector\Core\Rule\RuleOptionsInterface;
use AiMessDetector\Core\Violation\Severity;

/**
 * Options for MaintainabilityRule.
 *
 * Maintainability Index thresholds:
 * - MI > 85: good (no violation)
 * - MI 65-85: warning
 * - MI < 65: error
 *
 * Note: Lower MI is worse, so thresholds work in reverse.
 */
final readonly class MaintainabilityOptions implements RuleOptionsInterface
{
    public function __construct(
        public bool $enabled = true,
        public float $warning = 65.0,
        public float $error = 50.0,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        if ($config === []) {
            return new self(enabled: false);
        }

        return new self(
            enabled: (bool) ($config['enabled'] ?? true),
            warning: (float) ($config['warning'] ?? 65.0),
            error: (float) ($config['error'] ?? 50.0),
        );
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Get severity for a given MI value.
     *
     * Lower MI = worse maintainability.
     */
    public function getSeverity(int|float $value): ?Severity
    {
        // Lower values are worse
        if ($value < $this->error) {
            return Severity::Error;
        }

        if ($value < $this->warning) {
            return Severity::Warning;
        }

        return null;
    }
}
