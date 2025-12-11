# Analysis — Оркестрация анализа

## Обзор

Analysis — оркестратор статического анализа. Реализует четырёхфазный pipeline:
1. **Collection** — сбор метрик И зависимостей в одном AST-обходе (параллелизуемая через amphp/parallel)
2. **Aggregation** — агрегация по namespace/module, построение графа зависимостей
3. **RuleExecution** — генерация violations на основе метрик и графа
4. **Reporting** — формирование отчёта

## Структура

```
Analysis/
├── Pipeline/                            # Оркестрация всех фаз
│   ├── AnalysisPipeline.php             # Главный оркестратор
│   ├── AnalysisPipelineInterface.php
│   └── AnalysisResult.php               # Результат анализа
│
├── Discovery/                           # Фаза 1: Поиск файлов
│   ├── FileDiscoveryInterface.php
│   └── FinderFileDiscovery.php
│
├── Collection/                          # Фаза 2: Сбор данных
│   ├── FileProcessor.php                # Обработка одного файла
│   ├── FileProcessorInterface.php
│   ├── FileProcessingResult.php         # Результат обработки файла
│   ├── CollectionOrchestrator.php       # Координация collection
│   ├── CollectionOrchestratorInterface.php
│   ├── CollectionResult.php             # Результат collection фазы
│   │
│   ├── Metric/                          # Сбор метрик из AST
│   │   ├── CompositeCollector.php       # Объединяет visitors
│   │   └── GlobalCollectorSorter.php    # Сортировка global collectors
│   │
│   ├── Dependency/                      # Сбор зависимостей
│   │   ├── DependencyGraph.php          # Граф зависимостей между классами
│   │   ├── DependencyGraphBuilder.php   # Построение графа из AST
│   │   ├── DependencyVisitor.php        # Visitor для сбора зависимостей (интегрирован в CompositeCollector)
│   │   ├── DependencyResolver.php       # Разрешение зависимостей
│   │   ├── CircularDependencyDetector.php # Поиск циклов (алгоритм Тарьяна)
│   │   ├── Cycle.php                    # Value object для цикла
│   │   └── Export/
│   │       ├── GraphExporterInterface.php # Интерфейс экспортёра
│   │       ├── DotExporter.php          # Экспорт в DOT формат (Graphviz)
│   │       └── DotExporterOptions.php   # Опции экспорта
│   │
│   └── Strategy/                        # Стратегии выполнения
│       ├── ExecutionStrategyInterface.php # Интерфейс стратегии
│       ├── ParallelCapableInterface.php  # Интерфейс для параллельных стратегий
│       ├── SequentialStrategy.php       # Последовательная обработка
│       ├── AmphpParallelStrategy.php    # amphp/parallel параллелизация
│       ├── StrategySelector.php         # Выбор стратегии
│       ├── WorkerCountDetector.php      # Определение количества воркеров
│       └── Serializer/                  # Сериализация данных
│           ├── SerializerInterface.php
│           ├── IgbinarySerializer.php
│           ├── PhpSerializer.php
│           └── SerializerSelector.php
│
├── Aggregation/                         # Фаза 3: Агрегация
│   ├── MetricAggregator.php             # Агрегация метрик по уровням
│   └── GlobalCollectorRunner.php        # Запуск global collectors
│
├── RuleExecution/                       # Фаза 4: Применение правил
│   ├── RuleExecutor.php                 # Выполнение всех правил
│   └── RuleExecutorInterface.php
│
├── Repository/                          # Хранение метрик
│   └── InMemoryMetricRepository.php
│
├── Namespace_/                          # Определение namespace (вспомогательное)
│   ├── ChainNamespaceDetector.php
│   ├── Psr4NamespaceDetector.php
│   └── TokenizerNamespaceDetector.php
│
└── Exception/
    └── CyclicDependencyException.php
```

---

## AnalysisPipeline — Главный оркестратор

Главный координатор всех фаз анализа. Заменяет устаревший `Analyzer`.

**Зависимости:**
- `FileDiscoveryInterface` — поиск файлов
- `CollectionOrchestratorInterface` — координация collection фазы (метрики + зависимости)
- `DependencyGraphBuilder` — построение графа зависимостей
- `MetricAggregator` — агрегация метрик
- `GlobalCollectorRunner` — запуск global collectors
- `RuleExecutorInterface` — выполнение правил
- `ConfigurationProviderInterface` — доступ к конфигурации
- `LoggerInterface` — логирование

**Публичный API:**
- `analyze(string|array $paths, ?FileDiscoveryInterface $discovery = null): AnalysisResult`

### Алгоритм analyze()

**Phase 1: Discovery**
1. Поиск PHP файлов через `FileDiscoveryInterface`
2. Логирование количества найденных файлов

**Phase 2: Collection** (параллелизуемая, unified AST traversal)
1. Делегирование в `CollectionOrchestrator::collect()`:
   - Выбор стратегии выполнения (sequential/parallel)
   - Обработка файлов через `FileProcessor`
   - Сбор метрик И зависимостей в одном AST-обходе через `CompositeCollector`
   - Регистрация метрик в repository
   - Сбор зависимостей в `CollectionResult`
2. Построение графа зависимостей через `DependencyGraphBuilder` из собранных dependencies

**Phase 3: Aggregation**
1. Агрегация метрик по уровням (method→class→namespace→project)
2. Запуск global collectors для coupling метрик

**Phase 4: RuleExecution**
1. Создание `AnalysisContext` с repository и опциями правил
2. Выполнение всех правил через `RuleExecutor`
3. Применение фильтров (Baseline, Suppression)

**Phase 5: Результат**
1. Формирование `AnalysisResult`
2. Возврат результата для Reporting (вне Pipeline)

---

## AnalysisContext

Контекст для правил — предоставляет доступ к метрикам и графу зависимостей.

> **Расположение:** `Core/Rule/AnalysisContext.php`

**Поля:**
- `metrics: MetricRepositoryInterface` — репозиторий метрик
- `dependencyGraph: ?DependencyGraph` — граф зависимостей между классами (опционально)
- `ruleOptions: array<string, RuleOptionsInterface>` — опции правил по имени

**Методы:**
- `getMetrics(): MetricRepositoryInterface`
- `getDependencyGraph(): ?DependencyGraph`
- `getRuleOptions(string $ruleName): ?RuleOptionsInterface`

Правила используют `metrics` для получения метрических данных и `dependencyGraph` для архитектурных проверок (circular dependencies, layer violations).

---

## AnalysisResult

Результат анализа.

**Поля:**
- `violations: array<Violation>`
- `filesAnalyzed: int`
- `filesSkipped: int` — файлы с ошибками парсинга
- `duration: float`
- `metrics: MetricRepositoryInterface` — для отчётов по метрикам

**Методы:**
- `hasErrors(): bool`
- `hasWarnings(): bool`
- `getExitCode(): int` — 0/1/2
- `merge(self $other): self` — для параллелизации

---

## Discovery

### FileDiscoveryInterface

**Методы:**
- `discover(string|array $paths): iterable<SplFileInfo>`

### FinderFileDiscovery

Реализация через Symfony Finder:
- Ищет `*.php` в указанных путях
- Сортирует по имени для предсказуемости
- Возвращает Generator для экономии памяти

---

## Определение Namespace

### Psr4NamespaceDetector

Основная стратегия — по структуре каталогов из `composer.json`.

**Конструктор:** `__construct(string $composerJsonPath)`

**Алгоритм:**
1. Загрузка маппинга из `autoload` + `autoload-dev`
2. Сортировка по длине пути (специфичные первыми)
3. Поиск подходящего prefix по realpath файла
4. Вычисление namespace из относительного пути

### TokenizerNamespaceDetector

Fallback — парсинг токенов файла.

**Алгоритм:**
1. Чтение первых 4KB файла
2. Токенизация через `token_get_all()`
3. Поиск `T_NAMESPACE`, сбор до `;` или `{`

### ChainNamespaceDetector

Chain of Responsibility — пробует детекторы по порядку.

**Конструктор:** `__construct(array $detectors)`

**Поведение:**
- Возвращает первый непустой результат
- Игнорирует исключения отдельных детекторов
- Сохраняется для расширяемости (config-based, cached)

---

## FileProcessor — Обработка одного файла

Отвечает за обработку одного PHP файла: парсинг, сбор метрик И зависимостей в одном AST-обходе, cleanup памяти.

**Зависимости:**
- `FileParserInterface` — парсинг AST
- `CompositeCollector` — сбор метрик + зависимостей (через интегрированный DependencyVisitor)

**Методы:**
- `process(SplFileInfo $file): FileProcessingResult`

**Алгоритм:**
1. Парсинг AST через `FileParserInterface` (с кешированием)
2. Reset коллекторов
3. Сбор метрик И зависимостей через `CompositeCollector` (unified AST traversal)
4. Извлечение method/class метрик из collectors
5. Cleanup памяти: `unset($ast)` + `gc_collect_cycles()`
6. Возврат `FileProcessingResult` (содержит metrics + dependencies)

**Обработка ошибок:** Parse exceptions перехватываются и возвращаются как `FileProcessingResult::failure()`.

---

## CollectionOrchestrator — Координация сбора

Координирует Collection фазу: выбор стратегии выполнения (sequential/parallel), обработку файлов, регистрацию метрик, сбор зависимостей.

**Зависимости:**
- `FileProcessorInterface` — обработка одного файла (метрики + зависимости)
- `StrategySelectorInterface` — выбор стратегии выполнения
- `CompositeCollector` — для derived metrics
- `ProgressReporter` — отчёт о прогрессе
- `LoggerInterface` — логирование

**Методы:**
- `collect(array $files, MetricRepositoryInterface $repository): CollectionResult`

**Алгоритм:**
1. Progress start
2. Выполнение стратегии (sequential или parallel)
3. Для каждого результата:
   - Регистрация файла в repository
   - Регистрация method/class метрик
   - Сбор зависимостей из FileProcessingResult
   - Progress advance
4. Progress finish
5. Возврат `CollectionResult` (содержит filesAnalyzed, filesSkipped, dependencies)

---

## ExecutionStrategy — Стратегии выполнения

### ExecutionStrategyInterface

Абстракция для выбора между sequential и parallel выполнением.

**Методы:**
- `execute(array $files, callable $processor, bool $canParallelize): array<FileProcessingResult>`
- `isParallelAvailable(): bool`

### SequentialStrategy

> **Расположение:** `Collection/Strategy/SequentialStrategy.php`

Fallback для Windows или систем без pcntl.

**Алгоритм:** Последовательно вызывает processor для каждого файла.

### AmphpParallelStrategy

> **Расположение:** `Collection/Strategy/AmphpParallelStrategy.php`

Реализация через библиотеку `amphp/parallel` — производственно-готовое решение для параллельной обработки.

**Плюсы:**
- Автоматический выбор лучшего транспорта (ext-parallel threads или pcntl fork)
- Оптимизированное IPC (встроенное в библиотеку)
- Поддержка различных сериализаторов (igbinary/PHP serialize)
- Graceful fallback при недоступности расширений

**Минусы:**
- Дополнительная зависимость (~500KB)
- Требует ext-pcntl или ext-parallel

**Алгоритм:**
1. Создание воркер-пула через `amphp/parallel`
2. Распределение файлов между воркерами
3. Обработка файлов в параллель с автоматической сериализацией
4. Сбор результатов от воркеров
5. Обработка ошибок и таймаутов

### StrategySelector

Выбирает оптимальную стратегию на основе доступности amphp/parallel.

**Логика:**
- amphp/parallel доступен И (ext-pcntl ИЛИ ext-parallel) → `AmphpParallelStrategy`
- Иначе → `SequentialStrategy` (fallback)

### Serializer — Стратегии сериализации

> **Расположение:** `Collection/Strategy/Serializer/`

Выделенная система сериализации данных для межпроцессного обмена.

**SerializerInterface:**
- `isAvailable(): bool` — проверка доступности
- `getPriority(): int` — приоритет выбора (выше = лучше)
- `serialize(mixed $data): string` — сериализация
- `unserialize(string $data): mixed` — десериализация

**IgbinarySerializer:**
- Использует `ext-igbinary` (если доступно)
- ~2-5× быстрее PHP serialize
- ~50% меньше размер данных
- Приоритет: 100

**PhpSerializer:**
- Встроенный PHP serialize/unserialize
- Всегда доступен (fallback)
- Приоритет: 0

**SerializerSelector:**
Автоматически выбирает лучший доступный сериализатор по приоритету.

### Конфигурация

**YAML:**
```yaml
parallel:
  enabled: true
  workers: auto  # или число (4, 8, etc.)
  min_files: 10  # минимум файлов для параллелизации
```

**CLI:**
```bash
# Автоопределение (default)
bin/aimd analyze src/

# Явное указание воркеров
bin/aimd analyze src/ --workers=8

# Отключить параллелизацию
bin/aimd analyze src/ --workers=1
```

**Авто-определение воркеров:**
- Linux: читаем `/proc/cpuinfo`
- macOS: `sysctl -n hw.ncpu`
- Fallback: 4

### Memory Considerations

Каждый воркер держит в памяти:
- PHP-Parser AST nodes
- Collected MetricBags
- Serialized result for IPC

**Решение:**
- Aggressive GC между файлами (`gc_collect_cycles()`)
- Освобождение AST после обработки (`unset($ast)`)
- Batch size limits

### Performance

**Expected speedup (1000 files):**

| Workers | Time | Speedup |
|---------|------|---------|
| 1 | 30s | 1x |
| 2 | 16s | 1.9x |
| 4 | 9s | 3.3x |
| 8 | 5s | 6x |

Speedup не линейный из-за:
- Fork overhead
- IPC serialization
- Disk I/O contention
- Memory pressure

---

## CompositeCollector — Объединение collectors

> **Расположение:** `Collection/Metric/CompositeCollector.php`

Объединяет visitors всех коллекторов и DependencyVisitor для единого прохода AST (unified AST traversal).

**Зависимости:**
- `iterable<MetricCollectorInterface>` — коллекторы метрик
- `iterable<DerivedCollectorInterface>` — derived коллекторы
- `DependencyVisitor?` — опциональный visitor для сбора зависимостей

**Методы:**
- `collect(SplFileInfo $file, array $ast): CollectionOutput` — возвращает метрики И зависимости
- `setDependencyVisitor(?DependencyVisitor $visitor): void`
- `getDependencyVisitor(): ?DependencyVisitor`
- `reset(): void`

**Алгоритм collect():**
1. Создание NodeTraverser
2. Добавление visitors всех коллекторов
3. Добавление DependencyVisitor (если установлен)
4. **Один** обход AST
5. Сбор MetricBag от каждого коллектора
6. Merge всех MetricBag в один
7. Сбор зависимостей от DependencyVisitor
8. Возврат `CollectionOutput(metrics, dependencies)`

---

## Aggregator

### MetricAggregator

Агрегирует метрики по уровням иерархии на основе `MetricDefinition` от коллекторов.
**Не содержит хардкода имён метрик** — полностью generic.

**Зависимости:**
- `iterable<MetricCollectorInterface>` — для получения MetricDefinitions

**Методы:**
- `aggregate(InMemoryMetricRepository $repository): void`

**Алгоритм (Self-Aggregating Metrics):**

1. Сбор всех `MetricDefinition` от коллекторов
2. **Phase 1: Method → Class**
   - Группировка методов по классам
   - Для каждого класса: применение стратегий из `aggregations[Class_]`
   - Результат: `ccn.sum`, `ccn.avg`, `ccn.max` в MetricBag класса
3. **Phase 2: File/Class → Namespace**
   - Для метрик с `collectedAt=File`: читаем из File-символов
   - Для метрик с `collectedAt=Method`: читаем агрегированные значения из Class-символов
   - Применение стратегий из `aggregations[Namespace_]`
   - Результат: `loc.sum`, `classCount.sum`, `ccn.avg` в MetricBag namespace
4. **Phase 3: Namespace → Project**
   - Аналогично Phase 2, но по всем namespace
   - Результат: project-level MetricBag

**Naming convention:**
```
{metric}.{strategy}

Примеры:
- ccn.sum — сумма CCN всех методов
- ccn.avg — среднее CCN
- loc.sum — суммарный LOC
- classCount.sum — количество классов
```

**Граничные случаи:**
- Пустой namespace (0 классов) — пропускается
- Класс без методов — ccn.* не записывается
- Деление на ноль в Average — возвращает 0

---

## Dependency Graph Building

### Обзор

Граф зависимостей строится во время Collection phase и используется для архитектурных правил (circular dependencies, layer violations).

### DependencyGraph

> **Расположение:** `Collection/Dependency/DependencyGraph.php`

Value object, представляющий граф зависимостей между классами.

**Методы:**
- `getNodes(): array<string>` — список всех классов
- `getEdges(): array<array{from: string, to: string}>` — список рёбер
- `getDependencies(string $class): array<string>` — классы, от которых зависит данный класс
- `getDependents(string $class): array<string>` — классы, которые зависят от данного класса

**Представление:**
```
A → B  означает "A зависит от B" (A использует B)
```

### DependencyGraphBuilder

> **Расположение:** `Collection/Dependency/DependencyGraphBuilder.php`

Строит граф из собранных зависимостей.

**Методы:**
- `build(array<Dependency> $dependencies): DependencyGraphInterface`

**Алгоритм:**
1. Группировка dependencies по классам
2. Построение графа: класс → его зависимости
3. Возврат `DependencyGraph`

### DependencyVisitor

> **Расположение:** `Collection/Dependency/DependencyVisitor.php`

Собирает зависимости из AST во время Collection фазы.
Интегрирован в `CompositeCollector` для unified AST traversal.

**Методы:**
- `setFile(string $file): void` — инициализация для нового файла
- `reset(): void` — сброс состояния
- `getDependencies(): array<Dependency>` — получить собранные зависимости

**Что считается зависимостью:**
- `use` statements
- `extends ClassName`
- `implements InterfaceName`
- Типы параметров: `function foo(Bar $bar)`
- Return types: `function foo(): Bar`
- Типы свойств: `private Bar $bar`
- `new ClassName()`
- Static calls: `ClassName::method()`
- Типы в PHPDoc (опционально)

**Интеграция в AnalysisPipeline:**

```php
public function analyze(array $paths): AnalysisResult
{
    $files = $this->discovery->discover($paths);

    // Phase 2: Collection (метрики + зависимости в одном AST-обходе)
    $collectionResult = $this->collectionOrchestrator->collect($files, $repository);
    // collectionResult.dependencies содержит все собранные зависимости

    // Построение графа из собранных зависимостей
    $graph = $this->graphBuilder->build($collectionResult->dependencies);

    // Phase 4: RuleExecution (rules могут использовать граф)
    $context = new AnalysisContext(
        metrics: $repository,
        dependencyGraph: $graph,
        ruleOptions: $this->configProvider->getRuleOptions(),
    );

    $violations = $this->ruleExecutor->execute($context);
}
```

### CircularDependencyDetector

> **Расположение:** `Collection/Dependency/CircularDependencyDetector.php`

Поиск циклических зависимостей в графе с помощью **алгоритма Тарьяна** (Tarjan's SCC).

**Методы:**
- `detect(DependencyGraphInterface $graph): array<Cycle>`

**Алгоритм (Strongly Connected Components):**
1. Для каждой непосещённой вершины запустить DFS
2. Отслеживать индексы и lowlinks
3. Использовать стек для построения SCC
4. Каждая SCC с размером > 1 — это цикл

**Сложность:** O(V + E), где V = классы, E = зависимости

**Для проекта с 1000 классов и 5000 зависимостей** — это ~10ms.

### Cycle

> **Расположение:** `Collection/Dependency/Cycle.php`

Value object, представляющий один цикл зависимостей.

**Поля:**
- `classes: array<string>` — классы в цикле
- `path: array<string>` — путь цикла (включает начальный класс в конце)

**Методы:**
- `getSize(): int` — количество классов в цикле
- `toString(): string` — "App\A → App\B → App\C → App\A"
- `toShortString(): string` — "A → B → C → A" (без namespace)

**Пример:**
```php
$cycle = new Cycle(
    classes: ['App\UserService', 'App\OrderService'],
    path: ['App\UserService', 'App\OrderService', 'App\UserService'],
);

echo $cycle->toString();
// App\UserService → App\OrderService → App\UserService

echo $cycle->toShortString();
// UserService → OrderService → UserService
```

### Использование в правилах

Правила могут получить доступ к графу через `AnalysisContext`:

```php
final class CircularDependencyRule implements RuleInterface
{
    public function analyze(AnalysisContext $context): array
    {
        $graph = $context->getDependencyGraph();
        if ($graph === null) {
            return []; // No dependency info
        }

        $cycles = $this->detector->detect($graph);

        $violations = [];
        foreach ($cycles as $cycle) {
            $severity = $cycle->getSize() <= 2
                ? Severity::Error      // Direct cycle A→B→A
                : Severity::Warning;   // Transitive cycle

            $violations[] = new Violation(
                rule: 'circular-dependency',
                message: sprintf(
                    'Circular dependency detected: %s',
                    $cycle->toShortString()
                ),
                symbolPath: SymbolPath::forClass(/*...*/),
                severity: $severity,
                context: [
                    'cycle_size' => $cycle->getSize(),
                    'full_path' => $cycle->toString(),
                ],
            );
        }

        return $violations;
    }
}
```

### Граничные случаи

- **Self-loop** (A → A): технически цикл размера 1, обычно игнорируется
- **Multiple cycles**: алгоритм находит все SCC
- **No cycles (DAG)**: возвращает пустой массив
- **Disconnected graph**: обрабатывается корректно (каждый компонент отдельно)

---

## Repository

### InMemoryMetricRepository

Реализация `MetricRepositoryInterface` — хранит метрики в памяти.

**Методы записи:**
- `add(SymbolPath $symbol, MetricBag $metrics, string $file, int $line): void`
  - При повторном добавлении для того же символа выполняется merge MetricBag

**Методы чтения:** см. `MetricRepositoryInterface` в CORE.md

**Дополнительные методы:**
- `getNamespaces(): list<string>` — список всех namespace (использует индекс, O(Ns × log Ns))
- `forNamespace(string $namespace): list<SymbolInfo>` — символы в namespace (O(1) lookup)

**Примечание:** Все уровни (Method, Class, File, Namespace, Project) хранят `MetricBag`.

**Ограничения:** Для больших проектов (>100K LOC) может потребоваться много памяти.

### SqliteStorage

> **Расположение:** `Infrastructure/Storage/SqliteStorage.php`

Реализация `StorageInterface` для больших проектов — хранит метрики в SQLite.

**Преимущества:**
- Минимальное потребление памяти
- Поддержка проектов любого размера
- Персистентность между запусками

**Оптимизации:**
- WAL mode для concurrent reads
- 64MB cache size
- Memory-mapped I/O

### StorageFactory

> **Расположение:** `Infrastructure/Storage/StorageFactory.php`

Автоматический выбор реализации на основе конфигурации.

**Логика:**
- Explicit config (`storage: sqlite` или `storage: memory`)
- Auto-detect: SQLite для проектов > 1000 файлов
- InMemory для малых проектов по умолчанию

---

## Этапы реализации

### Шаги

**Core Analysis:**
1. [ ] FileDiscoveryInterface + FinderFileDiscovery
2. [ ] Psr4NamespaceDetector
3. [ ] TokenizerNamespaceDetector
4. [ ] ChainNamespaceDetector
5. [ ] CompositeCollector
6. [ ] InMemoryMetricRepository
7. [ ] MetricAggregator
8. [ ] AnalysisContext
9. [ ] AnalysisResult
10. [ ] Analyzer

**Dependency Graph:**
11. [ ] DependencyGraph (value object)
12. [ ] DependencyGraphBuilder
13. [ ] CircularDependencyDetector (алгоритм Тарьяна)
14. [ ] Cycle (value object)
15. [ ] Интеграция графа в AnalysisContext

**Parallel Collection:**
16. [ ] ExecutionStrategyInterface
17. [ ] SequentialStrategy (fallback)
18. [ ] AmphpParallelStrategy (amphp/parallel)
19. [ ] SerializerInterface + IgbinarySerializer + PhpSerializer
20. [ ] StrategySelector (автоматический выбор)
21. [ ] Интеграция в CollectionOrchestrator

**Testing:**
22. [ ] Unit-тесты для всех компонентов
23. [ ] Integration-тесты
24. [ ] Benchmarks для параллелизации

### Definition of Done

**Core:**
- Analyzer выполняет все 4 фазы
- Метрики доступны через MetricRepository
- Агрегация работает для namespace и project
- Unit-тесты для каждого компонента
- PHPStan level 9 без ошибок

**Dependency Graph:**
- Граф строится корректно из AST
- CircularDependencyDetector находит все циклы
- Граф доступен правилам через AnalysisContext
- Тесты покрывают все граничные случаи (self-loop, multiple cycles, DAG)

**Parallel Collection:**
- ParallelCollector работает с pcntl_fork
- Graceful fallback на sequential для Windows
- Обработка ошибок (parser errors, worker crashes)
- Memory-safe (GC, batch limits)
- Benchmark показывает speedup 3-6x на 4-8 ядрах
- CLI опции: --workers, --no-parallel

---

## Граничные случаи

**Core Analysis:**
- Файл без namespace → global namespace (пустая строка)
- Файлы с ошибками парсинга → логировать, увеличить `filesSkipped`
- Пустая директория → `filesAnalyzed = 0`, пустой результат
- Один файл в namespace → агрегация всё равно выполняется
- Namespace без методов → `avgCyclomaticComplexity = 0`

**Dependency Graph:**
- Self-loop (A → A) → технически цикл, но размер 1, обычно игнорируется
- Multiple separate cycles → детектор находит все
- No cycles (DAG) → возвращает пустой массив
- Disconnected graph → обрабатывается корректно
- Class without dependencies → узел без исходящих рёбер

**Parallel Collection:**
- Слишком мало файлов (< workers * 2) → fallback на sequential
- pcntl недоступен (Windows) → автоматически использует SequentialStrategy
- Worker crash (segfault, OOM) → parent ловит через pcntl_wifsignaled
- Parser error в воркере → логируется, файл пропускается, остальные обрабатываются
- Один файл → sequential mode
- Memory pressure → aggressive GC между файлами
