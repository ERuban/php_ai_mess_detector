<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Rule;

interface RuleOptionsInterface
{
    /**
     * Creates options from configuration array.
     *
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self;
}
