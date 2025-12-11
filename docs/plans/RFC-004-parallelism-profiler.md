# RFC-004: Рефакторинг параллелизма и внутренний профайлер

## Резюме

Две связанные задачи:
1. **Рефакторинг параллелизма** — замена проблемного `pcntl_fork` + file-based IPC на `amphp/parallel` с выделением сериализации в отдельную стратегию
2. **Внутренний профайлер** — легковесный Span-based профайлер для диагностики bottlenecks

**Ожидаемый результат:** Реальное ускорение на многоядерных системах (2-4×), инструмент диагностики производительности.

## Мотивация

### Проблема параллелизма (BENCHMARKS.md)

Текущая реализация **замедляет** вместо ускорения:

| Workers | Время | Относительно sequential |
|---------|-------|------------------------|
| 1 (sequential) | 3.97s | 1.00× (baseline) |
| 2 | 4.52s | 1.14× **медленнее** |
| 4 | 5.31s | 1.34× **медленнее** |
| 8 | 6.89s | 1.74× **медленнее** |

**Причины:**
1. **Fork overhead** — создание процессов ~25-80ms per worker
2. **File-based IPC** — запись/чтение через временные файлы
3. **Serialization overhead** — `serialize()` медленный для больших структур

### Две ортогональные проблемы

Текущий код смешивает в `IpcChannel`:
- Механизм передачи данных (файлы)
- Формат сериализации (`serialize()`)

Это нарушает SRP и не позволяет оптимизировать каждую часть независимо.

### Потребность в профилировании

Без профайлера невозможно:
- Диагностировать bottlenecks
- Сравнивать стратегии (igbinary vs serialize)
- Отслеживать регрессии в CI
- Понимать, где тратится время в pipeline

## Архитектурные решения

### Часть 1: Рефакторинг параллелизма

#### Текущая архитектура (проблемная)

```
CollectionOrchestrator
        │
        ▼
ExecutionStrategyInterface
├── PcntlForkStrategy ──┬── IpcChannel (file + serialize)
└── SequentialStrategy  │
                        └── Смешивает transport и serialization
```

#### Новая архитектура

```
┌─────────────────────────────────────────────────────────────┐
│                  CollectionOrchestrator                      │
└─────────────────────────┬───────────────────────────────────┘
                          │
          ┌───────────────┴───────────────┐
          ▼                               ▼
┌─────────────────────┐         ┌─────────────────────┐
│ ExecutionStrategy   │         │ SerializerStrategy  │
│ (как параллелить)   │         │ (как сериализовать) │
├─────────────────────┤         ├─────────────────────┤
│ 1. AmphpParallel    │         │ 1. Igbinary         │
│ 2. Sequential       │         │ 2. PhpSerialize     │
└─────────────────────┘         └─────────────────────┘
```

**Transport** инкапсулирован внутри `amphp/parallel` — библиотека сама выбирает лучший (ext-parallel threads или pcntl fork с оптимизированным IPC).

#### Приоритеты выбора (автоматический fallback)

**Execution:**
1. `AmphpParallelStrategy` — если `amphp/parallel` установлен И (ext-pcntl ИЛИ ext-parallel)
2. `SequentialStrategy` — всегда доступен

**Serializer:**
1. `IgbinarySerializer` — если ext-igbinary (~2-5× быстрее, ~50% меньше размер)
2. `PhpSerializer` — всегда доступен

### Часть 2: Внутренний профайлер

#### Концепция: Span-based дерево

Вдохновлено OpenTelemetry, но без зависимостей (~150-200 строк кода).

```
analysis (0.99s)
├── discovery (0.02s)
├── parsing (0.45s)
│   ├── file:User.php (0.012s)
│   ├── file:Order.php (0.008s)
│   └── ... (270 files)
├── collection (0.32s)
│   ├── collector:cyclomatic (0.08s)
│   ├── collector:cognitive (0.12s)
│   └── ...
├── aggregation (0.05s)
├── rules (0.12s)
│   ├── rule:complexity (0.04s)
│   └── ...
└── reporting (0.03s)
```

#### Ключевые особенности

- **Древовидная структура** — вложенные spans автоматически становятся children
- **Память** — отслеживание peak memory per span
- **Категории** — группировка spans (parsing, collection, rules)
- **Lazy** — минимальный overhead когда профилирование отключено

## Контракты

### Execution Strategy

```php
namespace AiMessDetector\Analysis\Collection\Strategy;

interface ExecutionStrategyInterface
{
    /**
     * Проверяет, доступна ли стратегия в текущем окружении.
     */
    public function isAvailable(): bool;

    /**
     * Выполняет обработку файлов.
     *
     * @param list<SplFileInfo> $files
     * @param callable(SplFileInfo): mixed $processor
     * @return list<mixed>
     */
    public function execute(array $files, callable $processor): array;
}

interface ParallelCapableInterface
{
    public function setWorkerCount(int $count): void;
    public function getWorkerCount(): int;
}
```

### Serializer Strategy

```php
namespace AiMessDetector\Analysis\Collection\Strategy;

interface SerializerInterface
{
    /**
     * Проверяет, доступен ли сериализатор.
     */
    public function isAvailable(): bool;

    /**
     * Возвращает приоритет (больше = лучше).
     */
    public function getPriority(): int;

    /**
     * Сериализует данные в строку.
     */
    public function serialize(mixed $data): string;

    /**
     * Десериализует строку в данные.
     */
    public function unserialize(string $data): mixed;
}
```

### Profiler

```php
namespace AiMessDetector\Infrastructure\Profiler;

interface ProfilerInterface
{
    /**
     * Начинает новый span. Если есть активный span — новый становится его child.
     */
    public function start(string $name, ?string $category = null): void;

    /**
     * Завершает span по имени.
     *
     * @throws \RuntimeException если span не найден или уже завершён
     */
    public function stop(string $name): void;

    /**
     * Проверяет, включено ли профилирование.
     */
    public function isEnabled(): bool;

    /**
     * Возвращает корневой span (дерево).
     */
    public function getRootSpan(): ?Span;

    /**
     * Возвращает сводку по категориям.
     *
     * @return array<string, array{total: float, count: int, avg: float, memory: int}>
     */
    public function getSummary(): array;

    /**
     * Экспортирует в указанный формат.
     *
     * @param 'json'|'chrome-tracing' $format
     */
    public function export(string $format): string;
}
```

### Span (Value Object)

```php
namespace AiMessDetector\Infrastructure\Profiler;

final class Span
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $category,
        public readonly float $startTime,
        public readonly int $startMemory,
        public ?float $endTime = null,
        public ?int $endMemory = null,
        public ?Span $parent = null,
        /** @var list<Span> */
        public array $children = [],
    ) {}

    public function getDuration(): ?float
    {
        return $this->endTime !== null ? $this->endTime - $this->startTime : null;
    }

    public function getMemoryDelta(): ?int
    {
        return $this->endMemory !== null ? $this->endMemory - $this->startMemory : null;
    }

    public function isRunning(): bool
    {
        return $this->endTime === null;
    }
}
```

### NullProfiler (для production)

```php
final class NullProfiler implements ProfilerInterface
{
    public function start(string $name, ?string $category = null): void {}
    public function stop(string $name): void {}
    public function isEnabled(): bool { return false; }
    public function getRootSpan(): ?Span { return null; }
    public function getSummary(): array { return []; }
    public function export(string $format): string { return ''; }
}
```

## Структура файлов

```
src/
├── Analysis/
│   └── Collection/
│       └── Strategy/
│           ├── ExecutionStrategyInterface.php  # существует
│           ├── ParallelCapableInterface.php    # новый (выделен из ParallelStrategyInterface)
│           ├── SequentialStrategy.php          # существует (без изменений)
│           ├── AmphpParallelStrategy.php       # новый
│           ├── StrategySelector.php            # рефакторинг
│           ├── Serializer/                     # новый каталог
│           │   ├── SerializerInterface.php
│           │   ├── IgbinarySerializer.php
│           │   ├── PhpSerializer.php
│           │   └── SerializerSelector.php
│           ├── PcntlForkStrategy.php           # УДАЛИТЬ
│           └── IpcChannel.php                  # УДАЛИТЬ
│
└── Infrastructure/
    └── Profiler/                               # новый каталог
        ├── ProfilerInterface.php
        ├── Profiler.php
        ├── NullProfiler.php
        ├── Span.php
        ├── ProfilerHolder.php                  # synthetic service holder
        └── Export/
            ├── ProfileExporterInterface.php
            ├── JsonExporter.php
            └── ChromeTracingExporter.php
```

## Последовательность шагов

### Этап 1: Сериализация (низкий риск)

1. Создать `SerializerInterface`
2. Реализовать `PhpSerializer` (обёртка над `serialize()`)
3. Реализовать `IgbinarySerializer` (с проверкой `extension_loaded('igbinary')`)
4. Создать `SerializerSelector` с auto-detection
5. **Проверка:** Unit tests для сериализаторов

### Этап 2: Профайлер (низкий риск)

6. Создать `Span` value object
7. Создать `ProfilerInterface`
8. Реализовать `Profiler` с древовидной структурой
9. Реализовать `NullProfiler`
10. Создать `ProfilerHolder` (synthetic service)
11. Реализовать `JsonExporter`
12. Реализовать `ChromeTracingExporter`
13. **Проверка:** Unit tests для профайлера

### Этап 3: Интеграция профайлера (средний риск)

14. Добавить `ProfilerHolder` в `ContainerFactory`
15. Инструментировать `AnalysisPipeline` (основные фазы)
16. Инструментировать `CollectionOrchestrator`
17. Добавить CLI флаг `--profile[=FILE]`
18. Добавить вывод summary в `TextFormatter` / `TextVerboseFormatter`
19. **Проверка:** Integration test, manual CLI test

### Этап 4: amphp/parallel (высокий риск)

20. Добавить `amphp/parallel` в `composer.json` (require)
21. Создать `AmphpParallelStrategy`
22. Интегрировать `SerializerInterface` в `AmphpParallelStrategy`
23. Обновить `StrategySelector` для выбора между amphp и sequential
24. **Проверка:** Benchmark на тестовых проектах

### Этап 5: Удаление старого кода (низкий риск)

25. Удалить `PcntlForkStrategy`
26. Удалить `IpcChannel`
27. Удалить `ParallelStrategyInterface` (заменён на `ParallelCapableInterface`)
28. Обновить `WorkerCountDetector` если нужно
29. **Проверка:** `composer check`, убедиться что нет broken references

### Этап 6: Документация и финализация

30. Обновить BENCHMARKS.md с новыми результатами
31. Обновить CLAUDE.md (секция про параллелизм)
32. Обновить README.md (CLI флаги)
33. **Финальная проверка:** полный `composer check` + benchmark

## Кейсы и граничные условия

### amphp/parallel недоступен

```php
// StrategySelector
public function select(): ExecutionStrategyInterface
{
    if ($this->amphpStrategy->isAvailable()) {
        return $this->amphpStrategy;
    }

    $this->logger->info('amphp/parallel not available, falling back to sequential');
    return $this->sequentialStrategy;
}
```

### igbinary недоступен

```php
// SerializerSelector
public function select(): SerializerInterface
{
    // Сортировка по приоритету, выбор первого доступного
    foreach ($this->serializers as $serializer) {
        if ($serializer->isAvailable()) {
            return $serializer;
        }
    }

    throw new RuntimeException('No serializer available'); // не должно случиться
}
```

### Вложенные spans с одинаковыми именами

```php
$profiler->start('file');  // file#1
$profiler->start('file');  // file#2 (child of file#1)
$profiler->stop('file');   // closes file#2
$profiler->stop('file');   // closes file#1
```

**Решение:** Stack-based подход. `stop()` закрывает последний открытый span с данным именем.

### Профайлер в параллельных воркерах

Каждый воркер имеет свой экземпляр профайлера. Результаты агрегируются в parent process.

```php
// В AmphpParallelStrategy
$workerResults = $task->execute($files, $processor, $serializer);
// $workerResults содержит и данные, и профайлер spans
```

### Chrome Tracing формат

```json
{
  "traceEvents": [
    {"name": "analysis", "ph": "B", "ts": 0, "pid": 1, "tid": 1},
    {"name": "parsing", "ph": "B", "ts": 100, "pid": 1, "tid": 1},
    {"name": "parsing", "ph": "E", "ts": 500, "pid": 1, "tid": 1},
    {"name": "analysis", "ph": "E", "ts": 1000, "pid": 1, "tid": 1}
  ]
}
```

Открывается в `chrome://tracing` или [Perfetto UI](https://ui.perfetto.dev/).

## Зависимости

### Новые

```json
{
    "require": {
        "amphp/parallel": "^2.0"
    },
    "suggest": {
        "ext-igbinary": "For faster serialization in parallel processing",
        "ext-pcntl": "Required for parallel processing on Unix"
    }
}
```

### amphp/parallel транзитивные зависимости

- `amphp/amp` ^3.0
- `amphp/cache` ^2.0
- `amphp/parser` ^1.0
- `amphp/process` ^2.0
- `amphp/serialization` ^1.0
- `amphp/sync` ^2.0

**Размер:** ~500KB дополнительного кода.

## Тестовый план

### Unit tests

1. `SerializerInterface` implementations — корректность serialize/unserialize
2. `SerializerSelector` — правильный выбор по приоритету и доступности
3. `Span` — getDuration(), getMemoryDelta(), isRunning()
4. `Profiler` — древовидная структура, start/stop, categories
5. `NullProfiler` — no-op behavior
6. `JsonExporter` — корректный JSON
7. `ChromeTracingExporter` — корректный Chrome Tracing формат

### Integration tests

1. `AmphpParallelStrategy` — обработка файлов в параллель
2. Fallback на sequential когда amphp недоступен
3. Профайлер интегрирован в pipeline — spans создаются
4. CLI `--profile` — файл создаётся с корректным содержимым

### Benchmark tests

```bash
# Baseline (current)
time bin/aimd analyze /path/to/large-project --workers=1 --no-cache

# New implementation
time bin/aimd analyze /path/to/large-project --workers=4 --no-cache
```

**Ожидаемые результаты:**
- Sequential: без изменений (~3.97s)
- Parallel 4 workers: ~1.5-2.0s (улучшение 2-2.5×)

### Manual tests

1. `bin/aimd analyze src/ --profile=profile.json` — файл создаётся
2. `bin/aimd analyze src/ --profile` — выводит summary в stderr
3. Открыть Chrome Tracing export в `chrome://tracing`
4. Проверить на Windows (если есть доступ) — graceful fallback

## Definition of Done

### Часть 1: Сериализация
- [ ] `SerializerInterface` создан
- [ ] `PhpSerializer` реализован
- [ ] `IgbinarySerializer` реализован с проверкой ext-igbinary
- [ ] `SerializerSelector` выбирает лучший доступный
- [ ] Unit tests покрывают все сериализаторы

### Часть 2: Профайлер
- [ ] `Span` value object создан
- [ ] `ProfilerInterface` создан
- [ ] `Profiler` поддерживает древовидную структуру
- [ ] `NullProfiler` реализован
- [ ] `JsonExporter` создан
- [ ] `ChromeTracingExporter` создан
- [ ] Unit tests покрывают профайлер

### Часть 3: Интеграция профайлера
- [ ] `ProfilerHolder` добавлен в DI
- [ ] `AnalysisPipeline` инструментирован
- [ ] `CollectionOrchestrator` инструментирован
- [ ] CLI флаг `--profile[=FILE]` работает
- [ ] Summary выводится в TextFormatter

### Часть 4: amphp/parallel
- [ ] `amphp/parallel` добавлен в composer.json
- [ ] `AmphpParallelStrategy` реализован
- [ ] `StrategySelector` обновлён
- [ ] Benchmark показывает ускорение 2×+

### Часть 5: Cleanup
- [ ] `PcntlForkStrategy` удалён
- [ ] `IpcChannel` удалён
- [ ] Нет broken references
- [ ] `composer check` проходит

### Часть 6: Документация
- [ ] BENCHMARKS.md обновлён
- [ ] CLAUDE.md обновлён
- [ ] README.md обновлён (CLI флаги)

## Риски и митигация

| Риск | Вероятность | Влияние | Митигация |
|------|-------------|---------|-----------|
| amphp/parallel не даёт ускорения | Низкая | Высокое | Benchmark на каждом этапе, возможность отката |
| ext-igbinary не установлен у пользователей | Высокая | Низкое | Graceful fallback на serialize() |
| amphp зависимости конфликтуют | Низкая | Среднее | Проверить совместимость с Symfony 8 |
| Профайлер добавляет overhead | Средняя | Низкое | NullProfiler по умолчанию |
| Сложность отладки параллельного кода | Средняя | Среднее | Профайлер поможет диагностировать |
| Windows без ext-parallel | Высокая | Низкое | Fallback на sequential |

## Альтернативы (отклонённые)

### Оставить pcntl_fork + оптимизировать IPC

**Против:** Сокеты/shared memory добавляют сложность. amphp уже это сделал лучше.

### Использовать ReactPHP вместо amphp

**Против:** ReactPHP — event loop для async I/O, не для parallel processing. amphp/parallel специально для CPU-bound задач.

### OpenTelemetry для профайлера

**Против:** Слишком много зависимостей (~2MB), overkill для наших нужд.

### Symfony Stopwatch

**Против:** Плохо поддерживает вложенность (секции, но не дерево).

## CLI интерфейс

### Новые флаги

```bash
# Профилирование
bin/aimd analyze src/ --profile              # Выводит summary в stderr
bin/aimd analyze src/ --profile=profile.json # Экспортирует в JSON
bin/aimd analyze src/ --profile=trace.json --profile-format=chrome  # Chrome Tracing

# Сериализация (для отладки)
bin/aimd analyze src/ --serializer=php       # Принудительно PHP serialize
bin/aimd analyze src/ --serializer=igbinary  # Принудительно igbinary
```

### Вывод профайлера (summary)

```
Analyzed 270 files in 0.99s

Profile summary:
  discovery:   0.02s (  2%)
  parsing:     0.45s ( 45%)
  collection:  0.32s ( 32%)
  aggregation: 0.05s (  5%)
  rules:       0.12s ( 12%)
  reporting:   0.03s (  3%)

Peak memory: 45.2 MB
```

## Оценка

- **Сложность:** Высокая
- **Новые файлы:** ~15
- **Удаляемые файлы:** 2 (`PcntlForkStrategy`, `IpcChannel`)
- **Новые зависимости:** 1 (`amphp/parallel` + транзитивные)
- **Ожидаемое время:** 3-5 дней

## История изменений

| Дата | Изменение |
|------|-----------|
| 2025-12-11 | Создан RFC-004 |
