<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis;

use AiMessDetector\Analysis\RuleExecutor;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationProvider;
use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Core\Violation\Location;
use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Core\Violation\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleExecutor::class)]
final class RuleExecutorTest extends TestCase
{
    public function testExecuteWithNoRules(): void
    {
        $provider = $this->createConfiguredProvider();
        $executor = new RuleExecutor([], $provider);

        $context = $this->createMinimalContext();

        self::assertSame([], $executor->execute($context));
        self::assertSame([], $executor->getActiveRules());
        self::assertSame(0, $executor->getTotalRulesCount());
    }

    public function testExecuteWithAllRulesEnabled(): void
    {
        $violation1 = $this->createViolation('rule1');
        $violation2 = $this->createViolation('rule2');

        $rule1 = $this->createRule('rule1', [$violation1]);
        $rule2 = $this->createRule('rule2', [$violation2]);

        $provider = $this->createConfiguredProvider();
        $executor = new RuleExecutor([$rule1, $rule2], $provider);

        $context = $this->createMinimalContext();
        $violations = $executor->execute($context);

        self::assertCount(2, $violations);
        self::assertSame($violation1, $violations[0]);
        self::assertSame($violation2, $violations[1]);
        self::assertSame(2, $executor->getTotalRulesCount());
    }

    public function testExecuteFiltersDisabledRules(): void
    {
        $violation1 = $this->createViolation('rule1');
        $violation2 = $this->createViolation('rule2');

        $rule1 = $this->createRule('rule1', [$violation1]);
        $rule2 = $this->createRule('rule2', [$violation2]);

        $config = new AnalysisConfiguration(disabledRules: ['rule1']);
        $provider = $this->createConfiguredProvider($config);
        $executor = new RuleExecutor([$rule1, $rule2], $provider);

        $context = $this->createMinimalContext();
        $violations = $executor->execute($context);

        self::assertCount(1, $violations);
        self::assertSame($violation2, $violations[0]);
    }

    public function testExecuteWithOnlyRulesFilter(): void
    {
        $violation1 = $this->createViolation('rule1');
        $violation2 = $this->createViolation('rule2');
        $violation3 = $this->createViolation('rule3');

        $rule1 = $this->createRule('rule1', [$violation1]);
        $rule2 = $this->createRule('rule2', [$violation2]);
        $rule3 = $this->createRule('rule3', [$violation3]);

        $config = new AnalysisConfiguration(onlyRules: ['rule1', 'rule3']);
        $provider = $this->createConfiguredProvider($config);
        $executor = new RuleExecutor([$rule1, $rule2, $rule3], $provider);

        $context = $this->createMinimalContext();
        $violations = $executor->execute($context);

        self::assertCount(2, $violations);
        self::assertSame($violation1, $violations[0]);
        self::assertSame($violation3, $violations[1]);
    }

    public function testGetActiveRulesReturnsOnlyEnabled(): void
    {
        $rule1 = $this->createRule('enabled-rule', []);
        $rule2 = $this->createRule('disabled-rule', []);

        $config = new AnalysisConfiguration(disabledRules: ['disabled-rule']);
        $provider = $this->createConfiguredProvider($config);
        $executor = new RuleExecutor([$rule1, $rule2], $provider);

        $activeRules = $executor->getActiveRules();

        self::assertCount(1, $activeRules);
        self::assertSame('enabled-rule', $activeRules[0]->getName());
    }

    public function testGetTotalRulesCountIncludesDisabled(): void
    {
        $rule1 = $this->createRule('rule1', []);
        $rule2 = $this->createRule('rule2', []);

        $config = new AnalysisConfiguration(disabledRules: ['rule1']);
        $provider = $this->createConfiguredProvider($config);
        $executor = new RuleExecutor([$rule1, $rule2], $provider);

        self::assertSame(2, $executor->getTotalRulesCount());
        self::assertCount(1, $executor->getActiveRules());
    }

    public function testExecuteWithIterableRules(): void
    {
        $violation = $this->createViolation('rule1');
        $rule = $this->createRule('rule1', [$violation]);

        $generator = (function () use ($rule) {
            yield $rule;
        })();

        $provider = $this->createConfiguredProvider();
        $executor = new RuleExecutor($generator, $provider);

        $context = $this->createMinimalContext();
        $violations = $executor->execute($context);

        self::assertCount(1, $violations);
        self::assertSame(1, $executor->getTotalRulesCount());
    }

    public function testDisabledRulesTakePrecedenceOverOnlyRules(): void
    {
        $violation = $this->createViolation('rule1');
        $rule = $this->createRule('rule1', [$violation]);

        $config = new AnalysisConfiguration(
            disabledRules: ['rule1'],
            onlyRules: ['rule1'],
        );
        $provider = $this->createConfiguredProvider($config);
        $executor = new RuleExecutor([$rule], $provider);

        $context = $this->createMinimalContext();
        $violations = $executor->execute($context);

        self::assertSame([], $violations);
        self::assertSame([], $executor->getActiveRules());
    }

    private function createConfiguredProvider(?AnalysisConfiguration $config = null): ConfigurationProvider
    {
        $provider = new ConfigurationProvider();
        $provider->setConfiguration($config ?? new AnalysisConfiguration());

        return $provider;
    }

    /**
     * @param list<Violation> $violations
     */
    private function createRule(string $name, array $violations): RuleInterface
    {
        $rule = $this->createMock(RuleInterface::class);
        $rule->method('getName')->willReturn($name);
        $rule->method('analyze')->willReturn($violations);

        return $rule;
    }

    private function createViolation(string $ruleName): Violation
    {
        return new Violation(
            location: new Location(
                file: '/test/file.php',
                line: 1,
            ),
            symbolPath: SymbolPath::forFile('/test/file.php'),
            ruleName: $ruleName,
            message: "Violation from $ruleName",
            severity: Severity::Warning,
        );
    }

    private function createMinimalContext(): AnalysisContext
    {
        $repository = $this->createMock(\AiMessDetector\Core\Metric\MetricRepositoryInterface::class);
        $repository->method('all')->willReturn([]);

        return new AnalysisContext($repository, []);
    }
}
