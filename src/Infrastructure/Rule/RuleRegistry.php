<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Rule;

use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Infrastructure\Rule\Exception\ConflictingCliAliasException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Traversable;

/**
 * TaggedIterator-based rule registry.
 *
 * Collects all services tagged with 'aimd.rule' via Symfony DI.
 */
final readonly class RuleRegistry implements RuleRegistryInterface
{
    /** @var list<RuleInterface> */
    private array $rulesArray;

    /**
     * @param iterable<RuleInterface> $rules
     */
    public function __construct(
        #[AutowireIterator('aimd.rule')]
        iterable $rules,
    ) {
        $this->rulesArray = $rules instanceof Traversable
            ? iterator_to_array($rules, false)
            : array_values($rules);
    }

    public function getAll(): iterable
    {
        return $this->rulesArray;
    }

    public function getClasses(): array
    {
        return array_map(
            static fn(RuleInterface $rule): string => $rule::class,
            $this->rulesArray,
        );
    }

    public function getAllCliAliases(): array
    {
        $aliases = [];

        foreach ($this->rulesArray as $rule) {
            $ruleName = $rule->getName();

            foreach ($rule::getCliAliases() as $alias => $optionName) {
                if (isset($aliases[$alias])) {
                    throw new ConflictingCliAliasException(
                        $alias,
                        $aliases[$alias]['rule'],
                        $ruleName,
                    );
                }

                $aliases[$alias] = [
                    'rule' => $ruleName,
                    'option' => $optionName,
                ];
            }
        }

        return $aliases;
    }
}
