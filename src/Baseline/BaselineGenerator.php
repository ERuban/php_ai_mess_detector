<?php

declare(strict_types=1);

namespace AiMessDetector\Baseline;

use AiMessDetector\Core\Violation\Violation;
use DateTimeImmutable;

/**
 * Generates baseline from violations.
 */
final readonly class BaselineGenerator
{
    public function __construct(
        private ViolationHasher $hasher,
    ) {}

    /**
     * Generates baseline from list of violations.
     *
     * @param list<Violation> $violations
     */
    public function generate(array $violations): Baseline
    {
        $entries = [];

        foreach ($violations as $violation) {
            $file = $violation->location->file;
            $hash = $this->hasher->hash($violation);

            $entries[$file] ??= [];
            $entries[$file][] = new BaselineEntry(
                rule: $violation->ruleName,
                hash: $hash,
                line: $violation->location->line ?? 1,
                symbol: $violation->symbolPath->toCanonical(),
            );
        }

        // Sort files and entries for deterministic output
        ksort($entries);
        foreach ($entries as $file => $fileEntries) {
            usort($entries[$file], fn(BaselineEntry $a, BaselineEntry $b) => $a->line <=> $b->line);
        }

        return new Baseline(
            version: 1,
            generated: new DateTimeImmutable(),
            entries: $entries,
        );
    }
}
