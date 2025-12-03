<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Configuration;

use AiMessDetector\Configuration\CliOptionsParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CliOptionsParser::class)]
final class CliOptionsParserTest extends TestCase
{
    private CliOptionsParser $parser;

    protected function setUp(): void
    {
        $this->parser = new CliOptionsParser();
    }

    public function testParseRuleOptionsBasic(): void
    {
        $result = $this->parser->parseRuleOptions([
            'cyclomatic-complexity:warningThreshold=15',
            'namespace-size:errorThreshold=20',
        ]);

        self::assertSame([
            'cyclomatic-complexity' => ['warningThreshold' => 15],
            'namespace-size' => ['errorThreshold' => 20],
        ], $result);
    }

    public function testParseRuleOptionsMultipleForSameRule(): void
    {
        $result = $this->parser->parseRuleOptions([
            'cyclomatic-complexity:warningThreshold=10',
            'cyclomatic-complexity:errorThreshold=20',
        ]);

        self::assertSame([
            'cyclomatic-complexity' => [
                'warningThreshold' => 10,
                'errorThreshold' => 20,
            ],
        ], $result);
    }

    public function testParseRuleOptionsNormalizesKebabCase(): void
    {
        $result = $this->parser->parseRuleOptions([
            'cyclomatic-complexity:warning-threshold=15',
            'namespace-size:count-interfaces=true',
        ]);

        self::assertSame([
            'cyclomatic-complexity' => ['warningThreshold' => 15],
            'namespace-size' => ['countInterfaces' => true],
        ], $result);
    }

    public function testParseRuleOptionsBooleanValues(): void
    {
        $result = $this->parser->parseRuleOptions([
            'test-rule:enabled=true',
            'test-rule:disabled=false',
        ]);

        self::assertSame([
            'test-rule' => [
                'enabled' => true,
                'disabled' => false,
            ],
        ], $result);
    }

    public function testParseRuleOptionsFloatValues(): void
    {
        $result = $this->parser->parseRuleOptions([
            'test-rule:threshold=3.14',
        ]);

        self::assertSame([
            'test-rule' => ['threshold' => 3.14],
        ], $result);
    }

    public function testParseRuleOptionsNegativeInt(): void
    {
        $result = $this->parser->parseRuleOptions([
            'test-rule:threshold=-10',
        ]);

        self::assertSame([
            'test-rule' => ['threshold' => -10],
        ], $result);
    }

    public function testParseRuleOptionsStringValues(): void
    {
        $result = $this->parser->parseRuleOptions([
            'test-rule:format=json',
        ]);

        self::assertSame([
            'test-rule' => ['format' => 'json'],
        ], $result);
    }

    public function testParseRuleOptionsIgnoresInvalidFormat(): void
    {
        $result = $this->parser->parseRuleOptions([
            'invalid-no-colon',
            'no-equals:option',
            'valid-rule:option=value',
        ]);

        self::assertSame([
            'valid-rule' => ['option' => 'value'],
        ], $result);
    }

    public function testParseShortOptions(): void
    {
        $result = $this->parser->parseShortOptions(
            ccWarning: 10,
            ccError: 20,
            nsWarning: 15,
            nsError: 25,
        );

        self::assertSame([
            'cyclomatic-complexity' => [
                'warningThreshold' => 10,
                'errorThreshold' => 20,
            ],
            'namespace-size' => [
                'warningThreshold' => 15,
                'errorThreshold' => 25,
            ],
        ], $result);
    }

    public function testParseShortOptionsPartial(): void
    {
        $result = $this->parser->parseShortOptions(
            ccWarning: 10,
        );

        self::assertSame([
            'cyclomatic-complexity' => ['warningThreshold' => 10],
        ], $result);
    }

    public function testParseShortOptionsEmpty(): void
    {
        $result = $this->parser->parseShortOptions();

        self::assertSame([], $result);
    }

    public function testParseDisabledRules(): void
    {
        $result = $this->parser->parseDisabledRules([
            'cyclomatic-complexity',
            'NAMESPACE-SIZE',
            '  some-rule  ',
        ]);

        self::assertSame([
            'cyclomatic-complexity',
            'namespace-size',
            'some-rule',
        ], $result);
    }

    public function testParseOnlyRules(): void
    {
        $result = $this->parser->parseOnlyRules([
            'cyclomatic-complexity',
        ]);

        self::assertSame(['cyclomatic-complexity'], $result);
    }

    public function testParseAll(): void
    {
        $result = $this->parser->parseAll(
            ruleOpts: [
                'cyclomatic-complexity:errorThreshold=30',
            ],
            ccWarning: 10,
            ccError: 20, // This will be overridden by ruleOpts
            disableRules: ['namespace-size'],
            onlyRules: ['cyclomatic-complexity'],
        );

        // ruleOpts override short options
        self::assertSame(10, $result['rules']['cyclomatic-complexity']['warningThreshold']);
        self::assertSame(30, $result['rules']['cyclomatic-complexity']['errorThreshold']);

        self::assertSame(['namespace-size'], $result['disabledRules']);
        self::assertSame(['cyclomatic-complexity'], $result['onlyRules']);
    }

    public function testParseAllShortOptionsHaveLowerPriority(): void
    {
        $result = $this->parser->parseAll(
            ruleOpts: [
                'cyclomatic-complexity:warningThreshold=100',
            ],
            ccWarning: 10, // This will be overridden
        );

        self::assertSame(100, $result['rules']['cyclomatic-complexity']['warningThreshold']);
    }

    public function testParseAllEmpty(): void
    {
        $result = $this->parser->parseAll();

        self::assertSame([
            'rules' => [],
            'disabledRules' => [],
            'onlyRules' => [],
        ], $result);
    }
}
