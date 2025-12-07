# План 002: Метрики связанности (Coupling)

**Scope:** Сбор зависимостей, Afferent/Efferent Coupling, Instability, Abstractness, Distance
**Version:** 2.1 (исправлены P0/P1 после второй итерации ревью)

---

## Changelog

### v2.1 (текущая)
- **P0 FIX:** DependencyCollector больше не использует MetricBag для хранения Dependency[]
- **P0 FIX:** GlobalContextCollectorInterface использует MetricRepositoryInterface (Core), не InMemoryMetricRepository
- **P0 FIX:** requires() возвращает имена **метрик**, не коллекторов
- **P0 FIX:** AbstractnessCollector явно зависит от classCount.* метрик
- **P1 FIX:** Добавлен StringSet utility вместо несуществующего Set
- **P1 FIX:** Добавлена обработка DNFType (PHP 8.2)
- **P1 FIX:** Namespace Ce/Ca предвычисляются в DependencyGraphBuilder
- **P1 FIX:** Добавлена валидация циклов в requires()

### v2.0
- Исправлен двойной парсинг AST
- DependencyType расширен до 14 типов
- Namespace Ce/Ca — UNIQUE counting
- Добавлены edge cases

---

## 1. Обзор

### Цель

Реализовать анализ зависимостей между компонентами и метрики связанности для оценки архитектурного качества.

### Метрики (Robert C. Martin's Package Metrics)

| Метрика | Уровень | Описание | Формула |
|---------|---------|----------|---------|
| **Ca** (Afferent Coupling) | Class/Namespace | Кто зависит от меня | count(incoming unique) |
| **Ce** (Efferent Coupling) | Class/Namespace | От кого завишу я | count(outgoing unique) |
| **I** (Instability) | Class/Namespace | Устойчивость к изменениям | Ce / (Ca + Ce) |
| **A** (Abstractness) | Namespace | Доля абстракций | abstracts / total |
| **D** (Distance from Main Sequence) | Namespace | Расстояние от идеала | \|A + I - 1\| |

### Визуализация Main Sequence

```
        A (Abstractness)
        1 ┌────────────────┐
          │ Zone of        │
          │ Uselessness    │  ← Много абстракций, но нестабильные
          │    ╲           │     (никто не использует)
          │     ╲ Main     │
          │      ╲ Sequence│  ← Идеальный баланс (D ≈ 0)
          │       ╲        │
          │        ╲       │
          │ Zone of ╲      │  ← Конкретные и стабильные
          │  Pain    ╲     │     (трудно изменять)
        0 └────────────────┘
          0                1
              I (Instability)
```

**Интерпретация:**
- **I = 0** (стабильный): много входящих зависимостей, изменять рискованно
- **I = 1** (нестабильный): много исходящих, легко изменять
- **D = 0**: идеальный баланс между абстрактностью и стабильностью

---

## 2. Архитектура

### 2.1 Расположение компонентов по слоям

```
src/
├── Core/                                    # Контракты (зависит: ничего)
│   ├── Dependency/
│   │   ├── Dependency.php                   # VO: одна зависимость
│   │   ├── DependencyType.php               # Enum: типы зависимостей
│   │   └── DependencyGraphInterface.php     # Контракт графа
│   │
│   ├── Metric/
│   │   ├── MetricRepositoryInterface.php    # Контракт репозитория (ДОБАВЛЕН)
│   │   └── GlobalContextCollectorInterface.php
│   │
│   └── Util/
│       └── StringSet.php                    # Простой Set для строк (ДОБАВЛЕН)
│
├── Analysis/                                # Оркестрация (зависит: Core)
│   └── Dependency/
│       ├── DependencyCollector.php          # Собирает Dependency[] (НЕ MetricCollector!)
│       ├── DependencyVisitor.php            # Visitor для AST
│       ├── DependencyGraph.php              # Реализация графа
│       ├── DependencyResolver.php           # Резолвит FQN
│       └── DependencyGraphBuilder.php       # Строит граф + предвычисляет Ce/Ca
│
├── Metrics/                                 # Коллекторы (зависит: Core)
│   └── Coupling/
│       ├── CouplingCollector.php            # Ca, Ce, I
│       ├── AbstractnessCollector.php        # A
│       └── DistanceCollector.php            # D
│
└── Rules/                                   # Правила (зависит: Core)
    └── Coupling/
        ├── CouplingRule.php
        └── DistanceRule.php
```

### 2.2 Граф зависимостей слоёв (ИСПРАВЛЕН)

```
Infrastructure → Analysis → Metrics/Rules → Core
                    ↓              ↓
        DependencyGraph    MetricRepositoryInterface
                    ↑              ↑
        DependencyGraphInterface   (контракт в Core)
```

**Критично:**
- `GlobalContextCollectorInterface` (Core) зависит от `MetricRepositoryInterface` (Core)
- НЕ от `InMemoryMetricRepository` (Analysis) — это нарушало бы граф зависимостей

### 2.3 Интеграция в Pipeline (ИСПРАВЛЕНА)

**Текущий pipeline (4 фазы):**
```
Phase 1: Collection → Phase 2: Aggregation → Phase 3: Analysis → Phase 4: Result
```

**Расширенный pipeline (5 фаз):**
```
Phase 1: Collection          # Метрики (MetricCollector) + зависимости (DependencyCollector)
Phase 1.5: Graph Building    # Построение графа + предвычисление namespace Ce/Ca
Phase 2: Global Metrics      # Ca/Ce/I/A/D (GlobalContextCollector)
Phase 3: Aggregation         # Aggregation по namespace (existing)
Phase 4: Analysis            # Rules (existing)
Phase 5: Result              # Return (existing)
```

**Ключевые изменения v2.1:**
- `DependencyCollector` — **НЕ** `MetricCollectorInterface`, собирает Dependency[] в память
- Зависимости **НЕ** хранятся в MetricBag (это нарушало type safety)
- `DependencyCollector` передаёт данные напрямую в `DependencyGraphBuilder`
- Namespace Ce/Ca **предвычисляются** при построении графа (O(1) доступ)

---

## 3. Контракты

### 3.1 Dependency (Value Object)

```php
namespace AiMessDetector\Core\Dependency;

/**
 * Represents a single dependency from source to target class.
 */
final readonly class Dependency
{
    public function __construct(
        public string $sourceClass,      // FQN класса-источника
        public string $targetClass,      // FQN зависимости
        public DependencyType $type,     // Тип зависимости
        public string $file,             // Файл источника
        public int $line,                // Строка
    ) {}

    public function isExternal(string $sourceNamespace): bool
    {
        return !str_starts_with($this->targetClass, $sourceNamespace . '\\');
    }
}
```

### 3.2 DependencyType (Enum)

```php
namespace AiMessDetector\Core\Dependency;

/**
 * Types of dependencies that can exist between classes.
 */
enum DependencyType: string
{
    // Наследование и реализация
    case Extends = 'extends';              // class A extends B
    case Implements = 'implements';        // class A implements I
    case TraitUse = 'trait_use';           // use SomeTrait

    // Type hints
    case Parameter = 'parameter';          // function(Foo $foo)
    case ReturnType = 'return';            // function(): Foo
    case PropertyType = 'property';        // private Foo $foo
    case PromotedProperty = 'promoted';    // __construct(public Foo $foo)

    // Инстанцирование и вызовы
    case New_ = 'new';                     // new Foo()
    case StaticCall = 'static_call';       // Foo::method()
    case StaticProperty = 'static_prop';   // Foo::$property
    case ClassConstFetch = 'const_fetch';  // Foo::CONST или Foo::class

    // Прочее
    case Catch_ = 'catch';                 // catch (FooException $e)
    case Instanceof_ = 'instanceof';       // $x instanceof Foo
    case Attribute = 'attribute';          // #[Foo]

    /**
     * Returns weight for different dependency types.
     * Reserved for future weighted coupling metrics.
     */
    public function weight(): int
    {
        return match ($this) {
            self::Extends, self::Implements, self::TraitUse => 3,
            self::New_, self::StaticCall => 2,
            default => 1,
        };
    }
}
```

### 3.3 StringSet (НОВЫЙ — P1 FIX)

```php
namespace AiMessDetector\Core\Util;

/**
 * Simple string set implementation.
 * PHP doesn't have a built-in Set, so we use array keys for O(1) operations.
 */
final class StringSet
{
    /** @var array<string, true> */
    private array $items = [];

    public function add(string $item): void
    {
        $this->items[$item] = true;
    }

    public function has(string $item): bool
    {
        return isset($this->items[$item]);
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** @return list<string> */
    public function toArray(): array
    {
        return array_keys($this->items);
    }

    public function clear(): void
    {
        $this->items = [];
    }
}
```

### 3.4 MetricRepositoryInterface (ДОБАВЛЕН — P0 FIX)

```php
namespace AiMessDetector\Core\Metric;

use AiMessDetector\Core\Violation\SymbolPath;

/**
 * Core contract for metric storage.
 * Used by GlobalContextCollectorInterface to write metrics.
 */
interface MetricRepositoryInterface
{
    /**
     * Add metrics for a symbol.
     */
    public function add(SymbolPath $symbol, MetricBag $metrics, string $file, int $line): void;

    /**
     * Get metrics for a symbol.
     */
    public function get(SymbolPath $symbol): ?MetricBag;

    /**
     * Get all namespaces in the repository.
     * @return list<string>
     */
    public function getNamespaces(): array;
}
```

### 3.5 DependencyGraphInterface

```php
namespace AiMessDetector\Core\Dependency;

/**
 * Graph of dependencies between classes in the analyzed codebase.
 *
 * Namespace-level metrics (getNamespaceCe/Ca) are PRECOMPUTED during graph building
 * for O(1) access (not calculated on-the-fly).
 */
interface DependencyGraphInterface
{
    /**
     * Get all dependencies FROM a class (efferent = outgoing).
     * @return list<Dependency>
     */
    public function getEfferentDependencies(string $classFqn): array;

    /**
     * Get all dependencies TO a class (afferent = incoming).
     * @return list<Dependency>
     */
    public function getAfferentDependencies(string $classFqn): array;

    /**
     * Get efferent coupling count for a class (unique external classes).
     */
    public function getCe(string $classFqn): int;

    /**
     * Get afferent coupling count for a class (unique external classes depending on this).
     */
    public function getCa(string $classFqn): int;

    /**
     * Get all known classes in the graph.
     * @return list<string> FQNs
     */
    public function getClasses(): array;

    /**
     * Get all known namespaces.
     * @return list<string>
     */
    public function getNamespaces(): array;

    /**
     * Get classes in a namespace.
     * @return list<string> FQNs
     */
    public function getClassesInNamespace(string $namespace): array;

    /**
     * Check if class exists in the analyzed codebase (not external/vendor).
     */
    public function isInternalClass(string $classFqn): bool;

    /**
     * Get namespace-level Ce (PRECOMPUTED unique external dependencies).
     * Returns 0 if namespace not found.
     */
    public function getNamespaceCe(string $namespace): int;

    /**
     * Get namespace-level Ca (PRECOMPUTED unique external classes depending on namespace).
     * Returns 0 if namespace not found.
     */
    public function getNamespaceCa(string $namespace): int;
}
```

### 3.6 GlobalContextCollectorInterface (ИСПРАВЛЕН — P0 FIX)

```php
namespace AiMessDetector\Core\Metric;

use AiMessDetector\Core\Dependency\DependencyGraphInterface;

/**
 * Collector that requires global context (dependency graph) to calculate metrics.
 *
 * Unlike MetricCollectorInterface (per-file), this runs ONCE after all files
 * are processed and the dependency graph is built.
 *
 * Execution order is determined by requires() — topological sort by metric dependencies.
 */
interface GlobalContextCollectorInterface
{
    /**
     * Returns unique collector name.
     */
    public function getName(): string;

    /**
     * Returns names of METRICS this collector depends on.
     *
     * IMPORTANT: Return metric names (from provides()), NOT collector names!
     * This ensures proper topological sorting.
     *
     * @return list<string> Metric names, e.g. ['coupling.ca', 'classCount.abstract']
     */
    public function requires(): array;

    /**
     * Calculate metrics using the complete dependency graph.
     *
     * Should write results directly to repository using SymbolPath.
     *
     * NOTE: Uses MetricRepositoryInterface (Core contract), not InMemoryMetricRepository.
     */
    public function calculate(
        DependencyGraphInterface $graph,
        MetricRepositoryInterface $repository,  // ← Core contract, NOT Analysis impl!
    ): void;

    /**
     * Returns metric definitions for aggregation support.
     * @return list<MetricDefinition>
     */
    public function getMetricDefinitions(): array;

    /**
     * Returns list of metric names this collector provides.
     * @return list<string>
     */
    public function provides(): array;
}
```

### 3.7 DependencyCollectorInterface (НОВЫЙ — P0 FIX)

```php
namespace AiMessDetector\Core\Dependency;

use PhpParser\Node;
use SplFileInfo;

/**
 * Collector for gathering dependencies from AST.
 *
 * NOT a MetricCollectorInterface! Dependencies are structural data, not metrics.
 * Data is collected in memory and passed to DependencyGraphBuilder after Phase 1.
 */
interface DependencyCollectorInterface
{
    /**
     * Collect dependencies from a single file's AST.
     * @param Node[] $ast
     * @return list<Dependency>
     */
    public function collectFromFile(SplFileInfo $file, array $ast): array;

    /**
     * Get all collected dependencies (from all processed files).
     * @return list<Dependency>
     */
    public function getAllDependencies(): array;

    /**
     * Reset state (clear all collected dependencies).
     */
    public function reset(): void;
}
```

### 3.8 DependencyCollector (ПЕРЕРАБОТАН — P0 FIX)

```php
namespace AiMessDetector\Analysis\Dependency;

use AiMessDetector\Core\Dependency\DependencyCollectorInterface;
use AiMessDetector\Core\Dependency\Dependency;
use PhpParser\NodeTraverser;
use SplFileInfo;

/**
 * Collects dependencies from AST during Phase 1 (per-file).
 *
 * IMPORTANT: This is NOT a MetricCollectorInterface!
 * Dependencies are stored in memory (not MetricBag) and passed to GraphBuilder.
 */
final class DependencyCollector implements DependencyCollectorInterface
{
    /** @var list<Dependency> */
    private array $dependencies = [];

    private DependencyVisitor $visitor;

    public function __construct(DependencyResolver $resolver)
    {
        $this->visitor = new DependencyVisitor($resolver);
    }

    public function collectFromFile(SplFileInfo $file, array $ast): array
    {
        $this->visitor->reset();
        $this->visitor->setCurrentFile($file->getPathname());

        $traverser = new NodeTraverser();
        $traverser->addVisitor($this->visitor);
        $traverser->traverse($ast);

        $fileDependencies = $this->visitor->getDependencies();

        // Accumulate for later graph building
        $this->dependencies = array_merge($this->dependencies, $fileDependencies);

        return $fileDependencies;
    }

    public function getAllDependencies(): array
    {
        return $this->dependencies;
    }

    public function reset(): void
    {
        $this->dependencies = [];
        $this->visitor->reset();
    }
}
```

### 3.9 CouplingCollector (ИСПРАВЛЕН — P0 FIX)

```php
namespace AiMessDetector\Metrics\Coupling;

use AiMessDetector\Core\Metric\GlobalContextCollectorInterface;
use AiMessDetector\Core\Metric\MetricRepositoryInterface;
use AiMessDetector\Core\Dependency\DependencyGraphInterface;

/**
 * Calculates Ca (afferent) and Ce (efferent) coupling metrics.
 *
 * Runs in Phase 2 after dependency graph is built.
 * Writes metrics for both Class and Namespace levels.
 */
final class CouplingCollector implements GlobalContextCollectorInterface
{
    public function getName(): string
    {
        return 'coupling';
    }

    /**
     * No metric dependencies — first in chain.
     * Depends only on the graph itself.
     */
    public function requires(): array
    {
        return [];  // First in chain, depends on graph only
    }

    public function provides(): array
    {
        return ['coupling.ca', 'coupling.ce', 'coupling.instability'];
    }

    public function calculate(
        DependencyGraphInterface $graph,
        MetricRepositoryInterface $repository,  // ← Core contract
    ): void {
        // Class-level metrics
        foreach ($graph->getClasses() as $classFqn) {
            $ca = $graph->getCa($classFqn);
            $ce = $graph->getCe($classFqn);
            $instability = $this->calculateInstability($ca, $ce);

            $symbolPath = SymbolPath::forClass(
                $this->extractNamespace($classFqn),
                $this->extractClassName($classFqn),
            );

            $repository->add($symbolPath, new MetricBag([
                'coupling.ca' => $ca,
                'coupling.ce' => $ce,
                'coupling.instability' => $instability,
            ]), '', 0);
        }

        // Namespace-level metrics (PRECOMPUTED in graph)
        foreach ($graph->getNamespaces() as $namespace) {
            $ca = $graph->getNamespaceCa($namespace);  // O(1) — precomputed
            $ce = $graph->getNamespaceCe($namespace);  // O(1) — precomputed
            $instability = $this->calculateInstability($ca, $ce);

            $symbolPath = SymbolPath::forNamespace($namespace);

            $repository->add($symbolPath, new MetricBag([
                'coupling.ca' => $ca,
                'coupling.ce' => $ce,
                'coupling.instability' => $instability,
            ]), '', 0);
        }
    }

    private function calculateInstability(int $ca, int $ce): ?float
    {
        $total = $ca + $ce;
        if ($total === 0) {
            return null;  // Undefined for isolated classes
        }
        return round($ce / $total, 3);
    }

    private function extractNamespace(string $fqn): string
    {
        $pos = strrpos($fqn, '\\');
        return $pos !== false ? substr($fqn, 0, $pos) : '';
    }

    private function extractClassName(string $fqn): string
    {
        $pos = strrpos($fqn, '\\');
        return $pos !== false ? substr($fqn, $pos + 1) : $fqn;
    }

    public function getMetricDefinitions(): array
    {
        // Namespace metrics are computed directly, not aggregated from class metrics
        return [];
    }
}
```

### 3.10 AbstractnessCollector (ИСПРАВЛЕН — P0 FIX)

```php
/**
 * Calculates Abstractness (A) metric for namespaces.
 *
 * A = (abstract classes + interfaces) / total classes
 *
 * IMPORTANT: Explicitly depends on classCount.* metrics from ClassCountCollector.
 */
final class AbstractnessCollector implements GlobalContextCollectorInterface
{
    public function getName(): string
    {
        return 'abstractness';
    }

    /**
     * Depends on classCount metrics (from ClassCountCollector)
     * and coupling metrics (for ordering).
     *
     * NOTE: Returns METRIC names, not collector names!
     */
    public function requires(): array
    {
        return [
            'classCount.abstract',    // From ClassCountCollector
            'classCount.interface',   // From ClassCountCollector
            'classCount.sum',         // From ClassCountCollector
            'coupling.instability',   // Ensures CouplingCollector runs first
        ];
    }

    public function provides(): array
    {
        return ['coupling.abstractness'];
    }

    public function calculate(
        DependencyGraphInterface $graph,
        MetricRepositoryInterface $repository,
    ): void {
        foreach ($graph->getNamespaces() as $namespace) {
            $symbolPath = SymbolPath::forNamespace($namespace);
            $bag = $repository->get($symbolPath);

            $abstractCount = $bag?->get('classCount.abstract') ?? 0;
            $interfaceCount = $bag?->get('classCount.interface') ?? 0;
            $totalCount = $bag?->get('classCount.sum') ?? 0;

            $abstractness = $totalCount > 0
                ? round(($abstractCount + $interfaceCount) / $totalCount, 3)
                : null;

            $repository->add($symbolPath, new MetricBag([
                'coupling.abstractness' => $abstractness,
            ]), '', 0);
        }
    }

    public function getMetricDefinitions(): array
    {
        return [];
    }
}
```

### 3.11 DistanceCollector (ИСПРАВЛЕН — P0 FIX)

```php
/**
 * Calculates Distance from Main Sequence (D) for namespaces.
 *
 * D = |A + I - 1|
 *
 * Must run after both CouplingCollector (I) and AbstractnessCollector (A).
 */
final class DistanceCollector implements GlobalContextCollectorInterface
{
    public function getName(): string
    {
        return 'distance';
    }

    /**
     * Depends on instability and abstractness METRICS.
     *
     * NOTE: Returns METRIC names, not collector names!
     */
    public function requires(): array
    {
        return [
            'coupling.instability',    // From CouplingCollector
            'coupling.abstractness',   // From AbstractnessCollector
        ];
    }

    public function provides(): array
    {
        return ['coupling.distance'];
    }

    public function calculate(
        DependencyGraphInterface $graph,
        MetricRepositoryInterface $repository,
    ): void {
        foreach ($graph->getNamespaces() as $namespace) {
            $symbolPath = SymbolPath::forNamespace($namespace);
            $bag = $repository->get($symbolPath);

            $abstractness = $bag?->get('coupling.abstractness');
            $instability = $bag?->get('coupling.instability');

            $distance = null;
            if ($abstractness !== null && $instability !== null) {
                $distance = round(abs($abstractness + $instability - 1), 3);
            }

            $repository->add($symbolPath, new MetricBag([
                'coupling.distance' => $distance,
            ]), '', 0);
        }
    }

    public function getMetricDefinitions(): array
    {
        return [];
    }
}
```

---

## 4. Алгоритмы

### 4.1 Сбор зависимостей (DependencyVisitor)

```
Для каждого узла AST:

1. Class_/Interface_/Trait_/Enum_ (определение класса):
   ├── extends → Dependency(Extends)
   ├── implements[] → Dependency(Implements) для каждого
   └── use traits[] → Dependency(TraitUse) для каждого

2. Property (свойство класса):
   └── typed property → extractTypeDependencies() → Dependency(PropertyType)[]

3. ClassMethod/Function_ (метод/функция):
   ├── params[] → проверить promoted property flag
   │   ├── если promoted → Dependency(PromotedProperty), НЕ Parameter
   │   └── иначе → extractTypeDependencies() → Dependency(Parameter)[]
   └── returnType → extractTypeDependencies() → Dependency(ReturnType)[]

4. New_ (инстанцирование):
   └── new ClassName() → Dependency(New_)
       └── new $variable → ИГНОРИРОВАТЬ

5. StaticCall (статический вызов):
   └── ClassName::method() → Dependency(StaticCall)
       └── self/static/parent → резолвить в FQN

6. StaticPropertyFetch:
   └── ClassName::$prop → Dependency(StaticProperty)

7. ClassConstFetch:
   └── ClassName::CONST → Dependency(ClassConstFetch)
   └── ClassName::class → Dependency(ClassConstFetch)

8. Catch_:
   └── catch (Exception $e) → extractTypeDependencies() → Dependency(Catch_)[]

9. Instanceof_:
   └── $x instanceof Foo → Dependency(Instanceof_)

10. Attribute:
    └── #[Route('/path')] → Dependency(Attribute)
        └── аргументы → сканировать на FQN (Foo::class)
```

### 4.2 Резолвинг FQN

```php
class DependencyResolver
{
    private ?string $currentNamespace = null;
    private array $useStatements = [];      // alias => FQN
    private ?string $currentClass = null;   // Для self/static
    private ?string $parentClass = null;    // Для parent

    public function resolve(Name $name): ?string
    {
        $nameStr = $name->toString();

        // 1. Builtin types → null (игнорировать)
        if ($this->isBuiltinType($nameStr)) {
            return null;
        }

        // 2. Fully qualified (\Foo\Bar) → вернуть как есть
        if ($name->isFullyQualified()) {
            return ltrim($name->toString(), '\\');
        }

        // 3. self/static/parent → текущий класс/родитель
        if ($this->isPseudoType($nameStr)) {
            return $this->resolvePseudoType($nameStr);
        }

        // 4. Есть в use statements → подставить
        $firstPart = $name->getFirst();
        if (isset($this->useStatements[$firstPart])) {
            $resolved = $this->useStatements[$firstPart];
            if ($name->isQualified()) {
                $resolved .= '\\' . $name->slice(1)->toString();
            }
            return $resolved;
        }

        // 5. Иначе → currentNamespace\Name
        return $this->currentNamespace
            ? $this->currentNamespace . '\\' . $nameStr
            : $nameStr;
    }

    private function resolvePseudoType(string $name): ?string
    {
        return match (strtolower($name)) {
            'self', 'static' => $this->currentClass,
            'parent' => $this->parentClass,
            default => null,
        };
    }

    private function isBuiltinType(string $name): bool
    {
        return in_array(strtolower($name), [
            'int', 'float', 'string', 'bool', 'array', 'object',
            'callable', 'iterable', 'mixed', 'void', 'never', 'null',
            'true', 'false',
        ], true);
    }

    private function isPseudoType(string $name): bool
    {
        return in_array(strtolower($name), ['self', 'static', 'parent'], true);
    }
}
```

### 4.3 Обработка Union/Intersection/DNF Types (ДОПОЛНЕНО — P1 FIX)

```php
use PhpParser\Node\UnionType;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\NullableType;
use PhpParser\Node\Name;

/**
 * Extract all class dependencies from a type node.
 * Handles: simple types, nullable, union, intersection, DNF (PHP 8.2).
 *
 * @return list<string> FQNs
 */
private function extractTypeDependencies(?Node $typeNode): array
{
    if ($typeNode === null) {
        return [];
    }

    // Nullable: ?Foo → Foo
    if ($typeNode instanceof NullableType) {
        return $this->extractTypeDependencies($typeNode->type);
    }

    // Union: Foo|Bar|null → [Foo, Bar]
    if ($typeNode instanceof UnionType) {
        $deps = [];
        foreach ($typeNode->types as $type) {
            $deps = array_merge($deps, $this->extractTypeDependencies($type));
        }
        return $deps;
    }

    // Intersection: Foo&Bar → [Foo, Bar]
    if ($typeNode instanceof IntersectionType) {
        $deps = [];
        foreach ($typeNode->types as $type) {
            $deps = array_merge($deps, $this->extractTypeDependencies($type));
        }
        return $deps;
    }

    // DNF (PHP 8.2): (Foo&Bar)|Baz → IntersectionType inside UnionType
    // Already handled by recursive calls above

    // Simple name: Foo → [Foo]
    if ($typeNode instanceof Name) {
        $fqn = $this->resolver->resolve($typeNode);
        return $fqn !== null ? [$fqn] : [];
    }

    // Identifier (built-in types like 'int', 'string') → []
    return [];
}
```

### 4.4 Построение графа с предвычислением (ДОПОЛНЕНО — P1 FIX)

```php
namespace AiMessDetector\Analysis\Dependency;

use AiMessDetector\Core\Dependency\Dependency;
use AiMessDetector\Core\Util\StringSet;

/**
 * Builds DependencyGraph from collected dependencies.
 *
 * IMPORTANT: Precomputes namespace-level Ce/Ca during build for O(1) access.
 */
final class DependencyGraphBuilder
{
    public function __construct(
        private readonly DependencyFilter $filter,
    ) {}

    public function build(array $dependencies): DependencyGraph
    {
        // Index structures
        $efferent = [];     // class → list<Dependency>
        $afferent = [];     // class → list<Dependency>
        $classes = [];      // class → true (set)
        $namespaces = [];   // namespace → list<class>

        // Precomputed namespace metrics
        $namespaceCe = [];  // namespace → int
        $namespaceCa = [];  // namespace → int

        // Phase 1: Build indices
        foreach ($dependencies as $dep) {
            if (!$this->filter->shouldInclude($dep->sourceClass)) {
                continue;
            }

            $classes[$dep->sourceClass] = true;
            $efferent[$dep->sourceClass][] = $dep;

            if ($this->filter->shouldInclude($dep->targetClass)) {
                $afferent[$dep->targetClass][] = $dep;
                $classes[$dep->targetClass] = true;
            }

            // Track namespace membership
            $ns = $this->extractNamespace($dep->sourceClass);
            $namespaces[$ns][$dep->sourceClass] = true;
        }

        // Phase 2: Precompute namespace Ce/Ca
        foreach (array_keys($namespaces) as $namespace) {
            $ceSet = new StringSet();
            $caSet = new StringSet();

            foreach (array_keys($namespaces[$namespace]) as $classFqn) {
                // Ce: unique external targets
                foreach ($efferent[$classFqn] ?? [] as $dep) {
                    $targetNs = $this->extractNamespace($dep->targetClass);
                    if ($targetNs !== $namespace) {
                        $ceSet->add($dep->targetClass);
                    }
                }

                // Ca: unique external sources
                foreach ($afferent[$classFqn] ?? [] as $dep) {
                    $sourceNs = $this->extractNamespace($dep->sourceClass);
                    if ($sourceNs !== $namespace) {
                        $caSet->add($dep->sourceClass);
                    }
                }
            }

            $namespaceCe[$namespace] = $ceSet->count();
            $namespaceCa[$namespace] = $caSet->count();
        }

        return new DependencyGraph(
            efferent: $efferent,
            afferent: $afferent,
            classes: array_keys($classes),
            namespaces: array_map('array_keys', $namespaces),
            namespaceCe: $namespaceCe,
            namespaceCa: $namespaceCa,
        );
    }

    private function extractNamespace(string $fqn): string
    {
        $pos = strrpos($fqn, '\\');
        return $pos !== false ? substr($fqn, 0, $pos) : '';
    }
}
```

### 4.5 Топологическая сортировка с валидацией циклов (ДОПОЛНЕНО — P1 FIX)

```php
namespace AiMessDetector\Analysis;

use AiMessDetector\Core\Metric\GlobalContextCollectorInterface;
use AiMessDetector\Core\Exception\CircularDependencyException;

/**
 * Sorts GlobalContextCollectors by their metric dependencies.
 * Uses Kahn's algorithm with cycle detection.
 */
final class GlobalCollectorSorter
{
    /**
     * @param iterable<GlobalContextCollectorInterface> $collectors
     * @return list<GlobalContextCollectorInterface>
     * @throws CircularDependencyException
     */
    public function sort(iterable $collectors): array
    {
        $collectors = iterator_to_array($collectors);

        // Build provides → collector map
        $providerMap = [];  // metric → collector
        foreach ($collectors as $collector) {
            foreach ($collector->provides() as $metric) {
                $providerMap[$metric] = $collector;
            }
        }

        // Build dependency graph
        $inDegree = [];
        $dependents = [];  // collector → list<collector>

        foreach ($collectors as $collector) {
            $name = $collector->getName();
            $inDegree[$name] = 0;
            $dependents[$name] = [];
        }

        foreach ($collectors as $collector) {
            foreach ($collector->requires() as $requiredMetric) {
                if (isset($providerMap[$requiredMetric])) {
                    $provider = $providerMap[$requiredMetric];
                    $providerName = $provider->getName();
                    $collectorName = $collector->getName();

                    if ($providerName !== $collectorName) {
                        $dependents[$providerName][] = $collector;
                        $inDegree[$collectorName]++;
                    }
                }
            }
        }

        // Kahn's algorithm
        $queue = [];
        foreach ($collectors as $collector) {
            if ($inDegree[$collector->getName()] === 0) {
                $queue[] = $collector;
            }
        }

        $sorted = [];
        while (!empty($queue)) {
            $current = array_shift($queue);
            $sorted[] = $current;

            foreach ($dependents[$current->getName()] as $dependent) {
                $inDegree[$dependent->getName()]--;
                if ($inDegree[$dependent->getName()] === 0) {
                    $queue[] = $dependent;
                }
            }
        }

        // Cycle detection
        if (count($sorted) !== count($collectors)) {
            $remaining = array_filter(
                $collectors,
                fn($c) => $inDegree[$c->getName()] > 0
            );
            $names = array_map(fn($c) => $c->getName(), $remaining);

            throw new CircularDependencyException(
                'Circular dependency detected in GlobalContextCollectors: ' . implode(' → ', $names)
            );
        }

        return $sorted;
    }
}
```

### 4.6 Фильтрация зависимостей

```php
class DependencyFilter
{
    /**
     * Namespaces to include in analysis.
     * If empty, all project classes are included.
     */
    private array $includedNamespaces = [];

    /**
     * Namespaces to exclude (e.g., vendor, tests).
     */
    private array $excludedNamespaces = [
        'PHPUnit\\',
        'Symfony\\',
        'Doctrine\\',
    ];

    public function shouldInclude(string $fqn): bool
    {
        // Always exclude vendor classes
        foreach ($this->excludedNamespaces as $excluded) {
            if (str_starts_with($fqn, $excluded)) {
                return false;
            }
        }

        // If include list is set, only include matching
        if (!empty($this->includedNamespaces)) {
            foreach ($this->includedNamespaces as $included) {
                if (str_starts_with($fqn, $included)) {
                    return true;
                }
            }
            return false;
        }

        return true;
    }
}
```

---

## 5. Интеграция в Analyzer (ПЕРЕРАБОТАНА)

### 5.1 Расширенный Pipeline

```php
final class Analyzer implements AnalyzerInterface
{
    public function __construct(
        private readonly FileDiscoveryInterface $fileDiscovery,
        private readonly FileParserInterface $fileParser,
        private readonly CompositeCollector $compositeCollector,
        private readonly DependencyCollectorInterface $dependencyCollector,
        private readonly DependencyGraphBuilder $graphBuilder,
        private readonly GlobalCollectorSorter $collectorSorter,
        private readonly iterable $globalCollectors,  // GlobalContextCollectorInterface[]
        private readonly RuleExecutorInterface $ruleExecutor,
        private readonly MetricAggregator $aggregator,
    ) {}

    public function analyze(string|array $paths): AnalysisResult
    {
        $repository = new InMemoryMetricRepository();
        $filesAnalyzed = 0;
        $filesSkipped = 0;

        // Reset dependency collector before analysis
        $this->dependencyCollector->reset();

        // Phase 1: Collection (metrics + dependencies)
        foreach ($this->fileDiscovery->discover($paths) as $file) {
            try {
                $ast = $this->fileParser->parse($file);
                $this->compositeCollector->reset();

                // Collect metrics (existing MetricCollectors)
                $metrics = $this->compositeCollector->collect($file, $ast);
                $repository->add(
                    SymbolPath::forFile($file->getPathname()),
                    $metrics,
                    $file->getPathname(),
                    1
                );

                // Collect dependencies (uses same AST!)
                $this->dependencyCollector->collectFromFile($file, $ast);

                $this->registerMethodMetrics($repository, $file->getPathname());
                $filesAnalyzed++;
            } catch (ParseException) {
                $filesSkipped++;
            }
        }

        // Phase 1.5: Build Dependency Graph (with precomputed namespace metrics)
        $allDependencies = $this->dependencyCollector->getAllDependencies();
        $graph = $this->graphBuilder->build($allDependencies);

        // Phase 2: Global Context Metrics (coupling, abstractness, distance)
        $this->executeGlobalCollectors($graph, $repository);

        // Phase 3: Aggregation (existing)
        $this->aggregator->aggregate($repository);

        // Phase 4: Analysis (existing)
        $context = new AnalysisContext($repository, $this->configurationProvider->getRuleOptions());
        $violations = $this->ruleExecutor->execute($context);

        // Phase 5: Return result
        $duration = microtime(true) - $startTime;
        return new AnalysisResult(
            violations: $violations,
            filesAnalyzed: $filesAnalyzed,
            filesSkipped: $filesSkipped,
            duration: $duration,
            metrics: $repository,
        );
    }

    private function executeGlobalCollectors(
        DependencyGraphInterface $graph,
        MetricRepositoryInterface $repository,
    ): void {
        // Sort by metric dependencies (with cycle detection)
        $sorted = $this->collectorSorter->sort($this->globalCollectors);

        foreach ($sorted as $collector) {
            $collector->calculate($graph, $repository);
        }
    }
}
```

### 5.2 DI Configuration

```yaml
# services.yaml
services:
    # Dependency collection (NOT a MetricCollector!)
    AiMessDetector\Analysis\Dependency\DependencyCollector:
        # No tag - injected directly into Analyzer

    AiMessDetector\Analysis\Dependency\DependencyGraphBuilder:
        arguments:
            $filter: '@AiMessDetector\Analysis\Dependency\DependencyFilter'

    AiMessDetector\Analysis\GlobalCollectorSorter: ~

    # Global context collectors
    AiMessDetector\Metrics\Coupling\CouplingCollector:
        tags: ['aimd.global_collector']

    AiMessDetector\Metrics\Coupling\AbstractnessCollector:
        tags: ['aimd.global_collector']

    AiMessDetector\Metrics\Coupling\DistanceCollector:
        tags: ['aimd.global_collector']
```

---

## 6. Edge Cases

### 6.1 Division by Zero

| Случай | Ca | Ce | Формула | Результат |
|--------|----|----|---------|-----------|
| Изолированный класс | 0 | 0 | I = Ce/(Ca+Ce) | `null` |
| Только входящие | 5 | 0 | I = 0/5 | `0.0` (стабильный) |
| Только исходящие | 0 | 5 | I = 5/5 | `1.0` (нестабильный) |
| Пустой namespace | - | - | A = 0/0 | `null` |

### 6.2 PHP-специфичные случаи

| Случай | Поведение |
|--------|-----------|
| `self`, `static`, `parent` | Резолвить в FQN текущего/родительского класса |
| `parent` без extends | Возвращает `null`, зависимость не создаётся |
| Анонимные классы | Игнорировать (нет стабильного FQN) |
| Динамические зависимости (`new $class`) | Игнорировать, логировать в verbose |
| Closures/Arrow functions | Собирать зависимости в параметрах и return type |
| Promoted properties | Один `Dependency(PromotedProperty)`, **НЕ** дублировать Parameter |
| DNF types (PHP 8.2) | Рекурсивно разбирать вложенные union/intersection |

### 6.3 Namespace Edge Cases

| Случай | Поведение |
|--------|-----------|
| Global namespace (без namespace) | Namespace = `''` (пустая строка) |
| Vendor зависимости | По умолчанию исключены из графа |
| Внутренние PHP классы (`\Exception`) | Исключены из графа |
| Несуществующие классы | Включить в Ce, но не в граф |

### 6.4 Конфигурация фильтров

```yaml
# aimd.yaml
coupling:
  include_namespaces:
    - App\
    - Domain\
  exclude_namespaces:
    - App\Tests\
  include_vendor: false  # По умолчанию false
```

---

## 7. Правила анализа

### 7.1 CouplingRule

```php
final class CouplingRule implements HierarchicalRuleInterface
{
    // Class-level: Ce (слишком много зависимостей)
    // - warning: Ce > 15
    // - error: Ce > 25

    // Namespace-level: Ce (слишком связанный модуль)
    // - warning: Ce > 30
    // - error: Ce > 50
}
```

### 7.2 DistanceRule

```php
final class DistanceRule implements RuleInterface
{
    // Namespace-level only: D (отклонение от Main Sequence)
    // - warning: D > 0.3
    // - error: D > 0.5

    // Специальные предупреждения:
    // - A ≈ 0 && I ≈ 0 → "Zone of Pain: concrete and stable, hard to change"
    // - A ≈ 1 && I ≈ 1 → "Zone of Uselessness: abstract and unstable, unused"
}
```

---

## 8. Тестовые кейсы

### 8.1 Unit Tests: DependencyVisitor

```php
// test_extends.php
class Child extends Parent_ {}
// → Dependency('Child', 'Parent_', Extends)

// test_implements_multiple.php
class Service implements LoggerAware, Configurable {}
// → Dependency('Service', 'LoggerAware', Implements)
// → Dependency('Service', 'Configurable', Implements)

// test_union_type.php
function process(Foo|Bar $input): Baz|Qux {}
// → Dependency(-, 'Foo', Parameter)
// → Dependency(-, 'Bar', Parameter)
// → Dependency(-, 'Baz', ReturnType)
// → Dependency(-, 'Qux', ReturnType)

// test_dnf_type.php (PHP 8.2)
function process((Foo&Bar)|Baz $input) {}
// → Dependency(-, 'Foo', Parameter)
// → Dependency(-, 'Bar', Parameter)
// → Dependency(-, 'Baz', Parameter)

// test_promoted_property.php
class Service {
    public function __construct(
        private readonly Logger $logger,
    ) {}
}
// → Dependency('Service', 'Logger', PromotedProperty)
// (НЕ дублировать Parameter + Property)

// test_parent_without_extends.php
class Orphan {
    public function foo(): parent {}  // Invalid but syntactically allowed
}
// → No dependency (parent resolves to null)

// test_use_statements.php
namespace App;
use Vendor\Logger;
use Vendor\Http\{Request, Response};

new Logger();
new Request();
// → Dependency(-, 'Vendor\Logger', New_)
// → Dependency(-, 'Vendor\Http\Request', New_)
```

### 8.2 Unit Tests: DependencyGraph

```php
// test_precomputed_namespace_ce.php
$deps = [
    new Dependency('App\Service\UserService', 'Vendor\Logger', New_),
    new Dependency('App\Service\OrderService', 'Vendor\Logger', New_),  // Same target
];
$graph = $builder->build($deps);
$this->assertSame(1, $graph->getNamespaceCe('App\Service'));  // UNIQUE, O(1)

// test_precomputed_namespace_ca.php
$deps = [
    new Dependency('App\Controller\UserController', 'App\Service\UserService', New_),
    new Dependency('App\Controller\OrderController', 'App\Service\UserService', New_),
];
$graph = $builder->build($deps);
$this->assertSame(1, $graph->getNamespaceCa('App\Service'));  // Unique external namespace
```

### 8.3 Unit Tests: GlobalCollectorSorter

```php
// test_sort_by_dependencies.php
$coupling = new CouplingCollector();      // requires: [], provides: ['coupling.*']
$abstractness = new AbstractnessCollector(); // requires: ['coupling.*', 'classCount.*']
$distance = new DistanceCollector();      // requires: ['coupling.*']

$sorted = $sorter->sort([$distance, $abstractness, $coupling]);

$this->assertSame('coupling', $sorted[0]->getName());
// abstractness and distance can be in any order after coupling

// test_circular_dependency_throws.php
$a = new MockCollector('a', requires: ['b.metric'], provides: ['a.metric']);
$b = new MockCollector('b', requires: ['a.metric'], provides: ['b.metric']);

$this->expectException(CircularDependencyException::class);
$sorter->sort([$a, $b]);
```

### 8.4 Integration Tests

```php
// tests/Integration/CouplingMetricsTest.php
public function testCouplingMetricsEndToEnd(): void
{
    $analyzer = $this->createAnalyzer();
    $result = $analyzer->analyze([__DIR__ . '/fixtures/coupling']);

    // Check class-level metrics
    $serviceMetrics = $result->metrics->get(
        SymbolPath::forClass('App\Service', 'UserService')
    );
    $this->assertSame(2, $serviceMetrics->get('coupling.ce'));
    $this->assertSame(1, $serviceMetrics->get('coupling.ca'));
    $this->assertEqualsWithDelta(0.667, $serviceMetrics->get('coupling.instability'), 0.001);

    // Check namespace-level metrics (precomputed)
    $nsMetrics = $result->metrics->get(
        SymbolPath::forNamespace('App\Service')
    );
    $this->assertNotNull($nsMetrics->get('coupling.abstractness'));
    $this->assertNotNull($nsMetrics->get('coupling.distance'));
}
```

---

## 9. Порядок реализации

### Этап 1: Core Contracts
1. `Dependency` VO
2. `DependencyType` enum
3. `StringSet` utility
4. `MetricRepositoryInterface` (add to existing)
5. `DependencyGraphInterface`
6. `DependencyCollectorInterface`
7. `GlobalContextCollectorInterface`
8. `CircularDependencyException`
9. Unit-тесты для VO и StringSet

**DoD:** PHPStan level 8, unit-тесты для всех VO

### Этап 2: Dependency Collection
1. `DependencyResolver` (use statements, group use, self/parent)
2. `DependencyVisitor` (все 14 типов + DNF)
3. `DependencyCollector`
4. Unit-тесты на все DependencyType

**DoD:** Корректно собирает все 14 типов зависимостей, включая DNF

### Этап 3: Dependency Graph
1. `DependencyFilter`
2. `DependencyGraphBuilder` (с предвычислением namespace Ce/Ca)
3. `DependencyGraph` implementation
4. Unit-тесты для графа

**DoD:** Ca/Ce корректны на class и namespace уровне, O(1) доступ к namespace метрикам

### Этап 4: Pipeline Integration
1. `GlobalCollectorSorter` (топологическая сортировка + валидация циклов)
2. Изменения в `Analyzer` (Phase 1.5 + Phase 2)
3. `GlobalCollectorCompilerPass` для DI
4. Интеграционные тесты

**DoD:** Pipeline работает end-to-end, `composer check` проходит

### Этап 5: Coupling Metrics
1. `CouplingCollector` (Ca, Ce, I)
2. `AbstractnessCollector` (A)
3. `DistanceCollector` (D)
4. Unit-тесты для каждого

**DoD:** Все метрики корректны, edge cases обработаны

### Этап 6: Rules
1. `CouplingRule`
2. `DistanceRule`
3. CLI опции
4. E2E тесты

**DoD:** Правила генерируют корректные Violation

### Этап 7: Documentation
1. `docs/COUPLING.md` — описание метрик
2. Обновить `docs/METRICS.md`
3. Обновить `CLAUDE.md`

**DoD:** Документация полная и актуальная

---

## 10. Definition of Done

### Для DependencyCollector:
- [ ] Собирает все 14 типов зависимостей
- [ ] Корректно резолвит use statements и group use
- [ ] Обрабатывает union/intersection/DNF types
- [ ] Фильтрует builtin типы
- [ ] Резолвит self/static/parent (parent без extends → null)
- [ ] Promoted properties НЕ дублируются как Parameter
- [ ] **НЕ использует MetricBag** для хранения
- [ ] Покрыт unit-тестами (>90%)

### Для DependencyGraph:
- [ ] Ca/Ce корректны на уровне класса
- [ ] Ca/Ce корректны на уровне namespace (UNIQUE!)
- [ ] Namespace Ce/Ca **предвычислены** (O(1) доступ)
- [ ] `isInternalClass()` работает корректно
- [ ] Vendor классы исключены по умолчанию

### Для GlobalContextCollectors:
- [ ] `requires()` возвращает имена **метрик**, не коллекторов
- [ ] `calculate()` использует `MetricRepositoryInterface`, не InMemoryMetricRepository
- [ ] Топологическая сортировка работает корректно
- [ ] Циклические зависимости детектируются с понятной ошибкой

### Для Coupling Metrics:
- [ ] Instability в диапазоне [0, 1] или null
- [ ] Abstractness в диапазоне [0, 1] или null
- [ ] Distance в диапазоне [0, 1] или null
- [ ] Edge cases (division by zero) обработаны

### Для Pipeline:
- [ ] НЕ парсит файлы дважды (один AST на файл)
- [ ] Global collectors выполняются в правильном порядке
- [ ] Производительность: < 20% overhead vs baseline

### Общее:
- [ ] `composer check` проходит (tests + phpstan + deptrac)
- [ ] Документация в `docs/COUPLING.md`
- [ ] Integration test покрывает E2E сценарий

---

## 11. Риски и митигации

| Риск | Вероятность | Митигация |
|------|-------------|-----------|
| Производительность (двойной парсинг) | Низкая | Используем тот же AST в Phase 1 |
| Память (большой граф) | Средняя | String keys, предвычисление namespace метрик |
| Неполный DependencyType | Низкая | Расширили до 14 типов + DNF, покрыли PHP 8.4 |
| Circular dependencies в requires() | Низкая | Валидация через Kahn's algorithm |
| Vendor зависимости | Низкая | Фильтр по умолчанию, конфигурируемый |
| Type safety (Dependency[] в MetricBag) | **Устранён** | Отдельный DependencyCollectorInterface |
| Нарушение слоёв | **Устранён** | MetricRepositoryInterface в Core |
| Неявные зависимости коллекторов | **Устранён** | requires() возвращает метрики |

---

## 12. Будущие расширения

### PageRank для важности классов (v2)
```
// Использовать граф зависимостей для PageRank
// Показывает "центральность" класса в архитектуре
$importance = $graph->calculatePageRank('App\Service\UserService');
```

### Circular Dependency Detection (v2)
```php
interface CircularDependencyDetectorInterface {
    /** @return list<list<string>> Cycles as FQN paths */
    public function detectCycles(): array;
}
```

### Dependency Graph Visualization (v3)
```bash
# Export to DOT format for Graphviz
bin/aimd graph:export --format=dot > deps.dot
dot -Tsvg deps.dot -o deps.svg
```

### Architectural Rules (v3)
```yaml
# aimd.yaml
architecture:
  rules:
    - from: App\Controller\*
      deny: App\Repository\*
      message: "Controllers should not access repositories directly"
```
