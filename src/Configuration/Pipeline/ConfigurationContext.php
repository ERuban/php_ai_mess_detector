<?php

declare(strict_types=1);

namespace AiMessDetector\Configuration\Pipeline;

use Symfony\Component\Console\Input\InputInterface;

/**
 * Контекст для stages — входные данные pipeline.
 */
final readonly class ConfigurationContext
{
    public function __construct(
        public InputInterface $input,
        public string $workingDirectory,
    ) {}
}
