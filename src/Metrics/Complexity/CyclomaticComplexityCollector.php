<?php

declare(strict_types=1);

namespace AiMessDetector\Metrics\Complexity;

use AiMessDetector\Core\Metric\MethodMetricsProviderInterface;
use AiMessDetector\Core\Metric\MethodWithMetrics;
use AiMessDetector\Core\Metric\MetricBag;
use AiMessDetector\Metrics\AbstractCollector;
use PhpParser\Node;
use SplFileInfo;

/**
 * Collects Cyclomatic Complexity metrics for methods and functions.
 *
 * Metric format: ccn:{FQN}
 * Example: ccn:App\Service\UserService::calculate
 */
final class CyclomaticComplexityCollector extends AbstractCollector implements MethodMetricsProviderInterface
{
    private const NAME = 'cyclomatic-complexity';
    private const METRIC_CCN = 'ccn';

    public function __construct()
    {
        $this->visitor = new CyclomaticComplexityVisitor();
    }

    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @return list<string>
     */
    public function provides(): array
    {
        return [self::METRIC_CCN];
    }

    /**
     * @param Node[] $ast
     */
    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        $bag = new MetricBag();

        if (!$this->visitor instanceof CyclomaticComplexityVisitor) {
            return $bag;
        }

        foreach ($this->visitor->getComplexities() as $fqn => $complexity) {
            $bag->set(self::METRIC_CCN . ':' . $fqn, $complexity);
        }

        return $bag;
    }

    /**
     * @return list<MethodWithMetrics>
     */
    public function getMethodsWithMetrics(): array
    {
        if (!$this->visitor instanceof CyclomaticComplexityVisitor) {
            return [];
        }

        return $this->visitor->getMethodsWithMetrics();
    }
}
