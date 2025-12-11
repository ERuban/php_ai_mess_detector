# Analysis — Оркестрация анализа

## Обзор

Analysis — оркестратор статического анализа. Реализует четырёхфазный pipeline:

1. **Collection** — сбор метрик И зависимостей в одном AST-обходе (параллелизуемая через amphp/parallel)
2. **Aggregation** — агрегация по namespace/module, построение графа зависимостей
3. **RuleExecution** — генерация violations на основе метрик и графа
4. **Reporting** — формирование отчёта (выполняется в Reporting модуле)

## Структура

```
Analysis/
├── Pipeline/                            # Оркестрация всех фаз
│   ├── AnalysisPipeline.php             # Главный оркестратор
│   └── AnalysisResult.php               # Результат анализа
│
├── Discovery/                           # Поиск файлов
│   └── FinderFileDiscovery.php
│
├── Collection/                          # Сбор данных
│   ├── FileProcessor.php                # Обработка одного файла
│   ├── CollectionOrchestrator.php       # Координация collection
│   │
│   ├── Metric/
│   │   └── CompositeCollector.php       # Объединяет visitors (unified AST traversal)
│   │
│   ├── Dependency/
│   │   ├── DependencyGraph.php          # Граф зависимостей
│   │   ├── DependencyGraphBuilder.php
│   │   ├── DependencyVisitor.php
│   │   ├── CircularDependencyDetector.php # Алгоритм Тарьяна
│   │   └── Cycle.php
│   │
│   └── Strategy/                        # Стратегии выполнения
│       ├── SequentialStrategy.php
│       ├── AmphpParallelStrategy.php
│       ├── StrategySelector.php
│       └── Serializer/                  # IgbinarySerializer, PhpSerializer
│
├── Aggregation/
│   ├── MetricAggregator.php             # Агрегация метрик по уровням
│   └── GlobalCollectorRunner.php
│
├── RuleExecution/
│   └── RuleExecutor.php
│
├── Repository/
│   └── InMemoryMetricRepository.php
│
└── Namespace_/                          # Определение namespace
    ├── ChainNamespaceDetector.php
    ├── Psr4NamespaceDetector.php
    └── TokenizerNamespaceDetector.php
```

---

## AnalysisPipeline — Главный оркестратор

Координатор всех фаз анализа.

**Публичный API:**
- `analyze(string|array $paths, ?FileDiscoveryInterface $discovery = null): AnalysisResult`

### Алгоритм

**Phase 1: Discovery**
Поиск PHP файлов через `FileDiscoveryInterface`.

**Phase 2: Collection** (параллелизуемая)
- Выбор стратегии выполнения (sequential/parallel)
- Обработка файлов через `FileProcessor`
- Сбор метрик И зависимостей в одном AST-обходе через `CompositeCollector`
- Построение графа зависимостей

**Phase 3: Aggregation**
- Агрегация метрик по уровням (method→class→namespace→project)
- Запуск global collectors

**Phase 4: RuleExecution**
- Создание `AnalysisContext` с repository, графом зависимостей и опциями правил
- Выполнение всех правил через `RuleExecutor`
- Применение фильтров (Baseline, Suppression)

**Phase 5: Результат**
Формирование и возврат `AnalysisResult`.

---

## AnalysisResult

Результат анализа.

**Поля:**
- `violations: array<Violation>`
- `filesAnalyzed: int`
- `filesSkipped: int`
- `duration: float`
- `metrics: MetricRepositoryInterface`

**Методы:**
- `hasErrors(): bool`, `hasWarnings(): bool`
- `getExitCode(): int` — 0/1/2

---

## Discovery

Поиск PHP файлов для анализа.

**FinderFileDiscovery** — реализация через Symfony Finder:
- Ищет `*.php` в указанных путях
- Сортирует по имени
- Возвращает Generator для экономии памяти

---

## Namespace Detection

### Psr4NamespaceDetector

Основная стратегия — по структуре каталогов из `composer.json`.

**Алгоритм:**
1. Загрузка маппинга из `autoload` + `autoload-dev`
2. Поиск подходящего prefix по realpath файла
3. Вычисление namespace из относительного пути

### TokenizerNamespaceDetector

Fallback — парсинг токенов файла (читает первые 4KB, ищет `T_NAMESPACE`).

### ChainNamespaceDetector

Chain of Responsibility — пробует детекторы по порядку, возвращает первый непустой результат.

---

## FileProcessor

Обработка одного PHP файла: парсинг, сбор метрик И зависимостей, cleanup памяти.

**Алгоритм:**
1. Парсинг AST (с кешированием)
2. Сбор метрик И зависимостей через `CompositeCollector` (unified AST traversal)
3. Cleanup памяти: `unset($ast)` + `gc_collect_cycles()`
4. Возврат `FileProcessingResult`

Parse exceptions перехватываются и возвращаются как `FileProcessingResult::failure()`.

---

## CollectionOrchestrator

Координирует Collection фазу: выбор стратегии выполнения, обработку файлов, регистрацию метрик.

**Алгоритм:**
1. Выполнение стратегии (sequential или parallel)
2. Для каждого файла: регистрация метрик и зависимостей в repository
3. Progress tracking
4. Возврат `CollectionResult`

---

## ExecutionStrategy

Абстракция для выбора между sequential и parallel выполнением.

### SequentialStrategy

Fallback для систем без pcntl — последовательно обрабатывает файлы.

### AmphpParallelStrategy

Реализация через `amphp/parallel`:
- Автоматический выбор транспорта (ext-parallel threads или pcntl fork)
- Оптимизированное IPC
- Поддержка igbinary/PHP serialize
- Graceful fallback

### StrategySelector

Автоматический выбор стратегии:
- amphp/parallel доступен И (ext-pcntl ИЛИ ext-parallel) → `AmphpParallelStrategy`
- Иначе → `SequentialStrategy`

### Serializer

**IgbinarySerializer** — использует `ext-igbinary` (2-5× быстрее, 50% меньше размер).
**PhpSerializer** — встроенный fallback.
**SerializerSelector** — автоматический выбор лучшего.

### Performance

**Expected speedup (1000 files):**

| Workers | Time | Speedup |
|---------|------|---------|
| 1 | 30s | 1x |
| 2 | 16s | 1.9x |
| 4 | 9s | 3.3x |
| 8 | 5s | 6x |

Speedup не линейный из-за fork overhead, IPC serialization, disk I/O contention.

---

## CompositeCollector

Объединяет visitors всех коллекторов и DependencyVisitor для единого прохода AST (unified AST traversal).

**Алгоритм:**
1. Создание NodeTraverser
2. Добавление visitors всех коллекторов + DependencyVisitor
3. **Один** обход AST
4. Сбор и merge всех MetricBag
5. Сбор зависимостей от DependencyVisitor
6. Возврат `CollectionOutput(metrics, dependencies)`

---

## MetricAggregator

Агрегирует метрики по уровням иерархии на основе `MetricDefinition` от коллекторов. Полностью generic — без хардкода имён метрик.

**Алгоритм (3 фазы):**

1. **Method → Class**: применение стратегий из `aggregations[Class_]` (результат: `ccn.sum`, `ccn.avg`, `ccn.max`)
2. **File/Class → Namespace**: применение стратегий из `aggregations[Namespace_]`
3. **Namespace → Project**: агрегация по всем namespace

**Naming convention:** `{metric}.{strategy}` (например: `ccn.sum`, `ccn.avg`, `loc.sum`)

---

## Dependency Graph

Граф зависимостей строится во время Collection phase и используется для архитектурных правил.

### DependencyGraph

Value object, представляющий граф зависимостей между классами.

**Методы:**
- `getNodes(): array<string>` — список классов
- `getDependencies(string $class): array<string>` — зависимости класса
- `getDependents(string $class): array<string>` — кто зависит от класса

**Представление:** `A → B` означает "A зависит от B" (A использует B).

### DependencyGraphBuilder

Строит граф из собранных зависимостей: группировка по классам → построение графа.

### DependencyVisitor

Собирает зависимости из AST. Интегрирован в `CompositeCollector` для unified AST traversal.

**Что считается зависимостью:**
- `use` statements, `extends`, `implements`
- Типы параметров/возвращаемых значений/свойств
- `new ClassName()`, `ClassName::method()`

### CircularDependencyDetector

Поиск циклических зависимостей с помощью **алгоритма Тарьяна** (Tarjan's SCC).

**Сложность:** O(V + E) — для проекта с 1000 классов и 5000 зависимостей это ~10ms.

### Cycle

Value object цикла зависимостей.

**Методы:**
- `getSize(): int`
- `toString(): string` — "App\A → App\B → App\A"
- `toShortString(): string` — "A → B → A"

---

## Repository

### InMemoryMetricRepository

Хранит метрики в памяти. Для больших проектов (>100K LOC) рекомендуется `SqliteStorage`.

**Ключевые методы:**
- `add(SymbolPath, MetricBag, file, line)` — добавление с автоматическим merge
- `getNamespaces()` — список namespace
- `forNamespace(string)` — символы в namespace

### SqliteStorage

Альтернативная реализация для больших проектов — хранит метрики в SQLite:
- Минимальное потребление памяти
- Персистентность между запусками
- WAL mode, 64MB cache, memory-mapped I/O

**StorageFactory** автоматически выбирает реализацию: SQLite для проектов > 1000 файлов, InMemory по умолчанию.
