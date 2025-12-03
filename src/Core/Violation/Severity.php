<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Violation;

enum Severity: string
{
    case Warning = 'warning';
    case Error = 'error';

    public function getExitCode(): int
    {
        return match ($this) {
            self::Warning => 1,
            self::Error => 2,
        };
    }
}
