<?php

declare(strict_types=1);

namespace AiMessDetector\Rules\Size;

use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleCategory;
use AiMessDetector\Core\Rule\RuleOptionsInterface;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\Location;
use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\Violation;
use AiMessDetector\Rules\AbstractRule;

/**
 * Rule that checks the number of classes in a namespace.
 *
 * Generates violations when namespace has too many classes.
 */
final class NamespaceSizeRule extends AbstractRule
{
    public const string NAME = 'namespace-size';
    private const string METRIC_NAME = 'classCount';

    public function __construct(
        RuleOptionsInterface $options,
    ) {
        \assert($options instanceof NamespaceSizeOptions);
        parent::__construct($options);
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDescription(): string
    {
        return 'Checks if namespace has too many classes';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::Size;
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
        \assert($this->options instanceof NamespaceSizeOptions);

        if (!$this->options->enabled) {
            return [];
        }

        $violations = [];

        foreach ($context->metrics->all(SymbolType::Namespace_) as $namespaceInfo) {
            $metrics = $context->metrics->get($namespaceInfo->symbolPath);

            // Get aggregated classCount (sum from all files in namespace)
            $classCount = (int) ($metrics->get('classCount.sum') ?? 0);

            if ($classCount === 0) {
                continue;
            }

            // Get first file for location (stored during aggregation)
            $firstFile = $namespaceInfo->file;

            if ($classCount >= $this->options->errorThreshold) {
                $violations[] = new Violation(
                    location: new Location($firstFile),
                    symbolPath: $namespaceInfo->symbolPath,
                    ruleName: $this->getName(),
                    message: \sprintf('Namespace has %d classes', $classCount),
                    severity: Severity::Error,
                    metricValue: $classCount,
                );
            } elseif ($classCount >= $this->options->warningThreshold) {
                $violations[] = new Violation(
                    location: new Location($firstFile),
                    symbolPath: $namespaceInfo->symbolPath,
                    ruleName: $this->getName(),
                    message: \sprintf('Namespace has %d classes', $classCount),
                    severity: Severity::Warning,
                    metricValue: $classCount,
                );
            }
        }

        return $violations;
    }

    /**
     * @return class-string<NamespaceSizeOptions>
     */
    public static function getOptionsClass(): string
    {
        return NamespaceSizeOptions::class;
    }

    /**
     * @return array<string, string>
     */
    public static function getCliAliases(): array
    {
        return [
            'ns-warning' => 'warningThreshold',
            'ns-error' => 'errorThreshold',
        ];
    }
}
