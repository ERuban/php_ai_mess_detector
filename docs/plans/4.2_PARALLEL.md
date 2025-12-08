# Parallel Collection

**Этап:** 2 (Производительность)
**ID:** 2.1
**Сложность:** Высокая
**Зависимости:** Нет

---

## Обзор

Collection phase занимает 85-95% времени анализа и идеально параллелизуется — каждый файл обрабатывается независимо. Цель — 10-20x ускорение на многоядерных системах.

### Текущий pipeline

```
[File 1] → parse → collect → MetricBag
[File 2] → parse → collect → MetricBag  (последовательно!)
[File N] → parse → collect → MetricBag
           ↓
      Aggregation (последовательно, быстро)
           ↓
      Analysis (последовательно, быстро)
```

### Целевой pipeline

```
Worker 1: [File 1, File 4, File 7...] → MetricBag[]
Worker 2: [File 2, File 5, File 8...] → MetricBag[]  (параллельно!)
Worker N: [File 3, File 6, File 9...] → MetricBag[]
                    ↓
           Merge MetricBags
                    ↓
              Aggregation
```

---

## Стратегии параллелизации

### Вариант 1: pcntl_fork (рекомендуется)

**Плюсы:**
- Работает из коробки в PHP
- Shared-nothing архитектура — никаких race conditions
- Простая реализация

**Минусы:**
- Не работает на Windows
- Overhead на fork (можно минимизировать batch processing)

### Вариант 2: ext-parallel

**Плюсы:**
- Настоящие threads
- Меньше overhead

**Минусы:**
- Требует ZTS PHP
- Сложнее в настройке
- Не у всех установлен

### Решение

Используем **pcntl_fork** как primary с fallback на sequential для Windows/без pcntl.

---

## Архитектура

### Файловая структура

```
src/Infrastructure/Parallel/
├── ParallelCollector.php         # Основной координатор
├── WorkerPool.php                # Управление воркерами
├── Worker.php                    # Один воркер
├── WorkerResult.php              # Результат работы воркера
├── IpcChannel.php                # Межпроцессная коммуникация
└── Strategy/
    ├── ParallelStrategyInterface.php
    ├── PcntlForkStrategy.php     # pcntl_fork реализация
    ├── SequentialStrategy.php    # Fallback
    └── ParallelExtStrategy.php   # Опционально: ext-parallel
```

### ParallelCollector

```php
final class ParallelCollector
{
    private const DEFAULT_WORKERS = 4;

    public function __construct(
        private readonly CompositeCollector $collector,
        private readonly FileParserInterface $parser,
        private readonly ParallelStrategyInterface $strategy,
        private readonly int $workers = self::DEFAULT_WORKERS,
    ) {}

    /**
     * @param list<SplFileInfo> $files
     * @return list<MetricBag>
     */
    public function collect(array $files): array
    {
        if (count($files) < $this->workers * 2) {
            // Too few files, sequential is faster
            return $this->collectSequential($files);
        }

        $batches = $this->partition($files, $this->workers);

        return $this->strategy->execute(
            $batches,
            fn(array $batch) => $this->processBatch($batch)
        );
    }

    private function processBatch(array $files): array
    {
        $results = [];
        foreach ($files as $file) {
            $this->collector->reset();
            $ast = $this->parser->parse($file);
            $results[] = $this->collector->collect($file, $ast);
        }
        return $results;
    }

    /**
     * Partition files into N batches.
     * Distribute evenly by file size for better load balancing.
     */
    private function partition(array $files, int $n): array
    {
        // Sort by size descending for better distribution
        usort($files, fn($a, $b) => $b->getSize() <=> $a->getSize());

        $batches = array_fill(0, $n, []);
        $sizes = array_fill(0, $n, 0);

        // Greedy assignment to least loaded worker
        foreach ($files as $file) {
            $minIdx = array_keys($sizes, min($sizes))[0];
            $batches[$minIdx][] = $file;
            $sizes[$minIdx] += $file->getSize();
        }

        return $batches;
    }
}
```

### PcntlForkStrategy

```php
final class PcntlForkStrategy implements ParallelStrategyInterface
{
    public function isAvailable(): bool
    {
        return function_exists('pcntl_fork')
            && function_exists('pcntl_waitpid');
    }

    /**
     * @template T
     * @param list<list<SplFileInfo>> $batches
     * @param callable(list<SplFileInfo>): list<T> $processor
     * @return list<T>
     */
    public function execute(array $batches, callable $processor): array
    {
        $channels = [];
        $pids = [];

        foreach ($batches as $i => $batch) {
            $channel = IpcChannel::create();
            $channels[$i] = $channel;

            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Failed to fork');
            }

            if ($pid === 0) {
                // Child process
                try {
                    $result = $processor($batch);
                    $channel->send($result);
                    $channel->close();
                    exit(0);
                } catch (Throwable $e) {
                    $channel->sendError($e->getMessage());
                    exit(1);
                }
            }

            $pids[$i] = $pid;
        }

        // Parent: wait for all children and collect results
        $results = [];
        foreach ($pids as $i => $pid) {
            pcntl_waitpid($pid, $status);

            if (!pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
                $error = $channels[$i]->receiveError();
                throw new RuntimeException("Worker $i failed: $error");
            }

            $results[] = $channels[$i]->receive();
            $channels[$i]->close();
        }

        // Flatten results
        return array_merge(...$results);
    }
}
```

### IpcChannel (Межпроцессная коммуникация)

```php
final class IpcChannel
{
    private function __construct(
        private readonly string $path,
        private mixed $handle = null,
    ) {}

    public static function create(): self
    {
        $path = sys_get_temp_dir() . '/aimd_' . uniqid() . '.sock';
        return new self($path);
    }

    public function send(mixed $data): void
    {
        $serialized = serialize($data);
        file_put_contents($this->path, $serialized, LOCK_EX);
    }

    public function receive(): mixed
    {
        $serialized = file_get_contents($this->path);
        return unserialize($serialized);
    }

    public function sendError(string $message): void
    {
        $this->send(['__error__' => $message]);
    }

    public function receiveError(): ?string
    {
        $data = $this->receive();
        return $data['__error__'] ?? null;
    }

    public function close(): void
    {
        if (file_exists($this->path)) {
            unlink($this->path);
        }
    }
}
```

---

## Интеграция в Analyzer

### Модификация Analyzer

```php
final class Analyzer
{
    public function __construct(
        // ... existing deps
        private readonly ?ParallelCollector $parallelCollector = null,
    ) {}

    public function analyze(array $paths): AnalysisResult
    {
        $files = $this->discovery->discover($paths);

        // Collection phase (parallelized if available)
        if ($this->parallelCollector !== null && count($files) > 10) {
            $metricBags = $this->parallelCollector->collect($files);
        } else {
            $metricBags = $this->collectSequential($files);
        }

        // Aggregation (sequential, fast)
        $aggregated = $this->aggregator->aggregate($metricBags);

        // Analysis (sequential, fast)
        $violations = $this->ruleExecutor->execute($aggregated);

        return new AnalysisResult($violations, $aggregated);
    }
}
```

### CLI Option

```bash
# Автоопределение (default)
bin/aimd analyze src/

# Явное указание воркеров
bin/aimd analyze src/ --workers=8

# Отключить параллелизацию
bin/aimd analyze src/ --workers=1
bin/aimd analyze src/ --no-parallel
```

---

## Конфигурация

### YAML

```yaml
parallel:
  enabled: true
  workers: auto  # или число
  min_files: 10  # минимум файлов для параллелизации
```

### Авто-определение воркеров

```php
function getDefaultWorkers(): int
{
    // Linux
    if (is_readable('/proc/cpuinfo')) {
        $cpuinfo = file_get_contents('/proc/cpuinfo');
        preg_match_all('/^processor/m', $cpuinfo, $matches);
        return count($matches[0]);
    }

    // macOS
    $sysctl = shell_exec('sysctl -n hw.ncpu 2>/dev/null');
    if ($sysctl !== null) {
        return (int) trim($sysctl);
    }

    // Fallback
    return 4;
}
```

---

## Обработка ошибок

### Parser Errors

Ошибки парсинга в воркере не должны останавливать весь анализ:

```php
private function processBatch(array $files): array
{
    $results = [];
    $errors = [];

    foreach ($files as $file) {
        try {
            $this->collector->reset();
            $ast = $this->parser->parse($file);
            $results[] = $this->collector->collect($file, $ast);
        } catch (ParseException $e) {
            $errors[] = new ParseError($file->getPathname(), $e->getMessage());
            // Continue with next file
        }
    }

    return new WorkerResult($results, $errors);
}
```

### Worker Crash

Если воркер падает (segfault, OOM), родительский процесс ловит это:

```php
pcntl_waitpid($pid, $status);

if (pcntl_wifsignaled($status)) {
    $signal = pcntl_wtermsig($status);
    throw new WorkerCrashedException(
        "Worker $i killed by signal $signal"
    );
}
```

---

## Memory Considerations

### Проблема

Каждый воркер держит в памяти:
- PHP-Parser (AST nodes)
- Collected MetricBags
- Serialized result for IPC

### Решение

1. **Streaming results** — отправляем результаты по мере готовности
2. **Batch size limit** — не больше N файлов на воркер за раз
3. **Aggressive GC** — явный gc_collect_cycles() между файлами

```php
private function processBatch(array $files): array
{
    $results = [];

    foreach ($files as $file) {
        $this->collector->reset();
        $ast = $this->parser->parse($file);
        $results[] = $this->collector->collect($file, $ast);

        // Free AST memory immediately
        unset($ast);
        gc_collect_cycles();
    }

    return $results;
}
```

---

## Тестовые случаи

```php
class ParallelCollectorTest extends TestCase
{
    public function testFallsBackToSequentialForFewFiles(): void
    {
        $collector = new ParallelCollector(/* workers: 4 */);
        $files = [/* 3 files */];

        // Should use sequential, not parallel
        $result = $collector->collect($files);

        $this->assertCount(3, $result);
    }

    public function testDistributesFilesEvenly(): void
    {
        $collector = new ParallelCollector(/* workers: 2 */);
        $files = [/* 10 files of varying sizes */];

        // Check that batches are roughly equal size
    }

    public function testHandlesParserErrors(): void
    {
        // One file has syntax error
        // Others should still be processed
    }

    public function testMergesResultsCorrectly(): void
    {
        // All MetricBags from all workers merged
    }
}

class PcntlForkStrategyTest extends TestCase
{
    public function testForksCorrectNumberOfWorkers(): void;
    public function testWaitsForAllWorkers(): void;
    public function testHandlesWorkerCrash(): void;
    public function testPassesDataViaIpc(): void;
}

class IpcChannelTest extends TestCase
{
    public function testSendAndReceive(): void;
    public function testHandlesLargeData(): void;
    public function testCleansUpFile(): void;
}
```

---

## Benchmarks

### Expected Results (1000 files)

| Workers | Time | Speedup |
|---------|------|---------|
| 1 | 30s | 1x |
| 2 | 16s | 1.9x |
| 4 | 9s | 3.3x |
| 8 | 5s | 6x |

Note: Speedup не линейный из-за:
- Fork overhead
- IPC serialization
- Disk I/O contention
- Memory pressure

---

## Definition of Done

- [ ] `ParallelCollector` реализован
- [ ] `PcntlForkStrategy` реализован
- [ ] `SequentialStrategy` как fallback
- [ ] `IpcChannel` для межпроцессной коммуникации
- [ ] Интеграция в `Analyzer`
- [ ] CLI опция `--workers`
- [ ] YAML конфигурация `parallel.workers`
- [ ] Graceful handling ошибок парсинга
- [ ] Graceful handling worker crashes
- [ ] Unit-тесты для всех компонентов
- [ ] Benchmark на реальном проекте
- [ ] `composer check` проходит без ошибок
- [ ] Документация обновлена

---

## Будущие улучшения

- [ ] ext-parallel support для ZTS PHP
- [ ] Persistent worker pool (reuse between runs)
- [ ] Progress reporting from workers
- [ ] Memory limit per worker
- [ ] Adaptive worker count based on system load
