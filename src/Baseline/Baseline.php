<?php

declare(strict_types=1);

namespace AiMessDetector\Baseline;

use DateTimeImmutable;

/**
 * Value object representing a baseline file.
 *
 * Baseline contains a snapshot of known violations that should be ignored.
 * This allows introducing the tool into legacy projects without fixing all existing issues first.
 */
final readonly class Baseline
{
    /**
     * @param array<string, list<BaselineEntry>> $entries file => entries
     */
    public function __construct(
        public int $version,
        public DateTimeImmutable $generated,
        public array $entries,
    ) {}

    /**
     * Checks if baseline contains a violation with given hash in specified file.
     */
    public function contains(string $file, string $hash): bool
    {
        if (!isset($this->entries[$file])) {
            return false;
        }

        foreach ($this->entries[$file] as $entry) {
            if ($entry->hash === $hash) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns total number of violations in baseline.
     */
    public function count(): int
    {
        return array_sum(array_map(count(...), $this->entries));
    }

    /**
     * Returns violations that were in baseline but are not in current hashes.
     * Useful for tracking debt payoff progress.
     *
     * @param array<string, list<string>> $currentHashes file => hashes
     *
     * @return array<string, list<BaselineEntry>> file => resolved entries
     */
    public function diff(array $currentHashes): array
    {
        $resolved = [];

        foreach ($this->entries as $file => $entries) {
            $fileCurrentHashes = $currentHashes[$file] ?? [];

            foreach ($entries as $entry) {
                if (!\in_array($entry->hash, $fileCurrentHashes, true)) {
                    $resolved[$file] ??= [];
                    $resolved[$file][] = $entry;
                }
            }
        }

        return $resolved;
    }

    /**
     * Returns list of files in baseline that no longer exist.
     *
     * @param list<string> $existingFiles
     *
     * @return list<string>
     */
    public function getStaleFiles(array $existingFiles): array
    {
        $existingSet = array_flip($existingFiles);
        $staleFiles = [];

        foreach (array_keys($this->entries) as $file) {
            if (!isset($existingSet[$file])) {
                $staleFiles[] = $file;
            }
        }

        return $staleFiles;
    }
}
