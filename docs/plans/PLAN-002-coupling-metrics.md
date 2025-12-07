# План 002: Метрики связанности (Coupling)

**Scope:** Сбор зависимостей, Afferent/Efferent Coupling, Instability, Abstractness

---

## 1. Обзор

### Цель
Реализовать анализ зависимостей между компонентами и метрики связанности для оценки архитектурного качества.

### Метрики (Robert C. Martin's Package Metrics)

| Метрика | Уровень | Описание |
|---------|---------|----------|
| **Ca** (Afferent Coupling) | Class/Namespace | Кто зависит от меня |
| **Ce** (Efferent Coupling) | Class/Namespace | От кого завишу я |
| **I** (Instability) | Class/Namespace | Ce / (Ca + Ce), 0..1 |
| **A** (Abstractness) | Namespace | Abstracts / Total classes |
| **D** (Distance from Main Sequence) | Namespace | \|A + I - 1\| |

### Визуализация

```
        A (Abstractness)
        1 ┌────────────────┐
          │ Zone of        │
          │ Uselessness    │
          │    ╲           │
          │     ╲ Main     │
          │      ╲ Sequence│
          │       ╲        │
          │        ╲       │
          │ Zone of ╲      │
          │  Pain    ╲     │
        0 └────────────────┘
          0                1
              I (Instability)
```

---

## 2. Архитектура

### 2.1 Компоненты

```
src/
├── Core/
│   └── Dependency/
│       ├── Dependency.php              # VO: одна зависимость
│       ├── DependencyType.php          # Enum: extends, implements, uses, calls
│       └── DependencyGraphInterface.php
│
├── Analysis/
│   └── Dependency/
│       ├── DependencyCollector.php     # Собирает зависимости из AST
│       ├── DependencyVisitor.php
│       ├── DependencyGraph.php         # Граф зависимостей
│       └── DependencyResolver.php      # Резолвит FQN из use statements
│
├── Metrics/
│   └── Coupling/
│       ├── CouplingCollector.php       # Ca, Ce, I (derived)
│       ├── AbstractnessCollector.php   # A (derived)
│       └── DistanceCollector.php       # D (derived)
│
└── Rules/
    └── Coupling/
        ├── CouplingRule.php
        ├── CouplingOptions.php
        └── CouplingLevelOptions.php
```

### 2.2 Двухфазный Pipeline

```
Phase 1: Collection (per-file, parallel)
    ┌─────────┐     ┌─────────┐     ┌─────────┐
    │ File A  │     │ File B  │     │ File C  │
    └────┬────┘     └────┬────┘     └────┬────┘
         │               │               │
    ┌────▼────┐     ┌────▼────┐     ┌────▼────┐
    │ Deps A  │     │ Deps B  │     │ Deps C  │
    └────┬────┘     └────┬────┘     └────┬────┘
         │               │               │
         └───────────────┼───────────────┘
                         │
Phase 2: Graph Building (sequential)
                    ┌────▼────┐
                    │  Graph  │
                    └────┬────┘
                         │
Phase 3: Metric Calculation (sequential)
                    ┌────▼────┐
                    │ Ca, Ce  │
                    │  I, A   │
                    └─────────┘
```

**Ключевое отличие от текущих метрик:**
- Coupling требует **глобального контекста** (весь граф)
- Нельзя вычислить Ca для класса, не зная, кто на него ссылается
- Требуется отдельная фаза после сбора всех файлов

---

## 3. Контракты

### 3.1 Dependency (Value Object)

```php
final readonly class Dependency
{
    public function __construct(
        public string $sourceClass,      // FQN класса-источника
        public string $targetClass,      // FQN зависимости
        public DependencyType $type,     // extends, implements, uses, etc.
        public string $file,             // Файл источника
        public int $line,                // Строка
    ) {}
}
```

### 3.2 DependencyType (Enum)

```php
enum DependencyType: string
{
    case Extends = 'extends';           // class A extends B
    case Implements = 'implements';     // class A implements I
    case Uses = 'uses';                 // use Trait
    case Parameter = 'parameter';       // function(Foo $foo)
    case ReturnType = 'return';         // function(): Foo
    case PropertyType = 'property';     // private Foo $foo
    case New_ = 'new';                  // new Foo()
    case StaticCall = 'static_call';    // Foo::bar()
    case Catch_ = 'catch';              // catch (FooException $e)
    case Instanceof_ = 'instanceof';    // $x instanceof Foo
    case Attribute = 'attribute';       // #[Foo]
}
```

### 3.3 DependencyGraphInterface

```php
interface DependencyGraphInterface
{
    /** Add a dependency to the graph */
    public function addDependency(Dependency $dependency): void;

    /** Get all dependencies FROM a class (efferent) */
    public function getEfferentDependencies(string $classFqn): array;

    /** Get all dependencies TO a class (afferent) */
    public function getAfferentDependencies(string $classFqn): array;

    /** Get all known classes in the graph */
    public function getClasses(): array;

    /** Get all known namespaces */
    public function getNamespaces(): array;

    /** Get classes in a namespace */
    public function getClassesInNamespace(string $namespace): array;
}
```

### 3.4 DependencyCollectorInterface (новый тип)

```php
/**
 * Collector that builds a dependency graph across all files.
 * Different from MetricCollectorInterface — works with global context.
 */
interface DependencyCollectorInterface
{
    public function getName(): string;

    /**
     * Collect dependencies from a single file.
     * @return list<Dependency>
     */
    public function collectFromFile(SplFileInfo $file, array $ast): array;

    /** Reset state between files */
    public function reset(): void;
}
```

### 3.5 GraphAwareCollectorInterface (новый тип)

```php
/**
 * Collector that requires the full dependency graph to compute metrics.
 * Executed AFTER all files are processed and graph is built.
 */
interface GraphAwareCollectorInterface
{
    public function getName(): string;

    /**
     * Calculate metrics using the complete dependency graph.
     */
    public function calculate(
        DependencyGraphInterface $graph,
        InMemoryMetricRepository $repository,
    ): void;

    /** @return list<MetricDefinition> */
    public function getMetricDefinitions(): array;
}
```

### 3.6 CouplingCollector

```php
final class CouplingCollector implements GraphAwareCollectorInterface
{
    public function calculate(
        DependencyGraphInterface $graph,
        InMemoryMetricRepository $repository,
    ): void {
        // Для каждого класса:
        // - Ca = count(afferent dependencies)
        // - Ce = count(efferent dependencies)
        // - I = Ce / (Ca + Ce), если Ca + Ce > 0, иначе 0

        // Для каждого namespace:
        // - Ca = sum(class Ca)
        // - Ce = sum(class Ce) — unique external dependencies
        // - I = Ce / (Ca + Ce)
    }

    // Метрики: ca, ce, instability
    // Уровни: Class, Namespace
}
```

### 3.7 AbstractnessCollector

```php
final class AbstractnessCollector implements GraphAwareCollectorInterface
{
    // A = (abstract classes + interfaces) / total classes
    // Метрика: abstractness (на уровне Namespace)
}
```

### 3.8 DistanceCollector

```php
final class DistanceCollector implements GraphAwareCollectorInterface
{
    // D = |A + I - 1|
    // Метрика: distance (на уровне Namespace)
    // Требует: abstractness, instability
}
```

---

## 4. Алгоритмы

### 4.1 Сбор зависимостей (DependencyVisitor)

```
Для каждого узла AST:

1. Class_/Interface_/Trait_/Enum_:
   - extends → Dependency(Extends)
   - implements → Dependency(Implements) для каждого
   - use traits → Dependency(Uses) для каждого

2. ClassMethod/Function_:
   - параметры с типами → Dependency(Parameter)
   - return type → Dependency(ReturnType)

3. Property:
   - typed property → Dependency(PropertyType)

4. New_:
   - new ClassName() → Dependency(New_)

5. StaticCall/ClassConstFetch:
   - ClassName::method() → Dependency(StaticCall)

6. Catch_:
   - catch (Exception $e) → Dependency(Catch_)

7. Instanceof_:
   - $x instanceof Foo → Dependency(Instanceof_)

8. Attribute:
   - #[Route] → Dependency(Attribute)
```

### 4.2 Резолвинг FQN

```php
class DependencyResolver
{
    // Контекст файла:
    private ?string $currentNamespace = null;
    private array $useStatements = [];    // alias => FQN
    private array $groupUses = [];         // для group use

    public function resolve(Name $name): string
    {
        // 1. Если fully qualified (\Foo\Bar) → вернуть как есть
        // 2. Если есть в use statements → подставить
        // 3. Иначе → currentNamespace\Name
    }
}
```

### 4.3 Фильтрация зависимостей

```php
// Игнорировать:
// - Встроенные типы PHP (int, string, array, etc.)
// - Псевдо-типы (self, static, parent, mixed, void, never)
// - Классы из vendor/ (опционально, настраиваемо)
// - Классы PHP SPL (Iterator, ArrayAccess, etc.) (опционально)

private const BUILTIN_TYPES = [
    'int', 'float', 'string', 'bool', 'array', 'object',
    'callable', 'iterable', 'mixed', 'void', 'never', 'null',
    'true', 'false', 'self', 'static', 'parent',
];
```

### 4.4 Расчёт Ca/Ce на уровне Namespace

```
Для namespace N:
  Ce(N) = |{ external class C : ∃ class in N that depends on C }|
  Ca(N) = |{ external class C : C depends on some class in N }|

"External" = класс не в том же namespace
```

---

## 5. Интеграция в Pipeline

### 5.1 Расширение Analyzer

```php
final class Analyzer
{
    public function analyze(array $paths): AnalysisResult
    {
        // Phase 1: File discovery (existing)
        $files = $this->fileDiscovery->discover($paths);

        // Phase 2: Metric collection (existing, parallel)
        foreach ($files as $file) {
            $ast = $this->parse($file);
            $metrics = $this->compositeCollector->collect($file, $ast);
            // ... store metrics
        }

        // Phase 3: Dependency collection (NEW)
        $graph = $this->collectDependencies($files);

        // Phase 4: Graph-aware metrics (NEW)
        $this->calculateGraphMetrics($graph, $repository);

        // Phase 5: Aggregation (existing)
        $this->aggregator->aggregate($repository);

        // Phase 6: Rules (existing)
        // ...
    }

    private function collectDependencies(array $files): DependencyGraph
    {
        $graph = new DependencyGraph();

        foreach ($files as $file) {
            $ast = $this->getCachedAst($file); // Используем кеш
            $deps = $this->dependencyCollector->collectFromFile($file, $ast);

            foreach ($deps as $dep) {
                $graph->addDependency($dep);
            }
        }

        return $graph;
    }
}
```

### 5.2 Кеширование AST

Важно: не парсить файлы дважды!

```php
// Опция 1: Кешировать AST в памяти во время Phase 2
// Опция 2: Объединить сбор метрик и зависимостей в один проход

// Рекомендация: Опция 2 — добавить DependencyCollector в CompositeCollector
```

---

## 6. Правила анализа

### 6.1 CouplingRule

```php
final class CouplingRule implements HierarchicalRuleInterface
{
    // Пороги для класса:
    // Ce > 20: warning (слишком много зависимостей)
    // Ce > 30: error

    // Пороги для I (Instability):
    // I близко к 0 или 1 — нормально
    // I = 0.5 — "зона нестабильности" (опционально)
}
```

### 6.2 DistanceRule

```php
final class DistanceRule implements RuleInterface
{
    // Для namespace:
    // D > 0.3: warning (далеко от Main Sequence)
    // D > 0.5: error

    // Интерпретация:
    // D близко к 0 = хорошо сбалансирован
    // D близко к 1 = Zone of Pain или Zone of Uselessness
}
```

---

## 7. Порядок реализации

### Этап 1: Core (2-3 часа)
1. `Dependency` VO
2. `DependencyType` enum
3. `DependencyGraphInterface`
4. `DependencyGraph` implementation
5. Unit-тесты

### Этап 2: Collection (3-4 часа)
1. `DependencyResolver` (use statements)
2. `DependencyVisitor`
3. `DependencyCollector`
4. Unit-тесты на различные типы зависимостей

### Этап 3: Pipeline Integration (2-3 часа)
1. `GraphAwareCollectorInterface`
2. Изменения в `Analyzer`
3. Оптимизация (не парсить дважды)
4. Интеграционные тесты

### Этап 4: Coupling Metrics (2-3 часа)
1. `CouplingCollector` (Ca, Ce, I)
2. Unit-тесты
3. Проверка агрегации на namespace

### Этап 5: Abstractness & Distance (1-2 часа)
1. `AbstractnessCollector`
2. `DistanceCollector`
3. Unit-тесты

### Этап 6: Rules (2-3 часа)
1. `CouplingRule`
2. `DistanceRule`
3. CLI-опции
4. E2E тесты

---

## 8. Definition of Done

### Для DependencyGraph:
- [ ] Корректно собирает все типы зависимостей
- [ ] Резолвит use statements и group use
- [ ] Фильтрует builtin типы
- [ ] Покрыт unit-тестами

### Для Coupling Metrics:
- [ ] Ca/Ce корректны на уровне класса
- [ ] Ca/Ce корректны на уровне namespace
- [ ] Instability в диапазоне [0, 1]
- [ ] Distance корректен

### Для Pipeline:
- [ ] Не парсит файлы дважды
- [ ] Производительность приемлема (< 2x slowdown)
- [ ] `composer check` проходит

### Общее:
- [ ] Документация в docs/COUPLING.md
- [ ] CLI опции `--ce-warning`, `--ce-error`, `--distance-warning`

---

## 9. Тестовые кейсы

### Dependency Collection
- `class A extends B` → 1 Extends dependency
- `class A implements I, J` → 2 Implements dependencies
- `use Foo\Bar` + `new Bar()` → FQN = `Foo\Bar`
- Group use: `use Foo\{A, B}` → правильный резолв

### Coupling
- Изолированный класс без зависимостей → Ca=0, Ce=0, I=0
- Класс зависит от 5 других → Ce=5
- На класс ссылаются 3 других → Ca=3
- I = Ce/(Ca+Ce) = 5/8 = 0.625

### Namespace Aggregation
- Namespace с 2 классами, каждый Ce=3 (все разные) → Ce(ns) = 6
- Namespace с 2 классами, зависящими от одного → Ce(ns) = 1

### Distance
- A=0, I=0 → D=1 (Zone of Pain: concrete + stable)
- A=1, I=1 → D=1 (Zone of Uselessness: abstract + unstable)
- A=0.5, I=0.5 → D=0 (Main Sequence)

---

## 10. Риски и митигации

| Риск | Митигация |
|------|-----------|
| Производительность (двойной парсинг) | Объединить с collection phase или кешировать AST |
| Память (большой граф) | Использовать string keys, не хранить полные объекты |
| Внешние зависимости (vendor) | Опция `--include-vendor` / `--exclude-vendor` |
| Circular dependencies | Не ломают расчёт, но стоит предупреждать |
| Dynamic dependencies (`new $class`) | Игнорировать, предупреждать в verbose |

---

## 11. Будущие расширения

### PageRank (v2)
- Использовать граф зависимостей
- Итеративный алгоритм
- Показывает "важность" класса в архитектуре

### Circular Dependency Detection (v2)
- Найти циклы в графе
- Специальное правило `CircularDependencyRule`

### Dependency Graph Visualization (v3)
- Экспорт в DOT формат
- Генерация SVG/PNG
