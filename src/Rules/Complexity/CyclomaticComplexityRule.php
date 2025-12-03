<?php

declare(strict_types=1);

namespace AiMessDetector\Rules\Complexity;

use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleCategory;
use AiMessDetector\Core\Rule\RuleOptionsInterface;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\Location;
use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\Violation;
use AiMessDetector\Rules\AbstractRule;

/**
 * Rule that checks cyclomatic complexity of methods.
 *
 * Generates violations when method complexity exceeds thresholds.
 */
final class CyclomaticComplexityRule extends AbstractRule
{
    private const string METRIC_NAME = 'ccn';

    public function __construct(
        RuleOptionsInterface $options,
    ) {
        \assert($options instanceof CyclomaticComplexityOptions);
        parent::__construct($options);
    }

    public function getName(): string
    {
        return 'cyclomatic-complexity';
    }

    public function getDescription(): string
    {
        return 'Checks if method cyclomatic complexity exceeds thresholds';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::Complexity;
    }

    /**
     * @return list<string>
     */
    public function requires(): array
    {
        return [self::METRIC_NAME];
    }

    /**
     * @return list<Violation>
     */
    public function analyze(AnalysisContext $context): array
    {
        \assert($this->options instanceof CyclomaticComplexityOptions);

        if (!$this->options->enabled) {
            return [];
        }

        $violations = [];

        foreach ($context->metrics->all(SymbolType::Method) as $methodInfo) {
            $metrics = $context->metrics->get($methodInfo->symbolPath);

            if (!$metrics instanceof MetricBag) {
                continue;
            }

            $ccn = $metrics->get(self::METRIC_NAME);

            if ($ccn === null) {
                continue;
            }

            $ccnValue = (int) $ccn;

            if ($ccnValue >= $this->options->errorThreshold) {
                $violations[] = new Violation(
                    location: new Location($methodInfo->file, $methodInfo->line),
                    symbolPath: $methodInfo->symbolPath,
                    ruleName: $this->getName(),
                    message: \sprintf('Cyclomatic complexity is %d', $ccnValue),
                    severity: Severity::Error,
                    metricValue: $ccnValue,
                );
            } elseif ($ccnValue >= $this->options->warningThreshold) {
                $violations[] = new Violation(
                    location: new Location($methodInfo->file, $methodInfo->line),
                    symbolPath: $methodInfo->symbolPath,
                    ruleName: $this->getName(),
                    message: \sprintf('Cyclomatic complexity is %d', $ccnValue),
                    severity: Severity::Warning,
                    metricValue: $ccnValue,
                );
            }
        }

        return $violations;
    }

    /**
     * @return class-string<CyclomaticComplexityOptions>
     */
    public static function getOptionsClass(): string
    {
        return CyclomaticComplexityOptions::class;
    }

    /**
     * @return array<string, string>
     */
    public static function getCliAliases(): array
    {
        return [
            'cc-warning' => 'warningThreshold',
            'cc-error' => 'errorThreshold',
        ];
    }
}
