# RFC-005: Завершение реализации параллелизма и профайлера

## Статус

**Выполнен** (2025-12-11)

## Контекст

RFC-004 частично реализован. Данный RFC описывает план завершения работ.

## Цели

1. Сделать профайлер полезным (инструментировать pipeline)
2. Провести benchmark и подтвердить ускорение
3. Устранить технический долг (WorkerBootstrap, неиспользуемые сериализаторы)
4. Обновить документацию

## План действий

### Этап 1: Инструментирование pipeline профайлером (высокий приоритет)

**Цель:** При запуске `--profile` получать детальную разбивку времени по фазам.

#### 1.1 Добавить ProfilerInterface в AnalysisPipeline

```php
// src/Analysis/Pipeline/AnalysisPipeline.php
public function __construct(
    // ... existing deps
    private readonly ProfilerInterface $profiler = new NullProfiler(),
) {}

public function analyze(...): AnalysisResult
{
    $this->profiler->start('analysis', 'pipeline');

    // Phase 1: Discovery
    $this->profiler->start('discovery', 'pipeline');
    $files = iterator_to_array($discovery->discover($paths), false);
    $this->profiler->stop('discovery');

    // Phase 2: Collection
    $this->profiler->start('collection', 'pipeline');
    $collectionResult = $this->collectionOrchestrator->collect(...);
    $this->profiler->stop('collection');

    // Phase 3: Aggregation
    $this->profiler->start('aggregation', 'pipeline');
    $this->aggregator->aggregate($repository);
    $this->globalCollectorRunner->run($graph, $repository);
    $this->profiler->stop('aggregation');

    // Phase 4: Rules
    $this->profiler->start('rules', 'pipeline');
    $violations = $this->ruleExecutor->execute($context);
    $this->profiler->stop('rules');

    $this->profiler->stop('analysis');

    return new AnalysisResult(...);
}
```

#### 1.2 Обновить DI для инъекции ProfilerInterface

- Добавить алиас `ProfilerInterface` → `ProfilerHolder::get()`
- Или использовать `DelegatingProfiler` аналогично `DelegatingLogger`

#### 1.3 Опционально: инструментировать CollectionOrchestrator

```php
// Для детализации времени на файл
$this->profiler->start('file:' . basename($file->getPathname()), 'collection');
$result = $processor($file);
$this->profiler->stop('file:' . basename($file->getPathname()));
```

**Deliverables:**
- [ ] `AnalysisPipeline` инструментирован spans для 4 фаз
- [ ] `DelegatingProfiler` создан (или альтернатива)
- [ ] DI обновлён
- [ ] Тест: `bin/aimd analyze src/ --profile` показывает разбивку по фазам

---

### Этап 2: Benchmark (высокий приоритет)

**Цель:** Подтвердить, что amphp даёт ускорение, и обновить BENCHMARKS.md.

#### 2.1 Тестовые сценарии

```bash
# Baseline: sequential
time bin/aimd analyze src/ --workers=1 --no-cache

# Parallel: 2 workers
time bin/aimd analyze src/ --workers=2 --no-cache

# Parallel: 4 workers
time bin/aimd analyze src/ --workers=4 --no-cache

# Parallel: auto (0)
time bin/aimd analyze src/ --workers=0 --no-cache
```

#### 2.2 Метрики для сбора

- Общее время выполнения
- Время по фазам (из профайлера)
- Peak memory
- Количество обработанных файлов

#### 2.3 Тестовые проекты

1. `ai-mess-detector/src/` (~270 файлов) — малый
2. Внешний проект среднего размера (~1000 файлов) — средний
3. Внешний проект большого размера (~5000 файлов) — большой

**Deliverables:**
- [ ] Результаты benchmark записаны
- [ ] BENCHMARKS.md обновлён с новыми данными
- [ ] Определён оптимальный порог `DEFAULT_MIN_FILES_FOR_PARALLEL`

---

### Этап 3: Решение проблемы WorkerBootstrap (средний приоритет)

**Проблема:** Hardcoded список коллекторов в `WorkerBootstrap::createCollectors()`.

#### Вариант A: Передача конфигурации через Task

```php
// FileProcessingTask
public function __construct(
    private readonly string $filePath,
    private readonly string $projectRoot,
    private readonly ?string $cacheDir,
    /** @var list<class-string<MetricCollectorInterface>> */
    private readonly array $collectorClasses, // NEW
) {}
```

**Pros:** Гибко, синхронизировано с DI.
**Cons:** Увеличивает размер сериализуемых данных.

#### Вариант B: Генерация WorkerBootstrap при build

```php
// Скрипт генерации на основе ContainerFactory
// Запускается при composer dump-autoload
```

**Pros:** Минимальный overhead.
**Cons:** Сложнее в поддержке.

#### Вариант C: Оставить как есть + документация

Добавить в CLAUDE.md инструкцию:
> При добавлении нового коллектора, не забудь добавить его в `WorkerBootstrap::createCollectors()`

**Pros:** Минимальные изменения.
**Cons:** Риск рассинхронизации.

**Рекомендация:** Вариант A (передача через Task).

**Deliverables:**
- [ ] Выбран вариант решения
- [ ] Реализовано
- [ ] Тесты обновлены

---

### Этап 4: Cleanup сериализаторов (средний приоритет)

**Проблема:** `src/Infrastructure/Parallel/Serializer/` не используется.

#### Варианты

1. **Удалить** — если нет применения
2. **Использовать для кеширования** — `FileCache` может использовать igbinary
3. **Оставить для будущего** — если планируется кастомная сериализация

#### Анализ: использует ли FileCache сериализацию?

```php
// FileCache::set()
$serialized = serialize($data); // PHP serialize, не наш SerializerInterface
```

**Рекомендация:**
- Если FileCache может выиграть от igbinary — интегрировать SerializerInterface
- Иначе — удалить неиспользуемый код

**Deliverables:**
- [ ] Принято решение
- [ ] Реализовано (удаление или интеграция)

---

### Этап 5: Документация (низкий приоритет)

#### 5.1 CLAUDE.md

- Обновить структуру проекта (Profiler, Parallel)
- Добавить секцию про параллелизм
- Добавить инструкцию по WorkerBootstrap (если не исправлено)

#### 5.2 README.md

- Добавить CLI флаги `--profile`, `--profile-format`
- Обновить секцию про `--workers`

#### 5.3 src/Infrastructure/Profiler/README.md

- Создать документацию по использованию профайлера

**Deliverables:**
- [ ] CLAUDE.md обновлён
- [ ] README.md обновлён
- [ ] Profiler README создан

---

### Этап 6: Unit tests (низкий приоритет)

#### 6.1 Profiler tests

- `ProfilerTest` — start/stop, nested spans, getSummary
- `SpanTest` — getDuration, getMemoryDelta, isRunning
- `JsonExporterTest` — корректный JSON
- `ChromeTracingExporterTest` — корректный формат

#### 6.2 AmphpParallelStrategy tests

- `AmphpParallelStrategyTest` — isAvailable, execute, fallback

**Deliverables:**
- [ ] Unit tests для Profiler
- [ ] Unit tests для AmphpParallelStrategy

---

## Definition of Done

- [x] `bin/aimd analyze src/ --profile` показывает разбивку по фазам (discovery, collection, aggregation, rules)
- [x] Benchmark подтверждает ускорение при parallel (до 1.87×)
- [x] BENCHMARKS.md обновлён с новыми результатами
- [ ] WorkerBootstrap синхронизирован с DI (отложено — документация добавлена)
- [ ] Неиспользуемый код удалён или интегрирован (отложено)
- [x] Документация обновлена
- [x] `composer check` проходит

## Оценка трудозатрат

| Этап | Сложность | Оценка |
|------|-----------|--------|
| 1. Инструментирование pipeline | Средняя | 2-3 часа |
| 2. Benchmark | Низкая | 1-2 часа |
| 3. WorkerBootstrap | Средняя | 2-4 часа |
| 4. Cleanup сериализаторов | Низкая | 0.5-1 час |
| 5. Документация | Низкая | 1-2 часа |
| 6. Unit tests | Средняя | 2-3 часа |

**Итого:** 8-15 часов

## Риски

| Риск | Вероятность | Митигация |
|------|-------------|-----------|
| Benchmark не показывает ускорения | Средняя | Профилирование для выявления bottleneck |
| WorkerBootstrap сложно синхронизировать | Низкая | Документация как fallback |
| Сериализаторы нужны для чего-то | Низкая | Анализ перед удалением |

---

## Чеклист

### Этап 1: Инструментирование pipeline профайлером

- [ ] Создать `DelegatingProfiler` (аналогично `DelegatingLogger`)
- [ ] Создать `ProfilerHolder` synthetic service
- [ ] Добавить `ProfilerInterface` зависимость в `AnalysisPipeline`
- [ ] Инструментировать фазу `discovery` в `AnalysisPipeline`
- [ ] Инструментировать фазу `collection` в `AnalysisPipeline`
- [ ] Инструментировать фазу `aggregation` в `AnalysisPipeline`
- [ ] Инструментировать фазу `rules` в `AnalysisPipeline`
- [ ] Обновить DI в `ContainerFactory`
- [ ] Проверить: `bin/aimd analyze src/ --profile` показывает разбивку по фазам

### Этап 2: Benchmark

- [ ] Запустить benchmark: sequential (`--workers=1`)
- [ ] Запустить benchmark: 2 workers (`--workers=2`)
- [ ] Запустить benchmark: 4 workers (`--workers=4`)
- [ ] Запустить benchmark: auto (`--workers=0`)
- [ ] Записать результаты в BENCHMARKS.md
- [ ] Сравнить с результатами старой pcntl_fork реализации
- [ ] Определить оптимальный порог `DEFAULT_MIN_FILES_FOR_PARALLEL`

### Этап 3: Решение проблемы WorkerBootstrap

- [ ] Выбрать вариант решения (A: через Task / B: генерация / C: документация)
- [ ] Если вариант A: обновить `FileProcessingTask` для приёма списка коллекторов
- [ ] Если вариант A: обновить `WorkerBootstrap` для использования переданного списка
- [ ] Если вариант A: обновить `AmphpParallelStrategy` для передачи коллекторов
- [ ] Если вариант C: добавить инструкцию в CLAUDE.md
- [ ] Проверить: parallel режим работает с обновлённым кодом

### Этап 4: Cleanup сериализаторов

- [ ] Проверить, использует ли `FileCache` сериализацию
- [ ] Принять решение: удалить или интегрировать
- [ ] Если удалять: удалить `src/Infrastructure/Parallel/Serializer/`
- [ ] Если интегрировать: обновить `FileCache` для использования `SerializerInterface`
- [ ] Обновить тесты

### Этап 5: Документация

- [ ] Обновить CLAUDE.md: структура проекта (Profiler, Parallel)
- [ ] Обновить CLAUDE.md: секция про параллелизм
- [ ] Обновить CLAUDE.md: инструкция по WorkerBootstrap (если вариант C)
- [ ] Обновить README.md: CLI флаги `--profile`, `--profile-format`
- [ ] Обновить README.md: секция про `--workers`
- [ ] Создать `src/Infrastructure/Profiler/README.md`

### Этап 6: Unit tests

- [ ] Создать `tests/Unit/Infrastructure/Profiler/ProfilerTest.php`
- [ ] Создать `tests/Unit/Core/Profiler/SpanTest.php`
- [ ] Создать `tests/Unit/Infrastructure/Profiler/Export/JsonExporterTest.php`
- [ ] Создать `tests/Unit/Infrastructure/Profiler/Export/ChromeTracingExporterTest.php`
- [ ] Создать `tests/Unit/Infrastructure/Parallel/Strategy/AmphpParallelStrategyTest.php`

### Финальная валидация

- [ ] `composer test` — все тесты проходят
- [ ] `composer phpstan` — нет ошибок
- [ ] `composer deptrac` — архитектурные правила соблюдены
- [ ] `bin/aimd analyze src/` — dogfooding работает
- [ ] Parallel режим даёт ускорение (benchmark подтверждён)

---

## История изменений

| Дата | Изменение |
|------|-----------|
| 2025-12-11 | Создан RFC-005 |
| 2025-12-11 | Добавлен чеклист |
