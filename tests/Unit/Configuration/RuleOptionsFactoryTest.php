<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Configuration;

use AiMessDetector\Configuration\RuleOptionsFactory;
use AiMessDetector\Tests\Fixture\TestRuleOptions;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(RuleOptionsFactory::class)]
final class RuleOptionsFactoryTest extends TestCase
{
    private RuleOptionsFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new RuleOptionsFactory();
    }

    public function testCreateWithDefaults(): void
    {
        $options = $this->factory->create('test-rule', TestRuleOptions::class);

        self::assertInstanceOf(TestRuleOptions::class, $options);
        self::assertTrue($options->enabled);
        self::assertSame(10, $options->warningThreshold);
        self::assertSame(20, $options->errorThreshold);
        self::assertTrue($options->countNullsafe);
    }

    public function testCreateWithConfigFileOptions(): void
    {
        $this->factory->setConfigFileOptions([
            'test-rule' => [
                'warning_threshold' => 15,
                'error_threshold' => 30,
            ],
        ]);

        $options = $this->factory->create('test-rule', TestRuleOptions::class);
        self::assertInstanceOf(TestRuleOptions::class, $options);

        self::assertSame(15, $options->warningThreshold);
        self::assertSame(30, $options->errorThreshold);
        // Defaults preserved
        self::assertTrue($options->enabled);
        self::assertTrue($options->countNullsafe);
    }

    public function testCreateWithCliOptions(): void
    {
        $this->factory->addCliOption('test-rule', 'warningThreshold', 25);
        $this->factory->addCliOption('test-rule', 'countNullsafe', false);

        $options = $this->factory->create('test-rule', TestRuleOptions::class);
        self::assertInstanceOf(TestRuleOptions::class, $options);

        self::assertSame(25, $options->warningThreshold);
        self::assertFalse($options->countNullsafe);
        // Defaults preserved
        self::assertSame(20, $options->errorThreshold);
    }

    public function testCliOptionsOverrideConfigFile(): void
    {
        $this->factory->setConfigFileOptions([
            'test-rule' => [
                'warning_threshold' => 15,
            ],
        ]);

        $this->factory->addCliOption('test-rule', 'warningThreshold', 25);

        $options = $this->factory->create('test-rule', TestRuleOptions::class);
        self::assertInstanceOf(TestRuleOptions::class, $options);

        // CLI wins
        self::assertSame(25, $options->warningThreshold);
    }

    public function testSetCliOptions(): void
    {
        $this->factory->setCliOptions('test-rule', [
            'warningThreshold' => 50,
            'errorThreshold' => 100,
        ]);

        $options = $this->factory->create('test-rule', TestRuleOptions::class);
        self::assertInstanceOf(TestRuleOptions::class, $options);

        self::assertSame(50, $options->warningThreshold);
        self::assertSame(100, $options->errorThreshold);
    }

    public function testGetConfigFileOptions(): void
    {
        $this->factory->setConfigFileOptions([
            'rule-a' => ['enabled' => false],
            'rule-b' => ['enabled' => true],
        ]);

        $options = $this->factory->getConfigFileOptions();

        self::assertSame(['rule-a' => ['enabled' => false], 'rule-b' => ['enabled' => true]], $options);
    }

    public function testGetCliOptions(): void
    {
        $this->factory->addCliOption('rule-a', 'opt1', 'value1');
        $this->factory->addCliOption('rule-b', 'opt2', 'value2');

        $options = $this->factory->getCliOptions();

        self::assertSame([
            'rule-a' => ['opt1' => 'value1'],
            'rule-b' => ['opt2' => 'value2'],
        ], $options);
    }

    public function testReset(): void
    {
        $this->factory->setConfigFileOptions(['rule' => ['opt' => 'val']]);
        $this->factory->addCliOption('rule', 'opt2', 'val2');

        $this->factory->reset();

        self::assertSame([], $this->factory->getConfigFileOptions());
        self::assertSame([], $this->factory->getCliOptions());
    }

    public function testCreateThrowsForNonExistentClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('does not exist');

        /** @phpstan-ignore argument.type */
        $this->factory->create('test-rule', 'NonExistent\\Class');
    }

    public function testCreateThrowsForNonRuleOptionsClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must implement');

        /** @phpstan-ignore argument.type */
        $this->factory->create('test-rule', stdClass::class);
    }

    public function testNormalizesSnakeCaseKeys(): void
    {
        $this->factory->setConfigFileOptions([
            'test-rule' => [
                'warning_threshold' => 15,
                'count_nullsafe' => false,
            ],
        ]);

        $options = $this->factory->create('test-rule', TestRuleOptions::class);
        self::assertInstanceOf(TestRuleOptions::class, $options);

        self::assertSame(15, $options->warningThreshold);
        self::assertFalse($options->countNullsafe);
    }

    public function testNormalizesKebabCaseKeys(): void
    {
        $this->factory->setConfigFileOptions([
            'test-rule' => [
                'warning-threshold' => 15,
                'count-nullsafe' => false,
            ],
        ]);

        $options = $this->factory->create('test-rule', TestRuleOptions::class);
        self::assertInstanceOf(TestRuleOptions::class, $options);

        self::assertSame(15, $options->warningThreshold);
        self::assertFalse($options->countNullsafe);
    }
}
