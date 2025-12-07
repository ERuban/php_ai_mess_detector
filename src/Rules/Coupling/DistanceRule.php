<?php

declare(strict_types=1);

namespace AiMessDetector\Rules\Coupling;

use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleCategory;
use AiMessDetector\Core\Rule\RuleOptionsInterface;
use AiMessDetector\Core\Symbol\SymbolType;
use AiMessDetector\Core\Violation\Location;
use AiMessDetector\Core\Violation\Violation;
use AiMessDetector\Rules\AbstractRule;
use InvalidArgumentException;

/**
 * Rule that checks distance from main sequence at namespace level.
 *
 * Distance = |A + I - 1|, range [0, 1]
 * Where:
 * - A = Abstractness (ratio of abstract classes/interfaces)
 * - I = Instability (Ce / (Ca + Ce))
 *
 * The main sequence is the line where A + I = 1.
 * - Zone of Pain: high stability, low abstractness (bottom-left)
 * - Zone of Uselessness: low stability, high abstractness (top-right)
 *
 * Packages should ideally be close to the main sequence.
 */
final class DistanceRule extends AbstractRule
{
    public const string NAME = 'distance';
    private const string METRIC_DISTANCE = 'distance';
    private const string METRIC_ABSTRACTNESS = 'abstractness';
    private const string METRIC_INSTABILITY = 'instability';

    public function __construct(
        RuleOptionsInterface $options,
    ) {
        if (!$options instanceof DistanceOptions) {
            throw new InvalidArgumentException(
                \sprintf('Expected %s, got %s', DistanceOptions::class, $options::class),
            );
        }
        parent::__construct($options);
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDescription(): string
    {
        return 'Checks distance from main sequence at namespace level';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::Coupling;
    }

    /**
     * @return list<string>
     */
    public function requires(): array
    {
        return [self::METRIC_DISTANCE, self::METRIC_ABSTRACTNESS, self::METRIC_INSTABILITY];
    }

    /**
     * @return list<Violation>
     */
    public function analyze(AnalysisContext $context): array
    {
        if (!$this->options instanceof DistanceOptions || !$this->options->isEnabled()) {
            return [];
        }

        $violations = [];

        foreach ($context->metrics->all(SymbolType::Namespace_) as $nsInfo) {
            $metrics = $context->metrics->get($nsInfo->symbolPath);
            $distance = $metrics->get(self::METRIC_DISTANCE);

            if ($distance === null) {
                continue;
            }

            $distanceValue = (float) $distance;
            $severity = $this->options->getSeverity($distanceValue);

            if ($severity !== null) {
                $abstractness = (float) ($metrics->get(self::METRIC_ABSTRACTNESS) ?? 0.0);
                $instability = (float) ($metrics->get(self::METRIC_INSTABILITY) ?? 0.0);

                $violations[] = new Violation(
                    location: new Location($nsInfo->file, $nsInfo->line),
                    symbolPath: $nsInfo->symbolPath,
                    ruleName: $this->getName(),
                    message: \sprintf(
                        'Namespace has distance from main sequence of %.2f (A=%.2f, I=%.2f)',
                        $distanceValue,
                        $abstractness,
                        $instability,
                    ),
                    severity: $severity,
                    metricValue: $distanceValue,
                );
            }
        }

        return $violations;
    }

    /**
     * @return class-string<DistanceOptions>
     */
    public static function getOptionsClass(): string
    {
        return DistanceOptions::class;
    }

    /**
     * @return array<string, string>
     */
    public static function getCliAliases(): array
    {
        return [
            'distance-warning' => 'max_distance_warning',
            'distance-error' => 'max_distance_error',
        ];
    }
}
