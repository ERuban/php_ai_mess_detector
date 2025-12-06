<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Infrastructure\Rule;

use AiMessDetector\Infrastructure\Rule\Exception\ConflictingCliAliasException;
use AiMessDetector\Infrastructure\Rule\RuleRegistry;
use AiMessDetector\Rules\Complexity\CyclomaticComplexityRule;
use AiMessDetector\Rules\Size\NamespaceSizeRule;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RuleRegistryTest extends TestCase
{
    #[Test]
    public function getAllCreatesInstancesWithDefaultOptions(): void
    {
        $registry = new RuleRegistry([
            CyclomaticComplexityRule::class,
            NamespaceSizeRule::class,
        ]);

        $rules = iterator_to_array($registry->getAll());
        self::assertCount(2, $rules);
        self::assertInstanceOf(CyclomaticComplexityRule::class, $rules[0]);
        self::assertInstanceOf(NamespaceSizeRule::class, $rules[1]);
    }

    #[Test]
    public function getClassesReturnsClassNames(): void
    {
        $registry = new RuleRegistry([
            CyclomaticComplexityRule::class,
            NamespaceSizeRule::class,
        ]);

        $classes = $registry->getClasses();
        self::assertCount(2, $classes);
        self::assertSame(CyclomaticComplexityRule::class, $classes[0]);
        self::assertSame(NamespaceSizeRule::class, $classes[1]);
    }

    #[Test]
    public function getAllCliAliasesCollectsAliasesFromAllRulesUsingReflection(): void
    {
        $registry = new RuleRegistry([
            CyclomaticComplexityRule::class,
            NamespaceSizeRule::class,
        ]);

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
        $registry = new RuleRegistry([
            CyclomaticComplexityRule::class,
            CyclomaticComplexityRule::class,
        ]);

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
    public function getAllCliAliasesUsesNameConstantWithoutInstantiation(): void
    {
        // This test verifies that getAllCliAliases uses reflection to get NAME constant
        // Both rules have NAME constant, so no instances should be created for metadata
        $registry = new RuleRegistry([
            CyclomaticComplexityRule::class,
        ]);

        $aliases = $registry->getAllCliAliases();

        // Verify the NAME constant is used correctly
        self::assertSame(CyclomaticComplexityRule::NAME, $aliases['cc-warning']['rule']);
    }
}
