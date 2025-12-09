# Analysis — Оркестрация анализа

## Обзор

Analysis — оркестратор статического анализа. Реализует четырёхфазный pipeline:
1. **Collection** — сбор метрик (параллелизуемая, опционально через pcntl_fork)
2. **Aggregation** — агрегация по namespace/module, построение графа зависимостей
3. **Analysis** — генерация violations на основе метрик и графа
4. **Reporting** — формирование отчёта

## Структура

```
Analysis/
├── Analyzer.php                         # Главный оркестратор
├── AnalysisResult.php                   # Результат анализа
│
├── Discovery/                           # Поиск файлов
│   ├── FileDiscoveryInterface.php
│   └── FinderFileDiscovery.php
│
├── Namespace_/                          # Определение namespace
│   ├── Psr4NamespaceDetector.php
│   ├── TokenizerNamespaceDetector.php
│   └── ChainNamespaceDetector.php
│
├── Collector/                           # Сбор метрик
│   └── CompositeCollector.php
│
├── Aggregator/                          # Агрегация метрик
│   └── MetricAggregator.php
│
├── DependencyGraph/                     # Граф зависимостей
│   ├── DependencyGraph.php              # Граф зависимостей между классами
│   ├── DependencyGraphBuilder.php       # Построение графа из AST
│   ├── CircularDependencyDetector.php   # Поиск циклов (алгоритм Тарьяна)
│   └── Cycle.php                        # Value object для цикла
│
└── Repository/                          # Хранение метрик
    └── InMemoryMetricRepository.php
```

**Infrastructure/Parallel/** (для параллельной обработки):
```
Infrastructure/Parallel/
├── ParallelCollector.php                # Координатор параллельного сбора
├── WorkerPool.php                       # Управление воркерами
├── Worker.php                           # Один воркер
├── WorkerResult.php                     # Результат работы воркера
├── IpcChannel.php                       # Межпроцессная коммуникация
└── Strategy/
    ├── ParallelStrategyInterface.php
    ├── PcntlForkStrategy.php            # pcntl_fork реализация
    ├── SequentialStrategy.php           # Fallback для Windows
    └── ParallelExtStrategy.php          # [PLANNED] ext-parallel
```

---

## Analyzer

Главный оркестратор — координирует все фазы анализа.

**Зависимости:**
- `FileDiscoveryInterface` — поиск файлов
- `FileParserInterface` — парсинг AST
- `NamespaceDetectorInterface` — определение namespace
- `iterable<MetricCollectorInterface>` — коллекторы метрик
- `iterable<RuleInterface>` — правила анализа
- `MetricAggregator` — агрегация

**Публичный API:**
- `analyze(string|array $paths): AnalysisResult`

### Алгоритм analyze()

**Phase 1: Collection** (параллелизуемая)
1. Discovery файлов через `FileDiscoveryInterface`
2. Выбор стратегии сбора:
   - Если `ParallelCollector` доступен и файлов достаточно → параллельный сбор
   - Иначе → последовательный сбор
3. Для каждого файла (в воркере или главном процессе):
   - Парсинг AST (с кешированием)
   - Определение namespace
   - Обход AST через `CompositeCollector`
   - Сбор `MetricBag` для файла/классов/методов
4. Сохранение метрик в `MetricRepository`

**Phase 2: Aggregation**
1. Группировка метрик по namespace
2. Расчёт агрегированных метрик (avg, sum, max, count)
3. Построение иерархии модулей (если настроено)
4. Агрегация на уровне проекта
5. Построение графа зависимостей через `DependencyGraphBuilder`

**Phase 3: Analysis**
1. Создание `AnalysisContext` с `MetricRepository` и `DependencyGraph`
2. Для каждого правила:
   - Проверка `isEnabled()`
   - Вызов `analyze(context)`
   - Сбор violations
3. Применение фильтров (Baseline, Suppression)

**Phase 4: Reporting**
1. Формирование `AnalysisResult`
2. Передача форматтеру (вне Analyzer)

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

## Collector

### CompositeCollector

Объединяет visitors всех коллекторов для единого прохода AST.

**Зависимости:**
- `iterable<MetricCollectorInterface>` — коллекторы

**Методы:**
- `collect(SplFileInfo $file, array $ast, string $namespace): MetricBag`
- `reset(): void`

**Алгоритм collect():**
1. Создание NodeTraverser
2. Добавление visitors всех коллекторов
3. Обход AST
4. Сбор MetricBag от каждого коллектора
5. Merge всех MetricBag в один

---

## Parallel Collection

### Обзор

Collection phase занимает 85-95% времени анализа и идеально параллелизуется — каждый файл обрабатывается независимо. Параллелизация даёт 10-20x ускорение на многоядерных системах.

### ParallelCollector

> **Расположение:** `Infrastructure/Parallel/ParallelCollector.php`

Координатор параллельного сбора метрик.

**Зависимости:**
- `CompositeCollector` — для обработки каждого файла
- `FileParserInterface` — парсинг AST
- `ParallelStrategyInterface` — стратегия параллелизации
- `int $workers` — количество воркеров

**Методы:**
- `collect(array<SplFileInfo> $files): array<MetricBag>`

**Алгоритм:**
1. Проверка минимального количества файлов (< workers * 2 → sequential)
2. Разделение файлов на батчи (по размеру для load balancing)
3. Запуск воркеров через стратегию
4. Сбор результатов от всех воркеров
5. Merge всех MetricBag в один массив

**Партиционирование файлов:**
```php
// Сортировка по размеру (большие файлы первыми)
// Greedy assignment — каждый файл к наименее загруженному воркеру
// Результат: равномерное распределение нагрузки
```

### Стратегии параллелизации

#### PcntlForkStrategy (рекомендуется)

> **Расположение:** `Infrastructure/Parallel/Strategy/PcntlForkStrategy.php`

Реализация через `pcntl_fork()`.

**Плюсы:**
- Работает из коробки в PHP (если доступно pcntl)
- Shared-nothing архитектура — никаких race conditions
- Простая реализация

**Минусы:**
- Не работает на Windows
- Overhead на fork

**Алгоритм:**
1. Для каждого батча: fork child process
2. В child: обработка батча + отправка результата через IpcChannel
3. В parent: waitpid для всех children + сбор результатов
4. Обработка ошибок (worker crash, parser errors)

#### SequentialStrategy (fallback)

> **Расположение:** `Infrastructure/Parallel/Strategy/SequentialStrategy.php`

Fallback для Windows или систем без pcntl.

**Алгоритм:** Просто вызывает processor для каждого батча последовательно.

### IpcChannel — Межпроцессная коммуникация

> **Расположение:** `Infrastructure/Parallel/IpcChannel.php`

Передача данных между parent и child процессами через временные файлы.

**Методы:**
- `create(): self` — создать channel с уникальным путём
- `send(mixed $data): void` — сериализация + atomic write
- `receive(): mixed` — чтение + десериализация
- `close(): void` — удаление временного файла

**Atomic write:**
```php
// Используем LOCK_EX для предотвращения race conditions
file_put_contents($this->path, serialize($data), LOCK_EX);
```

### Интеграция в Analyzer

```php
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

    // Aggregation, Analysis, Reporting...
}
```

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
bin/aimd analyze src/ --no-parallel
```

**Авто-определение воркеров:**
- Linux: читаем `/proc/cpuinfo`
- macOS: `sysctl -n hw.ncpu`
- Fallback: 4

### Обработка ошибок

**Parser errors:** Не останавливают весь анализ — логируются и файл пропускается.

**Worker crash:** Если child process падает (segfault, OOM), parent ловит через `pcntl_wifsignaled()`.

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

> **Расположение:** `Analysis/DependencyGraph/DependencyGraph.php`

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

> **Расположение:** `Analysis/DependencyGraph/DependencyGraphBuilder.php`

Строит граф из AST файлов.

**Зависимости:**
- `FileParserInterface` — для получения AST

**Методы:**
- `build(array<SplFileInfo> $files): DependencyGraph`

**Алгоритм:**
1. Парсинг всех файлов
2. Для каждого класса:
   - Извлечение use-statements
   - Анализ extends/implements
   - Анализ типов параметров и return types
   - Анализ типов свойств
3. Построение графа: класс → его зависимости
4. Возврат `DependencyGraph`

**Что считается зависимостью:**
- `use` statements
- `extends ClassName`
- `implements InterfaceName`
- Типы параметров: `function foo(Bar $bar)`
- Return types: `function foo(): Bar`
- Типы свойств: `private Bar $bar`
- Типы в PHPDoc (опционально)

**Интеграция в Analyzer:**

```php
public function analyze(array $paths): AnalysisResult
{
    $files = $this->discovery->discover($paths);

    // Phase 1: Collection
    $metricBags = $this->collect($files);

    // Phase 2: Aggregation + Dependency Graph Building
    $this->aggregator->aggregate($repository);
    $dependencyGraph = $this->graphBuilder->build($files);

    // Phase 3: Analysis (rules могут использовать граф)
    $context = new AnalysisContext(
        metrics: $repository,
        dependencyGraph: $dependencyGraph,
    );

    $violations = $this->executeRules($context);
}
```

### CircularDependencyDetector

> **Расположение:** `Analysis/DependencyGraph/CircularDependencyDetector.php`

Поиск циклических зависимостей в графе с помощью **алгоритма Тарьяна** (Tarjan's SCC).

**Методы:**
- `detect(DependencyGraph $graph): array<Cycle>`

**Алгоритм (Strongly Connected Components):**
1. Для каждой непосещённой вершины запустить DFS
2. Отслеживать индексы и lowlinks
3. Использовать стек для построения SCC
4. Каждая SCC с размером > 1 — это цикл

**Сложность:** O(V + E), где V = классы, E = зависимости

**Для проекта с 1000 классов и 5000 зависимостей** — это ~10ms.

### Cycle

> **Расположение:** `Analysis/DependencyGraph/Cycle.php`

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
- `getNamespaces(): array<string>` — список всех namespace
- `forNamespace(string $namespace): iterable<SymbolInfo>` — символы в namespace

**Примечание:** Все уровни (Method, Class, File, Namespace, Project) хранят `MetricBag`.

**Ограничения:** Для больших проектов (>100K LOC) может потребоваться много памяти.

### SqliteMetricRepository [PLANNED]

> **Статус:** Не реализован. Раздел описывает планируемую функциональность.

Альтернативная реализация для больших проектов — хранит метрики в SQLite.

**Преимущества:**
- Минимальное потребление памяти
- Поддержка проектов любого размера

**Компромисс:** Дополнительный I/O overhead (~10-20% медленнее на средних проектах).

### MetricRepositoryFactory [PLANNED]

> **Статус:** Не реализован. Раздел описывает планируемую функциональность.

Автоматический выбор реализации на основе размера проекта.

**Методы:**
- `create(int $estimatedFiles): MetricRepositoryInterface`

**Алгоритм:**
```php
public function create(int $estimatedFiles): MetricRepositoryInterface
{
    // Эвристика: ~10KB метрик на файл, лимит 70% от memory_limit
    $memoryLimit = $this->parseMemoryLimit(ini_get('memory_limit'));
    $threshold = (int) ($memoryLimit * 0.7 / 10_000);

    return $estimatedFiles > $threshold
        ? new SqliteMetricRepository($this->cacheDir)
        : new InMemoryMetricRepository();
}
```

**Место вызова:** После `FileDiscovery::discover()`, до Phase 1.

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
16. [ ] ParallelStrategyInterface
17. [ ] SequentialStrategy (fallback)
18. [ ] IpcChannel (межпроцессная коммуникация)
19. [ ] PcntlForkStrategy
20. [ ] ParallelCollector
21. [ ] Интеграция в Analyzer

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
