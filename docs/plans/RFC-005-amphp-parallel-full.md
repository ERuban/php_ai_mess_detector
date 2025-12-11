# RFC-005: Полная реализация AmphpParallelStrategy

## Статус
**Предложен** — follow-up к RFC-004 (Parallelism Refactoring & Internal Profiler)

## Контекст

RFC-004 создал MVP `AmphpParallelStrategy` с fallback на sequential выполнение.
Это было осознанное решение из-за сложности инициализации DI-контейнера в воркерах.

Текущее состояние:
- `AmphpParallelStrategy` существует, но использует sequential fallback
- Зависимость `amphp/parallel` добавлена
- `SerializerInterface` готов для сериализации данных между процессами
- Профайлер готов для диагностики производительности

## Цели

1. **Реализовать настоящую параллельную обработку** через `amphp/parallel`
2. **Достичь ускорения 2-4×** на многоядерных системах
3. **Обеспечить корректную изоляцию** состояния между воркерами
4. **Сохранить fallback** на sequential при недоступности параллелизма

## Ожидаемые результаты

| Метрика | Sequential | Parallel (4 workers) | Улучшение |
|---------|------------|---------------------|-----------|
| 100 файлов | ~1s | ~0.4s | 2.5× |
| 1000 файлов | ~10s | ~3s | 3.3× |
| 5000 файлов | ~50s | ~15s | 3.3× |

## Технические сложности

### 1. Инициализация DI в воркерах

**Проблема:** `amphp/parallel` воркеры — это отдельные PHP процессы. Они не имеют доступа к DI-контейнеру родительского процесса.

**Решение:**
```
┌─────────────────┐     ┌─────────────────────┐
│  Parent Process │     │  Worker Process     │
├─────────────────┤     ├─────────────────────┤
│ DI Container    │     │ Bootstrap:          │
│ AnalysisPipeline│────>│ - Load autoload.php │
│ CompositeCollect│     │ - Create Container  │
│                 │     │ - Get FileProcessor │
└─────────────────┘     └─────────────────────┘
```

**Варианты:**

A. **Bootstrap file** — каждый воркер загружает свой DI-контейнер
   - Плюсы: Полная изоляция, чистый старт
   - Минусы: Overhead на создание контейнера (~50-100ms на воркер)

B. **Closure serialization** — использовать `opis/closure` для сериализации callable
   - Плюсы: Не нужен bootstrap
   - Минусы: Сложность с DI-зависимостями в closure

C. **Task class** — создать сериализуемый Task объект
   - Плюсы: Явный контракт, легко тестировать
   - Минусы: Нужно передавать все зависимости явно

**Рекомендация:** Вариант C (Task class) как наиболее чистый и предсказуемый.

### 2. Сериализация данных

**Проблема:** Нужно передавать данные между parent и worker процессами.

**Что передаётся:**
- `SplFileInfo` (путь к файлу) → worker
- `MetricBag` (результат анализа) ← worker
- Конфигурация (опции правил) → worker

**Решение:** Использовать `SerializerInterface` из RFC-004:
```php
// Parent -> Worker
$serialized = $serializer->serialize([
    'file' => $file->getPathname(),
    'config' => $configSnapshot,
]);

// Worker -> Parent
$result = $serializer->unserialize($workerResponse);
```

### 3. Агрегация метрик из воркеров

**Проблема:** Каждый воркер возвращает `MetricBag`. Нужно агрегировать в общий `InMemoryMetricRepository`.

**Решение:**
```php
$futures = [];
foreach ($chunks as $chunk) {
    $futures[] = $pool->submit(new FileProcessingTask($chunk));
}

$results = await($futures);

foreach ($results as $metricBags) {
    foreach ($metricBags as $metricBag) {
        $repository->register($metricBag);
    }
}
```

### 4. Dependency Collection

**Проблема:** `DependencyCollector` собирает глобальный граф зависимостей. При параллельной обработке нужна синхронизация.

**Решение:** Отключать параллелизм при наличии `DependencyCollector`:
```php
// Уже реализовано в CollectionOrchestrator
$canParallelize = $dependencyCollector === null;
```

Альтернатива (для будущего): собирать локальные графы в воркерах и мержить в parent.

## План реализации

### Этап 1: FileProcessingTask

**Файлы:**
- `src/Analysis/Collection/Strategy/Parallel/FileProcessingTask.php`

**Контракт:**
```php
final class FileProcessingTask implements Task
{
    public function __construct(
        private readonly string $filePath,
        private readonly string $projectRoot,
    ) {}

    public function run(Channel $channel, Cancellation $cancellation): mixed
    {
        // Bootstrap minimal DI
        // Parse file
        // Collect metrics
        // Return MetricBag[]
    }
}
```

**DoD:**
- [ ] Task class создан
- [ ] Bootstrap загружает autoload и создаёт FileProcessor
- [ ] Unit test для Task

### Этап 2: Worker Bootstrap

**Файлы:**
- `src/Analysis/Collection/Strategy/Parallel/WorkerBootstrap.php`

**Логика:**
```php
final class WorkerBootstrap
{
    private static ?FileProcessor $processor = null;

    public static function getProcessor(): FileProcessor
    {
        if (self::$processor === null) {
            // Create minimal container for metrics collection only
            self::$processor = self::createProcessor();
        }
        return self::$processor;
    }
}
```

**DoD:**
- [ ] Bootstrap создаёт FileProcessor с CompositeCollector
- [ ] Collector'ы инициализируются корректно
- [ ] Кеш AST работает в воркерах

### Этап 3: Реализация execute()

**Файл:** `src/Analysis/Collection/Strategy/AmphpParallelStrategy.php`

**Логика:**
```php
public function execute(array $files, callable $processor, bool $canParallelize = true): array
{
    if (!$canParallelize || count($files) < $this->minFilesForParallel) {
        return $this->executeSequential($files, $processor);
    }

    $pool = new ContextWorkerPool($this->workerCount);
    $futures = [];

    foreach (array_chunk($files, $this->chunkSize) as $chunk) {
        foreach ($chunk as $file) {
            $futures[] = $pool->submit(
                new FileProcessingTask($file->getPathname(), $this->projectRoot)
            );
        }
    }

    $results = await($futures);
    $pool->shutdown();

    return array_merge(...$results);
}
```

**DoD:**
- [ ] Параллельная обработка работает
- [ ] Результаты корректно агрегируются
- [ ] Graceful shutdown pool

### Этап 4: Оптимизация

**Параметры:**
- `minFilesForParallel` — минимум файлов для параллелизма (default: 10)
- `chunkSize` — файлов на один task (default: 5)
- `workerCount` — количество воркеров (default: CPU cores)

**Профилирование:**
- Добавить spans для каждого воркера
- Измерить overhead на bootstrap
- Benchmark на реальных проектах

**DoD:**
- [ ] Параметры настраиваются через CLI/конфиг
- [ ] Профайлер показывает время каждого воркера
- [ ] BENCHMARKS.md обновлён с реальными данными

### Этап 5: Тестирование

**Файлы:**
- `tests/Unit/Analysis/Collection/Strategy/AmphpParallelStrategyTest.php`
- `tests/Integration/Parallel/ParallelProcessingTest.php`

**Тесты:**
- [ ] Unit: isAvailable(), setWorkerCount()
- [ ] Unit: fallback на sequential
- [ ] Integration: обработка 100 файлов параллельно
- [ ] Integration: корректность метрик при параллелизме
- [ ] Integration: benchmark vs sequential

## Альтернативные подходы

### ReactPHP вместо amphp/parallel

ReactPHP использует event loop, но не настоящий параллелизм (single-threaded).
Не подходит для CPU-bound задач (парсинг AST).

### Swoole

Требует специфическое расширение, не совместимо со всеми окружениями.
Избыточно для нашей задачи.

### pcntl_fork напрямую

Уже пробовали в RFC-004 — проблемы с:
- Сложностью IPC
- Zombie processes
- Сигналами

amphp/parallel абстрагирует эти проблемы.

## Риски

| Риск | Вероятность | Влияние | Митигация |
|------|-------------|---------|-----------|
| Overhead bootstrap > выигрыш | Средняя | Высокое | Threshold minFilesForParallel |
| Memory issues в воркерах | Низкая | Среднее | Ограничить chunk size |
| Deadlocks при shutdown | Низкая | Высокое | Timeout + graceful shutdown |

## Критерии успеха

1. **Производительность:** ≥2× ускорение на 4-core системе при ≥100 файлах
2. **Корректность:** Результаты идентичны sequential режиму
3. **Надёжность:** Graceful degradation при ошибках в воркерах
4. **Observability:** Профайлер показывает breakdown по воркерам

## Зависимости

- RFC-004 ✅ (выполнен)
- amphp/parallel ^2.0 ✅ (установлен)
- SerializerInterface ✅ (реализован)
- ProfilerInterface ✅ (реализован)

## Оценка трудозатрат

| Этап | Оценка |
|------|--------|
| FileProcessingTask | 4h |
| WorkerBootstrap | 4h |
| execute() реализация | 6h |
| Оптимизация | 4h |
| Тестирование | 6h |
| **Итого** | **~24h** |

## Ссылки

- [amphp/parallel documentation](https://amphp.org/parallel/)
- [RFC-004: Parallelism Refactoring & Internal Profiler](RFC-004-parallelism-profiler.md)
- [PHP parallel extension](https://www.php.net/manual/en/book.parallel.php)
