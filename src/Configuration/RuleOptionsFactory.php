<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration;

use AiMessDetector\Core\Rule\RuleOptionsInterface;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Factory for creating RuleOptions instances with merged configuration.
 *
 * Priority: defaults → config file → CLI options
 */
final class RuleOptionsFactory
{
    /**
     * @var array<string, array<string, mixed>> Rule options from config file
     */
    private array $configFileOptions = [];

    /**
     * @var array<string, array<string, mixed>> Rule options from CLI
     */
    private array $cliOptions = [];

    /**
     * Creates rule options with merged configuration.
     *
     * @param string $ruleName The rule name (slug)
     * @param class-string<RuleOptionsInterface> $optionsClass The options class
     */
    public function create(string $ruleName, string $optionsClass): RuleOptionsInterface
    {
        if (!class_exists($optionsClass)) {
            throw new InvalidArgumentException(\sprintf('Options class %s does not exist', $optionsClass));
        }

        $reflection = new ReflectionClass($optionsClass);

        if (!$reflection->implementsInterface(RuleOptionsInterface::class)) {
            throw new InvalidArgumentException(\sprintf(
                'Options class %s must implement %s',
                $optionsClass,
                RuleOptionsInterface::class,
            ));
        }

        // 1. Get defaults from constructor parameters
        $defaults = $this->extractDefaults($reflection);

        // 2. Merge with config file options
        $fileOptions = $this->configFileOptions[$ruleName] ?? [];
        $merged = array_merge($defaults, $this->normalizeKeys($fileOptions));

        // 3. Merge with CLI options (highest priority)
        $cliRuleOptions = $this->cliOptions[$ruleName] ?? [];
        $merged = array_merge($merged, $cliRuleOptions);

        // 4. Create instance using fromArray
        return $optionsClass::fromArray($merged);
    }

    /**
     * Sets rule options from config file.
     *
     * @param array<string, array<string, mixed>> $options
     */
    public function setConfigFileOptions(array $options): void
    {
        $this->configFileOptions = $options;
    }

    /**
     * Gets rule options from config file.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getConfigFileOptions(): array
    {
        return $this->configFileOptions;
    }

    /**
     * Adds a CLI option for a specific rule.
     */
    public function addCliOption(string $ruleName, string $option, mixed $value): void
    {
        if (!isset($this->cliOptions[$ruleName])) {
            $this->cliOptions[$ruleName] = [];
        }

        $this->cliOptions[$ruleName][$option] = $value;
    }

    /**
     * Sets multiple CLI options for a rule.
     *
     * @param array<string, mixed> $options
     */
    public function setCliOptions(string $ruleName, array $options): void
    {
        $this->cliOptions[$ruleName] = $options;
    }

    /**
     * Gets all CLI options.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getCliOptions(): array
    {
        return $this->cliOptions;
    }

    /**
     * Clears all options (useful for testing).
     */
    public function reset(): void
    {
        $this->configFileOptions = [];
        $this->cliOptions = [];
    }

    /**
     * Extracts default values from constructor parameters.
     *
     * @param ReflectionClass<RuleOptionsInterface> $reflection
     *
     * @return array<string, mixed>
     */
    private function extractDefaults(ReflectionClass $reflection): array
    {
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return [];
        }

        $defaults = [];
        foreach ($constructor->getParameters() as $param) {
            if ($param->isDefaultValueAvailable()) {
                $defaults[$param->getName()] = $param->getDefaultValue();
            } else {
                // For parameters without defaults, use type-based defaults
                $defaults[$param->getName()] = $this->getTypeDefault($param);
            }
        }

        return $defaults;
    }

    /**
     * Gets default value based on parameter type.
     */
    private function getTypeDefault(ReflectionParameter $param): mixed
    {
        $type = $param->getType();

        if (!$type instanceof ReflectionNamedType) {
            return null;
        }

        if ($type->allowsNull()) {
            return null;
        }

        return match ($type->getName()) {
            'bool' => true,
            'int' => 0,
            'float' => 0.0,
            'string' => '',
            'array' => [],
            default => null,
        };
    }

    /**
     * Normalizes snake_case keys to camelCase.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function normalizeKeys(array $options): array
    {
        $result = [];

        foreach ($options as $key => $value) {
            $normalizedKey = lcfirst(str_replace(['_', '-'], '', ucwords((string) $key, '_-')));
            $result[$normalizedKey] = $value;
        }

        return $result;
    }
}
