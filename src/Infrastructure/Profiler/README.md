# Profiler — Инструментирование производительности

Span-based профайлер для измерения производительности pipeline анализа.

## Архитектура

```
Core/Profiler/
├── ProfilerInterface.php    # Контракт профайлера
├── NullProfiler.php         # No-op реализация (по умолчанию)
├── ProfilerHolder.php       # Holder для runtime-конфигурации
└── Span.php                 # Value object для одного измерения

Infrastructure/Profiler/
├── Profiler.php             # Рабочая реализация
└── Export/
    ├── ProfileExporterInterface.php
    ├── JsonExporter.php          # Экспорт в JSON
    └── ChromeTracingExporter.php # Экспорт для Chrome DevTools
```

## Основные концепции

### ProfilerInterface

```php
interface ProfilerInterface
{
    public function start(string $name, string $category = 'default'): void;
    public function stop(string $name): void;
    public function isEnabled(): bool;
    public function getSummary(): array;
    public function getSpans(): array;
    public function export(string $format): string;
}
```

### Span

Каждый `start()`/`stop()` создаёт `Span` — запись об одном измерении:
- `name` — имя операции (например, `collection`, `aggregation`)
- `category` — категория (например, `pipeline`, `file`)
- `startTime` — время начала в миллисекундах
- `duration` — длительность в миллисекундах
- `memoryStart` / `memoryPeak` — использование памяти

### ProfilerHolder

Holder pattern для позднего связывания. Позволяет переключить профайлер в runtime:

```php
// DI регистрирует NullProfiler по умолчанию
$holder = new ProfilerHolder();

// CLI включает профайлер при --profile
if ($input->getOption('profile')) {
    $holder->set(new Profiler());
}

// Pipeline использует текущий профайлер
$profiler = $holder->get();
$profiler->start('collection', 'pipeline');
```

## Использование

### CLI флаги

```bash
# Вывод summary в stderr
bin/aimd analyze src/ --profile

# Экспорт в JSON файл
bin/aimd analyze src/ --profile=profile.json

# Экспорт в Chrome Tracing формат
bin/aimd analyze src/ --profile=trace.json --profile-format=chrome-tracing
```

### Вывод summary

```
Profile summary:
  analysis       : 0.452s ( 50%) | 18.0 MB  | 1x
  collection     : 0.394s ( 44%) | 16.0 MB  | 1x
  discovery      : 0.029s (  3%) | 0.0 B    | 1x
  aggregation    : 0.019s (  2%) | 0.0 B    | 1x
  rules          : 0.005s (  1%) | 0.0 B    | 1x
  dependency     : 0.002s (  0%) | 0.0 B    | 1x
  global         : 0.002s (  0%) | 2.0 MB   | 1x
Peak memory: 32.0 MB
```

### Chrome Tracing

Экспортированный `trace.json` можно открыть в:
- Chrome DevTools (chrome://tracing)
- Perfetto (ui.perfetto.dev)

Формат соответствует [Chrome Trace Event Format](https://docs.google.com/document/d/1CvAClvFfyA5R-PhYUmn5OOQtYMH4h6I0nSsKchNAySU).

## Инструментирование Pipeline

`AnalysisPipeline` автоматически инструментирует основные фазы:

```php
// Phase 1: Discovery
$profiler->start('discovery', 'pipeline');
$files = iterator_to_array($discovery->discover($paths), false);
$profiler->stop('discovery');

// Phase 2: Collection (самая долгая фаза)
$profiler->start('collection', 'pipeline');
$collectionResult = $this->collectionOrchestrator->collect(...);
$profiler->stop('collection');

// Phase 3: Aggregation
$profiler->start('aggregation', 'pipeline');
$this->aggregator->aggregate($repository);
$profiler->stop('aggregation');

// Phase 4: Global collectors
$profiler->start('global', 'pipeline');
$this->globalCollectorRunner->run($graph, $repository);
$profiler->stop('global');

// Phase 5: Rule execution
$profiler->start('rules', 'pipeline');
$violations = $this->ruleExecutor->execute($context);
$profiler->stop('rules');
```

## Добавление инструментирования

Для добавления профилирования в новый компонент:

1. Получи ProfilerHolder через DI
2. Используй `$profiler->start()` и `$profiler->stop()`

```php
class MyService
{
    public function __construct(
        private readonly ProfilerHolder $profilerHolder,
    ) {}

    public function doWork(): void
    {
        $profiler = $this->profilerHolder->get();

        $profiler->start('my-operation', 'my-category');
        // ... работа ...
        $profiler->stop('my-operation');
    }
}
```

## Форматы экспорта

### JSON

```json
{
  "spans": [
    {
      "name": "collection",
      "category": "pipeline",
      "start_time": 1234567890.123,
      "duration": 394.5,
      "memory_start": 16777216,
      "memory_peak": 33554432
    }
  ],
  "summary": {
    "collection": {
      "total": 394.5,
      "count": 1,
      "avg": 394.5,
      "memory": 16777216
    }
  },
  "peak_memory": 33554432
}
```

### Chrome Tracing

```json
{
  "traceEvents": [
    {
      "name": "collection",
      "cat": "pipeline",
      "ph": "X",
      "ts": 1234567890123,
      "dur": 394500,
      "pid": 1,
      "tid": 1
    }
  ]
}
```

## Definition of Done

- [x] `ProfilerInterface` в `Core/Profiler/`
- [x] `NullProfiler` — no-op реализация
- [x] `Profiler` — рабочая реализация
- [x] `Span` — value object для измерений
- [x] `ProfilerHolder` — holder для runtime
- [x] JSON экспортёр
- [x] Chrome Tracing экспортёр
- [x] CLI флаги `--profile`, `--profile-format`
- [x] Инструментирование `AnalysisPipeline`
- [x] Unit tests

## Связанные компоненты

- [AnalysisPipeline](../../Analysis/Pipeline/) — основной потребитель профайлера
- [AnalyzeCommand](../Console/Command/) — CLI интеграция
