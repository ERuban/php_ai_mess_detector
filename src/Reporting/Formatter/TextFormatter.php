<?php

declare(strict_types=1);

namespace AiMessDetector\Reporting\Formatter;

use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\Violation;
use AiMessDetector\Reporting\Report;

/**
 * Formats report as human-readable text output.
 *
 * Compatible with PHPMD text output format.
 */
final class TextFormatter implements FormatterInterface
{
    private const HEADER = 'AI Mess Detector Report';
    private const SEPARATOR_DOUBLE = '==================================================';
    private const SEPARATOR_SINGLE = '--------------------------------------------------';

    public function format(Report $report): string
    {
        $lines = [];

        // Header
        $lines[] = self::HEADER;
        $lines[] = self::SEPARATOR_DOUBLE;
        $lines[] = '';

        // Violations or empty message
        if ($report->isEmpty()) {
            $lines[] = 'No violations found.';
            $lines[] = '';
        } else {
            $lines[] = 'Violations:';
            $lines[] = '';

            foreach ($report->violations as $violation) {
                $lines = [...$lines, ...$this->formatViolation($violation)];
            }
        }

        // Summary
        $lines[] = self::SEPARATOR_SINGLE;
        $lines[] = $this->formatSummary($report);

        return implode("\n", $lines);
    }

    public function getName(): string
    {
        return 'text';
    }

    /**
     * @return list<string>
     */
    private function formatViolation(Violation $violation): array
    {
        $severity = $this->formatSeverity($violation->severity);
        $location = $violation->location->toString();
        $symbol = $violation->symbolPath->toCanonical();

        $lines = [];
        $lines[] = \sprintf('  [%s] %s', $severity, $location);
        $lines[] = \sprintf('    %s', $symbol);
        $lines[] = \sprintf('    Rule: %s', $violation->ruleName);
        $lines[] = \sprintf('    %s', $violation->message);
        $lines[] = '';

        return $lines;
    }

    private function formatSeverity(Severity $severity): string
    {
        return match ($severity) {
            Severity::Error => 'ERROR',
            Severity::Warning => 'WARNING',
        };
    }

    private function formatSummary(Report $report): string
    {
        return \sprintf(
            'Files: %d analyzed, %d skipped | Errors: %d | Warnings: %d | Time: %.2fs',
            $report->filesAnalyzed,
            $report->filesSkipped,
            $report->errorCount,
            $report->warningCount,
            $report->duration,
        );
    }
}
