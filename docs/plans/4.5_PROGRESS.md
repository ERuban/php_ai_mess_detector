# Progress Bar

**Этап:** 4 (Интеграции и DX)
**ID:** 4.5
**Сложность:** Низкая
**Зависимости:** Нет

---

## Обзор

Progress bar показывает прогресс анализа для больших проектов:

```
Analyzing src/...
 142/500 [========>-------------------]  28% < 1 min
```

### Когда показывать

| Файлов | Progress Bar |
|--------|--------------|
| < 10 | Нет (слишком быстро) |
| 10-100 | Простой (N/M files) |
| > 100 | Полный с ETA |

---

## Архитектура

### Файловая структура

```
src/Infrastructure/Console/
├── AnalyzeCommand.php            # существующий
└── Progress/
    ├── ProgressReporter.php      # Интерфейс
    ├── ConsoleProgressBar.php    # Symfony ProgressBar wrapper
    └── NullProgressReporter.php  # No-op для non-TTY
```

---

## ProgressReporter Interface

```php
interface ProgressReporter
{
    public function start(int $total): void;
    public function advance(int $step = 1): void;
    public function setMessage(string $message): void;
    public function finish(): void;
}
```

---

## ConsoleProgressBar

```php
final class ConsoleProgressBar implements ProgressReporter
{
    private ?ProgressBar $progressBar = null;

    public function __construct(
        private readonly OutputInterface $output,
        private readonly int $minFilesForProgress = 10,
    ) {}

    public function start(int $total): void
    {
        if ($total < $this->minFilesForProgress) {
            return;
        }

        if (!$this->output instanceof ConsoleOutputInterface) {
            return;
        }

        $this->progressBar = new ProgressBar(
            $this->output->section(),
            $total
        );

        $this->progressBar->setFormat(
            " %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s% %memory:6s%\n %message%"
        );

        $this->progressBar->setBarCharacter('<fg=green>▓</>');
        $this->progressBar->setEmptyBarCharacter('<fg=gray>░</>');
        $this->progressBar->setProgressCharacter('<fg=green>▓</>');

        $this->progressBar->setMessage('Starting...');
        $this->progressBar->start();
    }

    public function advance(int $step = 1): void
    {
        $this->progressBar?->advance($step);
    }

    public function setMessage(string $message): void
    {
        $this->progressBar?->setMessage($message);
    }

    public function finish(): void
    {
        $this->progressBar?->finish();
        $this->progressBar?->clear();
    }
}
```

---

## NullProgressReporter

```php
final class NullProgressReporter implements ProgressReporter
{
    public function start(int $total): void {}
    public function advance(int $step = 1): void {}
    public function setMessage(string $message): void {}
    public function finish(): void {}
}
```

---

## Интеграция в Analyzer

```php
final class Analyzer
{
    public function __construct(
        // ... existing deps
        private readonly ProgressReporter $progress = new NullProgressReporter(),
    ) {}

    public function analyze(array $paths): AnalysisResult
    {
        $files = $this->discovery->discover($paths);

        $this->progress->start(count($files));

        $metricBags = [];
        foreach ($files as $file) {
            $this->progress->setMessage(
                'Analyzing ' . basename($file->getPathname())
            );

            try {
                $this->collector->reset();
                $ast = $this->parser->parse($file);
                $metricBags[] = $this->collector->collect($file, $ast);
            } catch (ParseException $e) {
                // Log and continue
            }

            $this->progress->advance();
        }

        $this->progress->finish();

        // Continue with aggregation...
    }
}
```

---

## CLI Integration

```php
// AnalyzeCommand
protected function configure(): void
{
    $this
        // ... existing options
        ->addOption(
            'no-progress',
            null,
            InputOption::VALUE_NONE,
            'Disable progress bar'
        );
}

protected function execute(InputInterface $input, OutputInterface $output): int
{
    $progress = $this->createProgressReporter($input, $output);

    $analyzer = $this->analyzerFactory->create(
        progress: $progress,
        // ...
    );

    // ...
}

private function createProgressReporter(
    InputInterface $input,
    OutputInterface $output
): ProgressReporter {
    // Disable for non-TTY (CI, pipes)
    if (!$output->isDecorated()) {
        return new NullProgressReporter();
    }

    // Explicit disable
    if ($input->getOption('no-progress')) {
        return new NullProgressReporter();
    }

    // Disable for quiet mode
    if ($output->getVerbosity() === OutputInterface::VERBOSITY_QUIET) {
        return new NullProgressReporter();
    }

    return new ConsoleProgressBar($output);
}
```

### Usage

```bash
# With progress (default for TTY)
bin/aimd analyze src/

# Disable progress
bin/aimd analyze src/ --no-progress

# Quiet mode (no progress)
bin/aimd analyze src/ -q
```

---

## Phases Progress

Для более детального отображения можно показывать фазы:

```
Phase 1/4: Collection
 142/500 [========>-------------------]  28%

Phase 2/4: Aggregation
 [====================================] 100%

Phase 3/4: Analysis
 Running rules...

Phase 4/4: Reporting
 Generating output...
```

### MultiPhaseProgress

```php
final class MultiPhaseProgress implements ProgressReporter
{
    private int $currentPhase = 0;
    private array $phases = [
        'Collection',
        'Aggregation',
        'Analysis',
        'Reporting',
    ];

    private ?ProgressBar $bar = null;

    public function startPhase(int $phase, int $total = 0): void
    {
        $this->currentPhase = $phase;
        $phaseName = $this->phases[$phase] ?? 'Unknown';

        $this->output->writeln(sprintf(
            "\n<info>Phase %d/%d: %s</info>",
            $phase + 1,
            count($this->phases),
            $phaseName
        ));

        if ($total > 0) {
            $this->bar = new ProgressBar($this->output, $total);
            $this->bar->start();
        }
    }

    public function finishPhase(): void
    {
        $this->bar?->finish();
        $this->bar = null;
    }
}
```

---

## Конфигурация

### YAML

```yaml
output:
  progress: true  # or false
```

---

## Тестовые случаи

```php
class ConsoleProgressBarTest extends TestCase
{
    public function testStartsProgressBar(): void
    {
        $output = new BufferedOutput();
        $output->setDecorated(true);

        $progress = new ConsoleProgressBar($output);
        $progress->start(100);

        // Progress bar should be created
        $this->assertNotNull($progress->getProgressBar());
    }

    public function testSkipsForFewFiles(): void
    {
        $output = new BufferedOutput();
        $progress = new ConsoleProgressBar($output, minFilesForProgress: 10);

        $progress->start(5);

        $this->assertNull($progress->getProgressBar());
    }

    public function testAdvancesCorrectly(): void
    {
        $output = new BufferedOutput();
        $progress = new ConsoleProgressBar($output);

        $progress->start(100);
        $progress->advance(10);

        $this->assertSame(10, $progress->getProgressBar()->getProgress());
    }

    public function testSetsMessage(): void
    {
        $output = new BufferedOutput();
        $progress = new ConsoleProgressBar($output);

        $progress->start(100);
        $progress->setMessage('Processing Foo.php');

        // Message should be set
        $this->assertSame(
            'Processing Foo.php',
            $progress->getProgressBar()->getMessage()
        );
    }
}

class NullProgressReporterTest extends TestCase
{
    public function testDoesNothing(): void
    {
        $progress = new NullProgressReporter();

        // Should not throw
        $progress->start(100);
        $progress->advance();
        $progress->setMessage('test');
        $progress->finish();

        $this->assertTrue(true);
    }
}
```

---

## Definition of Done

- [ ] `ProgressReporter` interface создан
- [ ] `ConsoleProgressBar` реализован с Symfony ProgressBar
- [ ] `NullProgressReporter` реализован
- [ ] Интеграция в `Analyzer`
- [ ] CLI опция `--no-progress`
- [ ] Auto-disable для non-TTY
- [ ] Auto-disable для quiet mode
- [ ] Unit-тесты
- [ ] `composer check` проходит
- [ ] Документация обновлена

---

## Будущие улучшения

- [ ] Multi-phase progress display
- [ ] Memory usage in progress
- [ ] ETA calculation improvements
- [ ] Spinner for indeterminate operations
