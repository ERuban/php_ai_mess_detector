# Circular Dependency Detection

**Этап:** 1 (Killer Features)
**ID:** 1.3
**Сложность:** Низкая
**Зависимости:** DependencyGraph (уже реализован)

---

## Обзор

Циклические зависимости (circular dependencies) — антипаттерн, когда компоненты зависят друг от друга напрямую или транзитивно:

```
A → B → C → A  (цикл длины 3)
A → B → A      (цикл длины 2)
A → A          (self-loop, редко)
```

### Почему это проблема

1. **Невозможность изолированного тестирования** — нельзя протестировать A без B
2. **Сложность понимания** — unclear ownership и responsibilities
3. **Проблемы с загрузкой** — autoloader issues, initialization order
4. **Архитектурный smell** — признак tight coupling

---

## Текущее состояние

В проекте уже реализован `DependencyGraph`:

```php
// src/Analysis/DependencyGraph/DependencyGraph.php
class DependencyGraph
{
    public function getNodes(): array;
    public function getEdges(): array;
    public function getDependencies(string $class): array;
    public function getDependents(string $class): array;
}
```

Нужно только добавить алгоритм поиска циклов.

---

## Архитектура

### Файловая структура

```
src/Analysis/DependencyGraph/
├── DependencyGraph.php           # существующий
├── DependencyGraphBuilder.php    # существующий
├── CircularDependencyDetector.php  # НОВЫЙ
└── Cycle.php                       # НОВЫЙ: value object

src/Rules/Architecture/
└── CircularDependencyRule.php      # НОВЫЙ
```

### Алгоритм

Используем **алгоритм Тарьяна** (Tarjan's SCC) для поиска сильно связных компонент (Strongly Connected Components). Каждая SCC с размером > 1 — это цикл.

```php
final class CircularDependencyDetector
{
    private int $index = 0;
    private array $stack = [];
    private array $onStack = [];
    private array $indices = [];
    private array $lowlinks = [];
    private array $sccs = [];

    /**
     * @return list<Cycle> Все найденные циклы
     */
    public function detect(DependencyGraph $graph): array
    {
        $this->reset();

        foreach ($graph->getNodes() as $node) {
            if (!isset($this->indices[$node])) {
                $this->strongConnect($node, $graph);
            }
        }

        // Фильтруем SCC размера > 1 (это циклы)
        $cycles = [];
        foreach ($this->sccs as $scc) {
            if (count($scc) > 1) {
                $cycles[] = new Cycle($scc, $this->findPath($scc, $graph));
            }
        }

        return $cycles;
    }

    private function strongConnect(string $node, DependencyGraph $graph): void
    {
        $this->indices[$node] = $this->index;
        $this->lowlinks[$node] = $this->index;
        $this->index++;
        $this->stack[] = $node;
        $this->onStack[$node] = true;

        foreach ($graph->getDependencies($node) as $dependency) {
            if (!isset($this->indices[$dependency])) {
                $this->strongConnect($dependency, $graph);
                $this->lowlinks[$node] = min(
                    $this->lowlinks[$node],
                    $this->lowlinks[$dependency]
                );
            } elseif ($this->onStack[$dependency] ?? false) {
                $this->lowlinks[$node] = min(
                    $this->lowlinks[$node],
                    $this->indices[$dependency]
                );
            }
        }

        // Root of SCC
        if ($this->lowlinks[$node] === $this->indices[$node]) {
            $scc = [];
            do {
                $w = array_pop($this->stack);
                $this->onStack[$w] = false;
                $scc[] = $w;
            } while ($w !== $node);

            $this->sccs[] = $scc;
        }
    }

    /**
     * Находит конкретный путь цикла для отображения.
     * @return list<string> Путь: [A, B, C, A]
     */
    private function findPath(array $scc, DependencyGraph $graph): array
    {
        // BFS/DFS для нахождения минимального цикла в SCC
        $start = $scc[0];
        $sccSet = array_flip($scc);

        $queue = [[$start]];
        $visited = [];

        while ($queue) {
            $path = array_shift($queue);
            $current = end($path);

            foreach ($graph->getDependencies($current) as $dep) {
                if (!isset($sccSet[$dep])) {
                    continue; // Вне SCC
                }

                if ($dep === $start && count($path) > 1) {
                    return [...$path, $start]; // Нашли цикл
                }

                if (!isset($visited[$dep])) {
                    $visited[$dep] = true;
                    $queue[] = [...$path, $dep];
                }
            }
        }

        return $scc; // Fallback
    }
}
```

### Cycle Value Object

```php
/**
 * Представляет один цикл зависимостей.
 */
final readonly class Cycle
{
    /**
     * @param list<string> $classes Классы в цикле
     * @param list<string> $path Путь цикла: [A, B, C, A]
     */
    public function __construct(
        public array $classes,
        public array $path,
    ) {}

    public function getSize(): int
    {
        return count($this->classes);
    }

    /**
     * Человекочитаемое представление.
     * "App\A → App\B → App\C → App\A"
     */
    public function toString(): string
    {
        return implode(' → ', $this->path);
    }

    /**
     * Короткое представление (только имена классов без namespace).
     * "A → B → C → A"
     */
    public function toShortString(): string
    {
        $short = array_map(
            fn(string $class) => substr($class, strrpos($class, '\\') + 1),
            $this->path
        );
        return implode(' → ', $short);
    }
}
```

### CircularDependencyRule

```php
final class CircularDependencyRule implements RuleInterface
{
    public function __construct(
        private readonly CircularDependencyDetector $detector,
    ) {}

    public function getName(): string
    {
        return 'circular-dependency';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::Architecture;
    }

    public function analyze(AnalysisContext $context): array
    {
        $graph = $context->getDependencyGraph();
        if ($graph === null) {
            return []; // No dependency info
        }

        $cycles = $this->detector->detect($graph);
        $maxSize = $this->options->get('max_cycle_size', 0); // 0 = any

        $violations = [];
        foreach ($cycles as $cycle) {
            if ($maxSize > 0 && $cycle->getSize() > $maxSize) {
                continue; // Too large to report individually
            }

            $severity = $cycle->getSize() <= 2
                ? Severity::Error      // Direct cycle A→B→A
                : Severity::Warning;   // Transitive cycle

            $violations[] = new Violation(
                rule: $this->getName(),
                message: sprintf(
                    'Circular dependency detected: %s',
                    $cycle->toShortString()
                ),
                symbolPath: SymbolPath::forClass(
                    $this->extractNamespace($cycle->classes[0]),
                    $this->extractClassName($cycle->classes[0])
                ),
                severity: $severity,
                context: [
                    'cycle_size' => $cycle->getSize(),
                    'full_path' => $cycle->toString(),
                    'classes' => $cycle->classes,
                ],
            );
        }

        return $violations;
    }

    public function getDefaultOptions(): array
    {
        return [
            'enabled' => true,
            'max_cycle_size' => 0,  // 0 = report all
        ];
    }

    public function getCliAliases(): array
    {
        return [
            'no-circular-deps' => 'enabled',
        ];
    }
}
```

---

## Интеграция в Analyzer

DependencyGraph уже строится в Analyzer. Нужно только передать его в AnalysisContext:

```php
// В Analyzer::analyze()

$dependencyGraph = $this->graphBuilder->build($dependencies);

$context = new AnalysisContext(
    metrics: $repository,
    dependencyGraph: $dependencyGraph,  // Добавить если не передаётся
);
```

---

## Конфигурация

### YAML

```yaml
rules:
  circular-dependency:
    enabled: true
    max_cycle_size: 10  # Не репортить циклы > 10 классов
```

### CLI

```bash
# Отключить проверку
bin/aimd analyze src/ --disable-rule=circular-dependency

# Или через alias
bin/aimd analyze src/ --no-circular-deps
```

---

## Вывод

### Text Formatter

```
ARCHITECTURE VIOLATIONS

Circular dependency detected: UserService → OrderService → UserService
  at src/Service/UserService.php
  Cycle size: 2
  Full path: App\Service\UserService → App\Service\OrderService → App\Service\UserService

Circular dependency detected: A → B → C → D → A
  at src/A.php
  Cycle size: 4
  Warning: Consider breaking this cycle by introducing an interface
```

### JSON Formatter

```json
{
  "rule": "circular-dependency",
  "message": "Circular dependency detected: UserService → OrderService → UserService",
  "severity": "error",
  "context": {
    "cycle_size": 2,
    "full_path": "App\\Service\\UserService → App\\Service\\OrderService → App\\Service\\UserService",
    "classes": [
      "App\\Service\\UserService",
      "App\\Service\\OrderService"
    ]
  }
}
```

---

## Тестовые случаи

```php
class CircularDependencyDetectorTest extends TestCase
{
    public function testDetectsDirectCycle(): void
    {
        // A → B → A
        $graph = $this->buildGraph([
            'A' => ['B'],
            'B' => ['A'],
        ]);

        $detector = new CircularDependencyDetector();
        $cycles = $detector->detect($graph);

        $this->assertCount(1, $cycles);
        $this->assertSame(['A', 'B'], $cycles[0]->classes);
    }

    public function testDetectsTransitiveCycle(): void
    {
        // A → B → C → A
        $graph = $this->buildGraph([
            'A' => ['B'],
            'B' => ['C'],
            'C' => ['A'],
        ]);

        $detector = new CircularDependencyDetector();
        $cycles = $detector->detect($graph);

        $this->assertCount(1, $cycles);
        $this->assertSame(3, $cycles[0]->getSize());
    }

    public function testDetectsMultipleCycles(): void
    {
        // A → B → A  and  C → D → C
        $graph = $this->buildGraph([
            'A' => ['B'],
            'B' => ['A'],
            'C' => ['D'],
            'D' => ['C'],
        ]);

        $detector = new CircularDependencyDetector();
        $cycles = $detector->detect($graph);

        $this->assertCount(2, $cycles);
    }

    public function testNoCyclesInDAG(): void
    {
        // A → B → C (no cycle)
        $graph = $this->buildGraph([
            'A' => ['B'],
            'B' => ['C'],
            'C' => [],
        ]);

        $detector = new CircularDependencyDetector();
        $cycles = $detector->detect($graph);

        $this->assertEmpty($cycles);
    }

    public function testHandlesSelfLoop(): void
    {
        // A → A
        $graph = $this->buildGraph([
            'A' => ['A'],
        ]);

        $detector = new CircularDependencyDetector();
        $cycles = $detector->detect($graph);

        // Self-loops are technically cycles but size 1
        // Depending on implementation, may or may not be reported
    }

    public function testHandlesComplexGraph(): void
    {
        // Real-world scenario with multiple interleaved cycles
        $graph = $this->buildGraph([
            'UserService' => ['OrderService', 'NotificationService'],
            'OrderService' => ['PaymentService', 'UserService'],
            'PaymentService' => ['NotificationService'],
            'NotificationService' => ['UserService'], // Creates another cycle
        ]);

        $detector = new CircularDependencyDetector();
        $cycles = $detector->detect($graph);

        $this->assertNotEmpty($cycles);
    }
}

class CycleTest extends TestCase
{
    public function testToString(): void
    {
        $cycle = new Cycle(
            classes: ['App\\A', 'App\\B', 'App\\C'],
            path: ['App\\A', 'App\\B', 'App\\C', 'App\\A'],
        );

        $this->assertSame(
            'App\\A → App\\B → App\\C → App\\A',
            $cycle->toString()
        );
    }

    public function testToShortString(): void
    {
        $cycle = new Cycle(
            classes: ['App\\Service\\UserService', 'App\\Service\\OrderService'],
            path: ['App\\Service\\UserService', 'App\\Service\\OrderService', 'App\\Service\\UserService'],
        );

        $this->assertSame(
            'UserService → OrderService → UserService',
            $cycle->toShortString()
        );
    }
}

class CircularDependencyRuleTest extends TestCase
{
    public function testGeneratesViolationForCycle(): void;
    public function testErrorSeverityForDirectCycle(): void;
    public function testWarningSeverityForTransitiveCycle(): void;
    public function testRespectsMaxCycleSize(): void;
    public function testDisabledReturnsEmpty(): void;
}
```

---

## Performance Considerations

Алгоритм Тарьяна имеет сложность O(V + E), где:
- V = количество классов
- E = количество зависимостей

Для проекта с 1000 классов и 5000 зависимостей — это ~10ms.

---

## Definition of Done

- [ ] `CircularDependencyDetector` реализован с алгоритмом Тарьяна
- [ ] `Cycle` value object создан
- [ ] `CircularDependencyRule` генерирует корректные violations
- [ ] Unit-тесты для детектора (все сценарии)
- [ ] Unit-тесты для rule
- [ ] Integration-тест с реальным кодом
- [ ] Вывод в Text и JSON форматтерах
- [ ] `composer check` проходит без ошибок
- [ ] Документация обновлена

---

## Будущие улучшения

- [ ] Предложения по разрыву цикла (introduce interface)
- [ ] Визуализация циклов (интеграция с DOT export)
- [ ] Настройка "допустимых" циклов (allowlist)
- [ ] Cycle impact analysis (сколько классов затронуто)
