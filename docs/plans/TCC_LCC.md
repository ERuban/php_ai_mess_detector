# TCC/LCC — Tight/Loose Class Cohesion

**Этап:** 3 (Практическая ценность)
**ID:** 3.2
**Сложность:** Средняя
**Зависимости:** Нет

---

## Обзор

TCC (Tight Class Cohesion) и LCC (Loose Class Cohesion) — метрики связности методов в классе, основанные на использовании общих атрибутов. Это альтернатива LCOM, которая даёт более интуитивные значения.

### Формулы

```
TCC = NDC / NP

Где:
- NDC = Number of Direct Connections (пары методов, использующих общий атрибут)
- NP = Maximum Possible Pairs = N * (N - 1) / 2
- N = количество публичных методов
```

```
LCC = NIC / NP

Где:
- NIC = Number of Indirect Connections
  (пары методов, связанные через цепочку общих атрибутов)
```

### Интерпретация

| TCC | Интерпретация |
|-----|---------------|
| 1.0 | Идеальная связность — все методы используют общие атрибуты |
| 0.5 | Хорошая связность |
| < 0.3 | Низкая связность — класс может нарушать SRP |
| 0.0 | Нет связи между методами |

### Отличия от LCOM

| Аспект | LCOM | TCC/LCC |
|--------|------|---------|
| Диапазон | 0 to ∞ | 0 to 1 |
| Интерпретация | Сложная (чем меньше — лучше) | Простая (1 = идеально) |
| Публичные методы | Все методы | Только public |
| Транзитивность | Нет | LCC учитывает |

---

## Архитектура

### Файловая структура

```
src/Metrics/Cohesion/
├── LcomCollector.php              # существующий
├── LcomVisitor.php                # существующий
├── TccLccCollector.php            # НОВЫЙ
└── TccLccVisitor.php              # НОВЫЙ

src/Rules/Cohesion/
├── LcomRule.php                   # существующий
└── TccRule.php                    # НОВЫЙ
```

### TccLccVisitor

```php
final class TccLccVisitor extends NodeVisitorAbstract
{
    /** @var array<string, ClassCohesionData> */
    private array $classes = [];

    private ?string $currentClass = null;
    private ?string $currentMethod = null;

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Class_ && $node->name !== null) {
            $this->currentClass = $node->namespacedName?->toString()
                ?? $node->name->toString();

            $this->classes[$this->currentClass] = new ClassCohesionData();

            // Collect properties
            foreach ($node->getProperties() as $property) {
                foreach ($property->props as $prop) {
                    $this->classes[$this->currentClass]->addProperty(
                        $prop->name->toString()
                    );
                }
            }

            return null;
        }

        if ($node instanceof ClassMethod && $this->currentClass !== null) {
            // Only public methods for TCC/LCC
            if ($node->isPublic() && !$node->isAbstract()) {
                $this->currentMethod = $node->name->toString();
                $this->classes[$this->currentClass]->addMethod($this->currentMethod);
            }

            return null;
        }

        // Track property access in methods
        if ($this->currentMethod !== null && $this->currentClass !== null) {
            if ($node instanceof PropertyFetch && $node->var instanceof Variable) {
                if ($node->var->name === 'this' && $node->name instanceof Identifier) {
                    $this->classes[$this->currentClass]->addMethodPropertyAccess(
                        $this->currentMethod,
                        $node->name->toString()
                    );
                }
            }
        }

        return null;
    }

    public function leaveNode(Node $node): void
    {
        if ($node instanceof ClassMethod) {
            $this->currentMethod = null;
        }

        if ($node instanceof Class_) {
            $this->currentClass = null;
        }
    }

    /**
     * @return array<string, ClassCohesionData>
     */
    public function getClassesData(): array
    {
        return $this->classes;
    }
}

final class ClassCohesionData
{
    /** @var list<string> */
    private array $properties = [];

    /** @var list<string> */
    private array $methods = [];

    /** @var array<string, list<string>> method => properties accessed */
    private array $methodPropertyAccess = [];

    public function addProperty(string $name): void
    {
        $this->properties[] = $name;
    }

    public function addMethod(string $name): void
    {
        $this->methods[] = $name;
        $this->methodPropertyAccess[$name] = [];
    }

    public function addMethodPropertyAccess(string $method, string $property): void
    {
        if (!isset($this->methodPropertyAccess[$method])) {
            return;
        }

        if (!in_array($property, $this->methodPropertyAccess[$method], true)) {
            $this->methodPropertyAccess[$method][] = $property;
        }
    }

    /**
     * Вычисляет TCC (Tight Class Cohesion).
     */
    public function calculateTcc(): float
    {
        $methods = $this->methods;
        $n = count($methods);

        if ($n < 2) {
            return 1.0; // Single method = perfect cohesion
        }

        $np = $n * ($n - 1) / 2; // Max possible pairs
        $ndc = 0; // Direct connections

        // Check each pair of methods
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if ($this->shareProperty($methods[$i], $methods[$j])) {
                    $ndc++;
                }
            }
        }

        return $ndc / $np;
    }

    /**
     * Вычисляет LCC (Loose Class Cohesion).
     */
    public function calculateLcc(): float
    {
        $methods = $this->methods;
        $n = count($methods);

        if ($n < 2) {
            return 1.0;
        }

        $np = $n * ($n - 1) / 2;

        // Build graph: methods as nodes, edges if they share property
        $graph = $this->buildMethodGraph();

        // Find transitive closure using Floyd-Warshall
        $reachable = $this->computeTransitiveClosure($graph, $methods);

        // Count pairs that are connected (directly or indirectly)
        $nic = 0;
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if ($reachable[$methods[$i]][$methods[$j]] ?? false) {
                    $nic++;
                }
            }
        }

        return $nic / $np;
    }

    private function shareProperty(string $method1, string $method2): bool
    {
        $props1 = $this->methodPropertyAccess[$method1] ?? [];
        $props2 = $this->methodPropertyAccess[$method2] ?? [];

        return count(array_intersect($props1, $props2)) > 0;
    }

    private function buildMethodGraph(): array
    {
        $graph = [];
        $methods = $this->methods;
        $n = count($methods);

        for ($i = 0; $i < $n; $i++) {
            $graph[$methods[$i]] = [];
            for ($j = 0; $j < $n; $j++) {
                if ($i !== $j && $this->shareProperty($methods[$i], $methods[$j])) {
                    $graph[$methods[$i]][] = $methods[$j];
                }
            }
        }

        return $graph;
    }

    private function computeTransitiveClosure(array $graph, array $methods): array
    {
        $reachable = [];

        // Initialize with direct connections
        foreach ($methods as $m1) {
            $reachable[$m1] = [];
            foreach ($methods as $m2) {
                $reachable[$m1][$m2] = in_array($m2, $graph[$m1], true);
            }
        }

        // Floyd-Warshall for transitive closure
        foreach ($methods as $k) {
            foreach ($methods as $i) {
                foreach ($methods as $j) {
                    if ($reachable[$i][$k] && $reachable[$k][$j]) {
                        $reachable[$i][$j] = true;
                    }
                }
            }
        }

        return $reachable;
    }
}
```

### TccLccCollector

```php
final class TccLccCollector implements MetricCollectorInterface
{
    private TccLccVisitor $visitor;

    public function __construct()
    {
        $this->visitor = new TccLccVisitor();
    }

    public function getName(): string
    {
        return 'tcc_lcc';
    }

    public function provides(): array
    {
        return ['tcc', 'lcc'];
    }

    public function getMetricDefinitions(): array
    {
        return [
            new MetricDefinition(
                'tcc',
                SymbolLevel::Class_,
                AggregationStrategy::Average,
                'Tight Class Cohesion'
            ),
            new MetricDefinition(
                'lcc',
                SymbolLevel::Class_,
                AggregationStrategy::Average,
                'Loose Class Cohesion'
            ),
        ];
    }

    public function getVisitor(): NodeVisitorAbstract
    {
        return $this->visitor;
    }

    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        $bag = new MetricBag();

        foreach ($this->visitor->getClassesData() as $className => $data) {
            $tcc = $data->calculateTcc();
            $lcc = $data->calculateLcc();

            $bag->setForSymbol(
                SymbolPath::forClass(
                    $this->extractNamespace($className),
                    $this->extractClassName($className)
                ),
                [
                    'tcc' => round($tcc, 3),
                    'lcc' => round($lcc, 3),
                ]
            );
        }

        return $bag;
    }

    public function reset(): void
    {
        $this->visitor = new TccLccVisitor();
    }
}
```

### TccRule

```php
final class TccRule implements RuleInterface
{
    public function getName(): string
    {
        return 'tcc';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::Cohesion;
    }

    public function analyze(AnalysisContext $context): array
    {
        $violations = [];
        $threshold = $this->options->get('threshold', 0.3);

        foreach ($context->getMetrics()->all(SymbolType::Class_) as $path => $metrics) {
            $tcc = $metrics->get('tcc');

            if ($tcc === null) {
                continue;
            }

            if ($tcc < $threshold) {
                $violations[] = new Violation(
                    rule: $this->getName(),
                    message: sprintf(
                        'Low class cohesion: TCC %.2f is below threshold %.2f. ' .
                        'Consider splitting this class.',
                        $tcc,
                        $threshold
                    ),
                    symbolPath: SymbolPath::fromString($path),
                    severity: $tcc < $threshold / 2
                        ? Severity::Error
                        : Severity::Warning,
                    metric: 'tcc',
                    value: $tcc,
                    threshold: $threshold,
                );
            }
        }

        return $violations;
    }

    public function getDefaultOptions(): array
    {
        return [
            'threshold' => 0.3,
        ];
    }

    public function getCliAliases(): array
    {
        return [
            'tcc-threshold' => 'threshold',
        ];
    }
}
```

---

## Конфигурация

### YAML

```yaml
rules:
  tcc:
    threshold: 0.3  # Minimum acceptable TCC
```

### CLI

```bash
bin/aimd analyze src/ --tcc-threshold=0.4
```

---

## Примеры

### Высокая связность (TCC = 1.0)

```php
class Rectangle
{
    private float $width;
    private float $height;

    public function getWidth(): float
    {
        return $this->width;  // uses $width
    }

    public function getHeight(): float
    {
        return $this->height;  // uses $height
    }

    public function getArea(): float
    {
        return $this->width * $this->height;  // uses both
    }

    public function getPerimeter(): float
    {
        return 2 * ($this->width + $this->height);  // uses both
    }
}

// NDC = 6 (all pairs connected via shared properties)
// NP = 4 * 3 / 2 = 6
// TCC = 6/6 = 1.0
```

### Низкая связность (TCC = 0.0)

```php
class GodClass
{
    private UserRepository $users;
    private OrderRepository $orders;
    private PaymentGateway $payments;

    public function findUser(int $id): User
    {
        return $this->users->find($id);  // only uses $users
    }

    public function createOrder(array $data): Order
    {
        return $this->orders->create($data);  // only uses $orders
    }

    public function processPayment(Payment $p): void
    {
        $this->payments->process($p);  // only uses $payments
    }
}

// NDC = 0 (no methods share properties)
// NP = 3 * 2 / 2 = 3
// TCC = 0/3 = 0.0
```

---

## Тестовые случаи

```php
class ClassCohesionDataTest extends TestCase
{
    public function testPerfectCohesion(): void
    {
        $data = new ClassCohesionData();
        $data->addProperty('prop');
        $data->addMethod('method1');
        $data->addMethod('method2');
        $data->addMethodPropertyAccess('method1', 'prop');
        $data->addMethodPropertyAccess('method2', 'prop');

        $this->assertSame(1.0, $data->calculateTcc());
        $this->assertSame(1.0, $data->calculateLcc());
    }

    public function testNoCohesion(): void
    {
        $data = new ClassCohesionData();
        $data->addProperty('prop1');
        $data->addProperty('prop2');
        $data->addMethod('method1');
        $data->addMethod('method2');
        $data->addMethodPropertyAccess('method1', 'prop1');
        $data->addMethodPropertyAccess('method2', 'prop2');

        $this->assertSame(0.0, $data->calculateTcc());
        $this->assertSame(0.0, $data->calculateLcc());
    }

    public function testPartialCohesion(): void
    {
        // 3 methods: m1-m2 share, m2-m3 share, m1-m3 don't share
        $data = new ClassCohesionData();
        $data->addProperty('a');
        $data->addProperty('b');
        $data->addMethod('m1');
        $data->addMethod('m2');
        $data->addMethod('m3');
        $data->addMethodPropertyAccess('m1', 'a');
        $data->addMethodPropertyAccess('m2', 'a');
        $data->addMethodPropertyAccess('m2', 'b');
        $data->addMethodPropertyAccess('m3', 'b');

        // TCC: pairs (m1,m2) and (m2,m3) share, (m1,m3) don't
        // NDC = 2, NP = 3, TCC = 2/3 ≈ 0.667
        $this->assertEqualsWithDelta(0.667, $data->calculateTcc(), 0.01);

        // LCC: m1 reaches m3 through m2
        // NIC = 3, NP = 3, LCC = 1.0
        $this->assertSame(1.0, $data->calculateLcc());
    }

    public function testSingleMethod(): void
    {
        $data = new ClassCohesionData();
        $data->addMethod('single');

        // Single method = perfect cohesion by definition
        $this->assertSame(1.0, $data->calculateTcc());
    }

    public function testNoMethods(): void
    {
        $data = new ClassCohesionData();

        $this->assertSame(1.0, $data->calculateTcc());
    }
}

class TccLccCollectorTest extends TestCase
{
    public function testCollectsMetricsForClass(): void;
    public function testIgnoresPrivateMethods(): void;
    public function testIgnoresAbstractMethods(): void;
    public function testHandlesInheritedProperties(): void;
}

class TccRuleTest extends TestCase
{
    public function testViolationBelowThreshold(): void;
    public function testNoViolationAboveThreshold(): void;
    public function testErrorSeverityForVeryLowTcc(): void;
}
```

---

## Definition of Done

- [ ] `TccLccVisitor` отслеживает property access в методах
- [ ] `ClassCohesionData` вычисляет TCC и LCC
- [ ] `TccLccCollector` возвращает корректные метрики
- [ ] `TccRule` генерирует violations
- [ ] Unit-тесты для всех edge cases
- [ ] Integration-тест с реальными классами
- [ ] CLI alias `--tcc-threshold`
- [ ] YAML конфигурация
- [ ] `composer check` проходит
- [ ] Документация в METRICS.md

---

## Будущие улучшения

- [ ] TCC для trait methods
- [ ] Method call cohesion (методы вызывают друг друга)
- [ ] Weighted TCC (разные типы связей имеют разный вес)
- [ ] Visual report (граф связей методов)
