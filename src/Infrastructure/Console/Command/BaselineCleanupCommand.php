<?php

declare(strict_types=1);

namespace AiMessDetector\Infrastructure\Console\Command;

use AiMessDetector\Baseline\Baseline;
use AiMessDetector\Baseline\BaselineLoader;
use AiMessDetector\Baseline\BaselineWriter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'baseline:cleanup',
    description: 'Remove stale entries from baseline (files that no longer exist)',
)]
final class BaselineCleanupCommand extends Command
{
    public function __construct(
        private readonly BaselineLoader $baselineLoader,
        private readonly BaselineWriter $baselineWriter,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'baseline',
            InputArgument::REQUIRED,
            'Path to baseline file',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string $baselinePath */
        $baselinePath = $input->getArgument('baseline');

        if (!file_exists($baselinePath)) {
            $output->writeln(\sprintf('<error>Baseline file not found: %s</error>', $baselinePath));

            return self::FAILURE;
        }

        // Load baseline
        $baseline = $this->baselineLoader->load($baselinePath);
        $originalCount = $baseline->count();

        // Find stale entries (files that no longer exist)
        $cleanedEntries = [];
        $staleFiles = [];

        foreach ($baseline->entries as $file => $entries) {
            if (file_exists($file)) {
                $cleanedEntries[$file] = $entries;
            } else {
                $staleFiles[] = $file;
            }
        }

        $staleCount = $originalCount - array_sum(array_map(count(...), $cleanedEntries));

        // If no stale entries, nothing to do
        if ($staleCount === 0) {
            $output->writeln('<info>No stale entries found. Baseline is up to date.</info>');

            return self::SUCCESS;
        }

        // Create new baseline without stale entries
        $cleanedBaseline = new Baseline(
            version: $baseline->version,
            generated: $baseline->generated,
            entries: $cleanedEntries,
        );

        // Write cleaned baseline
        $this->baselineWriter->write($cleanedBaseline, $baselinePath);

        // Output statistics
        $output->writeln(\sprintf(
            '<info>Removed %d stale entries from %d files</info>',
            $staleCount,
            \count($staleFiles),
        ));

        if ($output->isVerbose()) {
            $output->writeln('<comment>Removed files:</comment>');
            foreach ($staleFiles as $file) {
                $entryCount = \count($baseline->entries[$file] ?? []);
                $output->writeln(\sprintf('  - %s (%d entries)', $file, $entryCount));
            }
        }

        $newCount = $cleanedBaseline->count();
        $output->writeln(\sprintf(
            '<info>Baseline updated: %d violations (was %d)</info>',
            $newCount,
            $originalCount,
        ));

        return self::SUCCESS;
    }
}
