<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Rule;

use AiMessDetector\Core\Metric\MetricRepositoryInterface;

final readonly class AnalysisContext
{
    /**
     * @param array<string, mixed> $ruleOptions
     */
    public function __construct(
        public MetricRepositoryInterface $metrics,
        public array $ruleOptions = [],
    ) {}

    /**
     * Gets options for a specific rule.
     *
     * @return array<string, mixed>
     */
    public function getOptionsForRule(string $ruleName): array
    {
        /** @var array<string, mixed> */
        return $this->ruleOptions[$ruleName] ?? [];
    }
}
