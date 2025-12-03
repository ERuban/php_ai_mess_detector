<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration;

use AiMessDetector\Core\Rule\RuleInterface;

/**
 * Creates RuleOptionsParser with short aliases collected from rules.
 */
final readonly class RuleOptionsParserFactory
{
    /**
     * Creates parser with aliases from given rules.
     *
     * @param iterable<RuleInterface> $rules
     */
    public function create(iterable $rules): RuleOptionsParser
    {
        $shortAliases = [];

        foreach ($rules as $rule) {
            $ruleName = $rule->getName();
            $aliases = $rule::getCliAliases();

            foreach ($aliases as $alias => $optionName) {
                $shortAliases[$alias] = [
                    'rule' => $ruleName,
                    'option' => $optionName,
                ];
            }
        }

        return new RuleOptionsParser($shortAliases);
    }

    /**
     * Creates parser with aliases from given rule classes.
     *
     * @param list<class-string<RuleInterface>> $ruleClasses
     */
    public function createFromClasses(array $ruleClasses): RuleOptionsParser
    {
        $shortAliases = [];

        foreach ($ruleClasses as $ruleClass) {
            // Get rule name from class (instantiate with default options)
            $optionsClass = $ruleClass::getOptionsClass();
            $options = $optionsClass::fromArray([]);
            $rule = new $ruleClass($options);
            $ruleName = $rule->getName();

            $aliases = $ruleClass::getCliAliases();

            foreach ($aliases as $alias => $optionName) {
                $shortAliases[$alias] = [
                    'rule' => $ruleName,
                    'option' => $optionName,
                ];
            }
        }

        return new RuleOptionsParser($shortAliases);
    }
}
