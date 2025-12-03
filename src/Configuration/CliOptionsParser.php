<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration;

/**
 * Parses CLI options for rules.
 *
 * Supports:
 * - Short aliases: --cc-warning=N, --cc-error=N, --ns-warning=N, --ns-error=N
 * - Unified format: --rule-opt=RULE:OPTION=VALUE
 */
final readonly class CliOptionsParser
{
    /**
     * Short option aliases mapping to rule:option.
     *
     * @var array<string, array{rule: string, option: string}>
     */
    private const array SHORT_ALIASES = [
        'cc-warning' => ['rule' => 'cyclomatic-complexity', 'option' => 'warningThreshold'],
        'cc-error' => ['rule' => 'cyclomatic-complexity', 'option' => 'errorThreshold'],
        'ns-warning' => ['rule' => 'namespace-size', 'option' => 'warningThreshold'],
        'ns-error' => ['rule' => 'namespace-size', 'option' => 'errorThreshold'],
    ];

    /**
     * Parses --rule-opt format options.
     *
     * @param list<string> $ruleOpts List of rule options in format "RULE:OPTION=VALUE"
     *
     * @return array<string, array<string, mixed>> Parsed options grouped by rule
     */
    public function parseRuleOptions(array $ruleOpts): array
    {
        $result = [];

        foreach ($ruleOpts as $opt) {
            $parsed = $this->parseRuleOption($opt);
            if ($parsed === null) {
                continue;
            }

            [$ruleName, $option, $value] = $parsed;

            if (!isset($result[$ruleName])) {
                $result[$ruleName] = [];
            }

            $result[$ruleName][$option] = $value;
        }

        return $result;
    }

    /**
     * Parses short option aliases.
     *
     * @return array<string, array<string, mixed>> Parsed options grouped by rule
     */
    public function parseShortOptions(
        ?int $ccWarning = null,
        ?int $ccError = null,
        ?int $nsWarning = null,
        ?int $nsError = null,
    ): array {
        $result = [];

        if ($ccWarning !== null) {
            $this->addToResult($result, 'cc-warning', $ccWarning);
        }

        if ($ccError !== null) {
            $this->addToResult($result, 'cc-error', $ccError);
        }

        if ($nsWarning !== null) {
            $this->addToResult($result, 'ns-warning', $nsWarning);
        }

        if ($nsError !== null) {
            $this->addToResult($result, 'ns-error', $nsError);
        }

        return $result;
    }

    /**
     * Parses disabled rules from CLI.
     *
     * @param list<string> $disableRules List of rule names to disable
     *
     * @return list<string> Normalized rule names
     */
    public function parseDisabledRules(array $disableRules): array
    {
        return array_values(array_map(
            fn(string $rule) => $this->normalizeRuleName($rule),
            $disableRules,
        ));
    }

    /**
     * Parses only rules from CLI.
     *
     * @param list<string> $onlyRules List of rule names to run
     *
     * @return list<string> Normalized rule names
     */
    public function parseOnlyRules(array $onlyRules): array
    {
        return array_values(array_map(
            fn(string $rule) => $this->normalizeRuleName($rule),
            $onlyRules,
        ));
    }

    /**
     * Combines all CLI options into a single result.
     *
     * @param list<string> $ruleOpts --rule-opt values
     * @param list<string> $disableRules --disable-rule values
     * @param list<string> $onlyRules --only-rule values
     *
     * @return array{rules: array<string, array<string, mixed>>, disabledRules: list<string>, onlyRules: list<string>}
     */
    public function parseAll(
        array $ruleOpts = [],
        ?int $ccWarning = null,
        ?int $ccError = null,
        ?int $nsWarning = null,
        ?int $nsError = null,
        array $disableRules = [],
        array $onlyRules = [],
    ): array {
        // Parse unified rule options
        $ruleOptions = $this->parseRuleOptions($ruleOpts);

        // Parse short aliases and merge (short aliases have lower priority)
        $shortOptions = $this->parseShortOptions($ccWarning, $ccError, $nsWarning, $nsError);
        foreach ($shortOptions as $ruleName => $options) {
            if (!isset($ruleOptions[$ruleName])) {
                $ruleOptions[$ruleName] = [];
            }
            // Unified format overrides short aliases
            $ruleOptions[$ruleName] = array_merge($options, $ruleOptions[$ruleName]);
        }

        return [
            'rules' => $ruleOptions,
            'disabledRules' => $this->parseDisabledRules($disableRules),
            'onlyRules' => $this->parseOnlyRules($onlyRules),
        ];
    }

    /**
     * Parses a single rule option.
     *
     * @return array{0: string, 1: string, 2: mixed}|null [ruleName, option, value] or null if invalid
     */
    private function parseRuleOption(string $opt): ?array
    {
        // Format: RULE:OPTION=VALUE
        if (!str_contains($opt, ':') || !str_contains($opt, '=')) {
            return null;
        }

        $colonPos = strpos($opt, ':');
        if ($colonPos === false) {
            return null;
        }

        $ruleName = $this->normalizeRuleName(substr($opt, 0, $colonPos));
        $rest = substr($opt, $colonPos + 1);

        $equalsPos = strpos($rest, '=');
        if ($equalsPos === false) {
            return null;
        }

        $option = $this->normalizeOptionName(substr($rest, 0, $equalsPos));
        $value = $this->normalizeValue(substr($rest, $equalsPos + 1));

        return [$ruleName, $option, $value];
    }

    /**
     * Adds option to result using short alias.
     *
     * @param array<string, array<string, mixed>> $result
     */
    private function addToResult(array &$result, string $alias, mixed $value): void
    {
        $mapping = self::SHORT_ALIASES[$alias] ?? null;
        if ($mapping === null) {
            return;
        }

        $ruleName = $mapping['rule'];
        $option = $mapping['option'];

        if (!isset($result[$ruleName])) {
            $result[$ruleName] = [];
        }

        $result[$ruleName][$option] = $value;
    }

    /**
     * Normalizes rule name to kebab-case.
     */
    private function normalizeRuleName(string $name): string
    {
        return strtolower(trim($name));
    }

    /**
     * Normalizes option name from kebab-case to camelCase.
     */
    private function normalizeOptionName(string $name): string
    {
        $name = trim($name);

        return lcfirst(str_replace('-', '', ucwords($name, '-')));
    }

    /**
     * Normalizes value to appropriate type.
     */
    private function normalizeValue(string $value): mixed
    {
        $value = trim($value);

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
        if (is_numeric($value)) {
            return (float) $value;
        }

        // String
        return $value;
    }
}
