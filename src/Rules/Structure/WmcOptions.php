<?php

declare(strict_types=1);

namespace AiMessDetector\Rules\Structure;

use AiMessDetector\Core\Rule\RuleOptionsInterface;
use AiMessDetector\Core\Violation\Severity;

/**
 * Options for WmcRule.
 *
 * WMC (Weighted Methods per Class) thresholds:
 * - WMC <= 30: Simple class, easy to maintain (no violation)
 * - WMC 31-50: Medium complexity (warning)
 * - WMC > 50: Complex class, requires refactoring (error)
 */
final readonly class WmcOptions implements RuleOptionsInterface
{
    public function __construct(
        public bool $enabled = true,
        public int $warning = 30,
        public int $error = 50,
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
            warning: (int) ($config['warning'] ?? 30),
            error: (int) ($config['error'] ?? 50),
        );
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Get severity for a given WMC value.
     *
     * Higher WMC = more complex class.
     */
    public function getSeverity(int|float $value): ?Severity
    {
        if ($value > $this->error) {
            return Severity::Error;
        }

        if ($value > $this->warning) {
            return Severity::Warning;
        }

        return null;
    }
}
