<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Infrastructure\Rule;

use AiMessDetector\Infrastructure\Rule\Exception\ConflictingCliAliasException;
use AiMessDetector\Infrastructure\Rule\RuleRegistry;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityOptions;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityRule;
use AiMessDetector\Rules\Size\NamespaceSizeOptions;
use AiMessDetector\Rules\Size\NamespaceSizeRule;
use Generator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RuleRegistryTest extends TestCase
{
    #[Test]
    public function getAllReturnsAllRegisteredRules(): void
    {
        $rule1 = new CyclomaticComplexityRule(CyclomaticComplexityOptions::fromArray([]));
        $rule2 = new NamespaceSizeRule(NamespaceSizeOptions::fromArray([]));

        $registry = new RuleRegistry([$rule1, $rule2]);

        $rules = iterator_to_array($registry->getAll());
        self::assertCount(2, $rules);
        self::assertSame($rule1, $rules[0]);
        self::assertSame($rule2, $rules[1]);
    }

    #[Test]
    public function getClassesReturnsClassNames(): void
    {
        $rule1 = new CyclomaticComplexityRule(CyclomaticComplexityOptions::fromArray([]));
        $rule2 = new NamespaceSizeRule(NamespaceSizeOptions::fromArray([]));

        $registry = new RuleRegistry([$rule1, $rule2]);

        $classes = $registry->getClasses();
        self::assertCount(2, $classes);
        self::assertSame(CyclomaticComplexityRule::class, $classes[0]);
        self::assertSame(NamespaceSizeRule::class, $classes[1]);
    }

    #[Test]
    public function getAllCliAliasesCollectsAliasesFromAllRules(): void
    {
        $rule1 = new CyclomaticComplexityRule(CyclomaticComplexityOptions::fromArray([]));
        $rule2 = new NamespaceSizeRule(NamespaceSizeOptions::fromArray([]));

        $registry = new RuleRegistry([$rule1, $rule2]);

        $aliases = $registry->getAllCliAliases();

        // CyclomaticComplexityRule defines: cc-warning, cc-error
        self::assertArrayHasKey('cc-warning', $aliases);
        self::assertArrayHasKey('cc-error', $aliases);
        self::assertSame('cyclomatic-complexity', $aliases['cc-warning']['rule']);
        self::assertSame('warningThreshold', $aliases['cc-warning']['option']);

        // NamespaceSizeRule defines: ns-warning, ns-error
        self::assertArrayHasKey('ns-warning', $aliases);
        self::assertArrayHasKey('ns-error', $aliases);
        self::assertSame('namespace-size', $aliases['ns-warning']['rule']);
    }

    #[Test]
    public function getAllCliAliasesThrowsOnConflict(): void
    {
        // Use two instances of the same rule class to create conflict
        $rule1 = new CyclomaticComplexityRule(CyclomaticComplexityOptions::fromArray([]));
        $rule2 = new CyclomaticComplexityRule(CyclomaticComplexityOptions::fromArray([]));

        $registry = new RuleRegistry([$rule1, $rule2]);

        $this->expectException(ConflictingCliAliasException::class);
        $this->expectExceptionMessage('CLI alias "cc-warning" is defined by both "cyclomatic-complexity" and "cyclomatic-complexity" rules');

        $registry->getAllCliAliases();
    }

    #[Test]
    public function emptyRegistryReturnsEmptyResults(): void
    {
        $registry = new RuleRegistry([]);

        self::assertSame([], iterator_to_array($registry->getAll()));
        self::assertSame([], $registry->getClasses());
        self::assertSame([], $registry->getAllCliAliases());
    }

    #[Test]
    public function worksWithTraversable(): void
    {
        $rule = new CyclomaticComplexityRule(CyclomaticComplexityOptions::fromArray([]));

        $generator = (static function () use ($rule): Generator {
            yield $rule;
        })();

        $registry = new RuleRegistry($generator);

        self::assertCount(1, iterator_to_array($registry->getAll()));
    }
}
