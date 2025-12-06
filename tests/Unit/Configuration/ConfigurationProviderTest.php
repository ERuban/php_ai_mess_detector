<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Configuration;

use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ConfigurationProvider::class)]
final class ConfigurationProviderTest extends TestCase
{
    public function testInitiallyHasNoConfiguration(): void
    {
        $provider = new ConfigurationProvider();

        self::assertFalse($provider->hasConfiguration());
    }

    public function testGetConfigurationThrowsWhenNotSet(): void
    {
        $provider = new ConfigurationProvider();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Configuration not set');

        $provider->getConfiguration();
    }

    public function testSetAndGetConfiguration(): void
    {
        $provider = new ConfigurationProvider();
        $config = new AnalysisConfiguration(
            cacheDir: '/custom/cache',
            format: 'json',
        );

        $provider->setConfiguration($config);

        self::assertTrue($provider->hasConfiguration());
        self::assertSame($config, $provider->getConfiguration());
    }

    public function testRuleOptionsInitiallyEmpty(): void
    {
        $provider = new ConfigurationProvider();

        self::assertSame([], $provider->getRuleOptions());
    }

    public function testSetAndGetRuleOptions(): void
    {
        $provider = new ConfigurationProvider();
        $options = [
            'cyclomatic-complexity' => ['threshold' => 15],
            'namespace-size' => ['max_classes' => 20],
        ];

        $provider->setRuleOptions($options);

        self::assertSame($options, $provider->getRuleOptions());
    }

    public function testConfigurationCanBeReplaced(): void
    {
        $provider = new ConfigurationProvider();
        $config1 = new AnalysisConfiguration(format: 'text');
        $config2 = new AnalysisConfiguration(format: 'json');

        $provider->setConfiguration($config1);
        $provider->setConfiguration($config2);

        self::assertSame($config2, $provider->getConfiguration());
    }

    public function testRuleOptionsCanBeReplaced(): void
    {
        $provider = new ConfigurationProvider();

        $provider->setRuleOptions(['rule1' => ['a' => 1]]);
        $provider->setRuleOptions(['rule2' => ['b' => 2]]);

        self::assertSame(['rule2' => ['b' => 2]], $provider->getRuleOptions());
    }
}
