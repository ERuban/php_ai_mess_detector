<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Console;

use AiMessDetector\Configuration\AnalysisConfiguration;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Parses CLI options into configuration arrays.
 */
final class CliOptionsParser
{
    /**
     * Parse CLI input into AnalysisConfiguration overrides.
     *
     * @return array<string, mixed>
     */
    public function parseConfigOverrides(InputInterface $input): array
    {
        $overrides = [];

        // Cache options
        if ($input->getOption('no-cache')) {
            $overrides['cache']['enabled'] = false;
        }

        $cacheDir = $input->getOption('cache-dir');
        if ($cacheDir !== null && $cacheDir !== AnalysisConfiguration::DEFAULT_CACHE_DIR) {
            $overrides['cache']['dir'] = $cacheDir;
        }

        // Format option
        $format = $input->getOption('format');
        if ($format !== null && $format !== AnalysisConfiguration::DEFAULT_FORMAT) {
            $overrides['format'] = $format;
        }

        // Rule filtering
        $disableRule = $input->getOption('disable-rule');
        if ($disableRule !== null && $disableRule !== []) {
            $overrides['disabled_rules'] = $disableRule;
        }

        $onlyRule = $input->getOption('only-rule');
        if ($onlyRule !== null && $onlyRule !== []) {
            $overrides['only_rules'] = $onlyRule;
        }

        return $overrides;
    }

    /**
     * Parse CLI input into rule options.
     *
     * @return array<string, array<string, mixed>>
     */
    public function parseRuleOptions(InputInterface $input): array
    {
        $ruleOptions = [];

        // Cyclomatic complexity thresholds
        $ccWarning = $input->getOption('cc-warning');
        $ccError = $input->getOption('cc-error');

        if ($ccWarning !== null || $ccError !== null) {
            $ruleOptions['cyclomatic-complexity'] = [];
            if ($ccWarning !== null) {
                $ruleOptions['cyclomatic-complexity']['warningThreshold'] = (int) $ccWarning;
            }
            if ($ccError !== null) {
                $ruleOptions['cyclomatic-complexity']['errorThreshold'] = (int) $ccError;
            }
        }

        // Namespace size thresholds
        $nsWarning = $input->getOption('ns-warning');
        $nsError = $input->getOption('ns-error');

        if ($nsWarning !== null || $nsError !== null) {
            $ruleOptions['namespace-size'] = [];
            if ($nsWarning !== null) {
                $ruleOptions['namespace-size']['warningThreshold'] = (int) $nsWarning;
            }
            if ($nsError !== null) {
                $ruleOptions['namespace-size']['errorThreshold'] = (int) $nsError;
            }
        }

        // Generic rule options from --rule-opt
        $genericOptions = $input->getOption('rule-opt');
        if (\is_array($genericOptions)) {
            foreach ($genericOptions as $option) {
                $parsed = $this->parseRuleOption($option);
                if ($parsed !== null) {
                    [$ruleName, $optionName, $value] = $parsed;
                    $ruleOptions[$ruleName][$optionName] = $value;
                }
            }
        }

        return $ruleOptions;
    }

    /**
     * Parse a single rule option string like "rule-name:option=value".
     *
     * @return array{0: string, 1: string, 2: mixed}|null
     */
    private function parseRuleOption(string $option): ?array
    {
        // Format: rule-name:option=value
        if (!str_contains($option, ':') || !str_contains($option, '=')) {
            return null;
        }

        [$rulePart, $valuePart] = explode(':', $option, 2);
        if (!str_contains($valuePart, '=')) {
            return null;
        }

        [$optionName, $rawValue] = explode('=', $valuePart, 2);

        // Parse value type
        $value = $this->parseValue($rawValue);

        return [$rulePart, $optionName, $value];
    }

    /**
     * Parse a string value into appropriate type.
     */
    private function parseValue(string $value): mixed
    {
        // Boolean
        if ($value === 'true') {
            return true;
        }
        if ($value === 'false') {
            return false;
        }

        // Integer
        if (ctype_digit($value) || (str_starts_with($value, '-') && ctype_digit(substr($value, 1)))) {
            return (int) $value;
        }

        // Float
        if (is_numeric($value) && str_contains($value, '.')) {
            return (float) $value;
        }

        // String
        return $value;
    }
}
