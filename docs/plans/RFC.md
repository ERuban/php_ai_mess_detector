# RFC — Response for a Class

**Этап:** 3 (Практическая ценность)
**ID:** 3.3
**Сложность:** Низкая
**Зависимости:** DependencyGraph (для внешних методов)

---

## Обзор

RFC (Response for a Class) — метрика, измеряющая количество методов, которые могут быть вызваны в ответ на сообщение к классу.

### Формула

```
RFC = |RS|

Где RS (Response Set) включает:
- Все методы класса (public, protected, private)
- Все методы, вызываемые из методов класса (первый уровень)
```

### Интерпретация

| RFC | Интерпретация |
|-----|---------------|
| 0-20 | Простой класс |
| 20-50 | Средняя сложность |
| 50-100 | Сложный класс |
| > 100 | Очень сложный, трудно тестировать |

### Почему это важно

1. **Тестируемость** — чем выше RFC, тем сложнее написать unit-тесты
2. **Coupling** — высокий RFC = много зависимостей
3. **Понятность** — трудно понять поведение класса
4. **Change propagation** — изменения распространяются широко

---

## Архитектура

### Файловая структура

```
src/Metrics/Coupling/
├── CouplingCollector.php          # существующий
├── RfcCollector.php               # НОВЫЙ
└── RfcVisitor.php                 # НОВЫЙ

src/Rules/Coupling/
├── CouplingRule.php               # существующий
└── RfcRule.php                    # НОВЫЙ
```

### RfcVisitor

```php
final class RfcVisitor extends NodeVisitorAbstract
{
    /** @var array<string, ClassRfcData> className => data */
    private array $classes = [];

    private ?string $currentClass = null;

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Class_ && $node->name !== null) {
            $this->currentClass = $node->namespacedName?->toString()
                ?? $node->name->toString();

            $this->classes[$this->currentClass] = new ClassRfcData();

            // Collect own methods
            foreach ($node->getMethods() as $method) {
                if (!$method->isAbstract()) {
                    $this->classes[$this->currentClass]->addOwnMethod(
                        $method->name->toString()
                    );
                }
            }

            return null;
        }

        // Track method calls inside class methods
        if ($this->currentClass !== null && $node instanceof MethodCall) {
            $methodName = $node->name instanceof Identifier
                ? $node->name->toString()
                : null;

            if ($methodName !== null) {
                // Determine if it's $this-> or external call
                if ($node->var instanceof Variable && $node->var->name === 'this') {
                    // Internal call (already counted)
                } else {
                    // External method call
                    $this->classes[$this->currentClass]->addExternalMethod($methodName);
                }
            }
        }

        // Static method calls
        if ($this->currentClass !== null && $node instanceof StaticCall) {
            $methodName = $node->name instanceof Identifier
                ? $node->name->toString()
                : null;

            if ($methodName !== null) {
                // Check if it's self:: or static:: (internal)
                if ($node->class instanceof Name) {
                    $className = $node->class->toString();
                    if (in_array($className, ['self', 'static', 'parent'], true)) {
                        // Internal, already counted if own method
                    } else {
                        $this->classes[$this->currentClass]->addExternalMethod(
                            $className . '::' . $methodName
                        );
                    }
                }
            }
        }

        // Function calls (global functions)
        if ($this->currentClass !== null && $node instanceof FuncCall) {
            if ($node->name instanceof Name) {
                $funcName = $node->name->toString();
                $this->classes[$this->currentClass]->addExternalMethod($funcName);
            }
        }

        return null;
    }

    public function leaveNode(Node $node): void
    {
        if ($node instanceof Class_) {
            $this->currentClass = null;
        }
    }

    /**
     * @return array<string, ClassRfcData>
     */
    public function getClassesData(): array
    {
        return $this->classes;
    }
}

final class ClassRfcData
{
    /** @var list<string> */
    private array $ownMethods = [];

    /** @var array<string, true> Unique external methods */
    private array $externalMethods = [];

    public function addOwnMethod(string $name): void
    {
        $this->ownMethods[] = $name;
    }

    public function addExternalMethod(string $name): void
    {
        $this->externalMethods[$name] = true;
    }

    public function getRfc(): int
    {
        return count($this->ownMethods) + count($this->externalMethods);
    }

    public function getOwnMethodsCount(): int
    {
        return count($this->ownMethods);
    }

    public function getExternalMethodsCount(): int
    {
        return count($this->externalMethods);
    }
}
```

### RfcCollector

```php
final class RfcCollector implements MetricCollectorInterface
{
    private RfcVisitor $visitor;

    public function __construct()
    {
        $this->visitor = new RfcVisitor();
    }

    public function getName(): string
    {
        return 'rfc';
    }

    public function provides(): array
    {
        return ['rfc', 'rfc_own', 'rfc_external'];
    }

    public function getMetricDefinitions(): array
    {
        return [
            new MetricDefinition(
                'rfc',
                SymbolLevel::Class_,
                AggregationStrategy::Max,
                'Response for a Class'
            ),
            new MetricDefinition(
                'rfc_own',
                SymbolLevel::Class_,
                AggregationStrategy::Sum,
                'RFC - Own Methods'
            ),
            new MetricDefinition(
                'rfc_external',
                SymbolLevel::Class_,
                AggregationStrategy::Sum,
                'RFC - External Methods'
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
            $symbolPath = SymbolPath::forClass(
                $this->extractNamespace($className),
                $this->extractClassName($className)
            );

            $bag->setForSymbol($symbolPath, [
                'rfc' => $data->getRfc(),
                'rfc_own' => $data->getOwnMethodsCount(),
                'rfc_external' => $data->getExternalMethodsCount(),
            ]);
        }

        return $bag;
    }

    public function reset(): void
    {
        $this->visitor = new RfcVisitor();
    }

    private function extractNamespace(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos !== false ? substr($fqcn, 0, $pos) : '';
    }

    private function extractClassName(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos !== false ? substr($fqcn, $pos + 1) : $fqcn;
    }
}
```

### RfcRule

```php
final class RfcRule implements RuleInterface
{
    public function getName(): string
    {
        return 'rfc';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::Coupling;
    }

    public function analyze(AnalysisContext $context): array
    {
        $violations = [];
        $threshold = $this->options->get('threshold', 50);

        foreach ($context->getMetrics()->all(SymbolType::Class_) as $path => $metrics) {
            $rfc = $metrics->get('rfc');

            if ($rfc === null) {
                continue;
            }

            if ($rfc > $threshold) {
                $own = $metrics->get('rfc_own') ?? 0;
                $external = $metrics->get('rfc_external') ?? 0;

                $violations[] = new Violation(
                    rule: $this->getName(),
                    message: sprintf(
                        'RFC %d exceeds threshold %d (%d own + %d external methods). ' .
                        'Consider extracting dependencies.',
                        $rfc,
                        $threshold,
                        $own,
                        $external
                    ),
                    symbolPath: SymbolPath::fromString($path),
                    severity: $rfc > $threshold * 2
                        ? Severity::Error
                        : Severity::Warning,
                    metric: 'rfc',
                    value: $rfc,
                    threshold: $threshold,
                );
            }
        }

        return $violations;
    }

    public function getDefaultOptions(): array
    {
        return [
            'threshold' => 50,
        ];
    }

    public function getCliAliases(): array
    {
        return [
            'rfc-threshold' => 'threshold',
        ];
    }
}
```

---

## Конфигурация

### YAML

```yaml
rules:
  rfc:
    threshold: 50
```

### CLI

```bash
bin/aimd analyze src/ --rfc-threshold=40
```

---

## Примеры

### Низкий RFC (хорошо)

```php
class Calculator
{
    public function add(int $a, int $b): int
    {
        return $a + $b;
    }

    public function subtract(int $a, int $b): int
    {
        return $a - $b;
    }
}

// RFC = 2 (only own methods, no external calls)
```

### Высокий RFC (проблема)

```php
class OrderProcessor
{
    public function process(Order $order): void
    {
        $user = $this->userRepo->find($order->userId);      // +1
        $this->validator->validate($order);                  // +1
        $items = $this->inventoryService->checkStock($order->items); // +1
        $this->priceCalculator->calculate($order);           // +1
        $this->discountService->apply($order, $user);        // +1
        $payment = $this->paymentGateway->process($order);   // +1
        $this->notificationService->notify($user, $order);   // +1
        $this->logger->info('Order processed');              // +1
        $this->eventBus->dispatch(new OrderCreated($order)); // +1
    }
}

// Own methods: 1
// External calls: 9 (find, validate, checkStock, calculate,
//                    apply, process, notify, info, dispatch)
// RFC = 10
```

---

## Вариации RFC

### RFC1 (Strict)

Считает только первый уровень вызовов (как в базовой реализации).

### RFC∞ (Transitive)

Включает все методы в цепочке вызовов. Сложнее вычислить, требует full analysis.

Мы реализуем RFC1 как базовый вариант.

---

## Тестовые случаи

```php
class ClassRfcDataTest extends TestCase
{
    public function testEmptyClass(): void
    {
        $data = new ClassRfcData();
        $this->assertSame(0, $data->getRfc());
    }

    public function testOnlyOwnMethods(): void
    {
        $data = new ClassRfcData();
        $data->addOwnMethod('foo');
        $data->addOwnMethod('bar');

        $this->assertSame(2, $data->getRfc());
        $this->assertSame(2, $data->getOwnMethodsCount());
        $this->assertSame(0, $data->getExternalMethodsCount());
    }

    public function testMixedMethods(): void
    {
        $data = new ClassRfcData();
        $data->addOwnMethod('process');
        $data->addExternalMethod('find');
        $data->addExternalMethod('save');

        $this->assertSame(3, $data->getRfc());
    }

    public function testDuplicateExternalMethodsCounted Once(): void
    {
        $data = new ClassRfcData();
        $data->addExternalMethod('log');
        $data->addExternalMethod('log'); // Same method called twice

        $this->assertSame(1, $data->getExternalMethodsCount());
    }
}

class RfcVisitorTest extends TestCase
{
    public function testCountsOwnMethods(): void
    {
        $code = <<<'PHP'
        <?php
        class Foo {
            public function bar() {}
            protected function baz() {}
            private function qux() {}
        }
        PHP;

        $visitor = new RfcVisitor();
        // ... parse and traverse

        $data = $visitor->getClassesData()['Foo'];
        $this->assertSame(3, $data->getOwnMethodsCount());
    }

    public function testCountsMethodCalls(): void
    {
        $code = <<<'PHP'
        <?php
        class Foo {
            public function bar() {
                $this->helper->process();
                $this->logger->info('test');
            }
        }
        PHP;

        $visitor = new RfcVisitor();
        // ...

        $data = $visitor->getClassesData()['Foo'];
        $this->assertSame(2, $data->getExternalMethodsCount());
    }

    public function testCountsStaticCalls(): void
    {
        $code = <<<'PHP'
        <?php
        class Foo {
            public function bar() {
                Factory::create();
                Cache::get('key');
            }
        }
        PHP;

        // 2 external static methods
    }

    public function testCountsFunctionCalls(): void
    {
        $code = <<<'PHP'
        <?php
        class Foo {
            public function bar() {
                array_map(fn($x) => $x, []);
                strlen('test');
            }
        }
        PHP;

        // 2 external function calls
    }

    public function testIgnoresSelfAndStaticCalls(): void
    {
        $code = <<<'PHP'
        <?php
        class Foo {
            public function bar() {
                self::helper();
                static::process();
            }

            private static function helper() {}
            private static function process() {}
        }
        PHP;

        // These should not add to external count
    }
}

class RfcCollectorTest extends TestCase
{
    public function testCollectsRfcMetrics(): void;
    public function testHandlesMultipleClasses(): void;
    public function testResetsClearsState(): void;
}

class RfcRuleTest extends TestCase
{
    public function testViolationAboveThreshold(): void;
    public function testNoViolationBelowThreshold(): void;
    public function testErrorSeverityForVeryHighRfc(): void;
}
```

---

## Definition of Done

- [ ] `RfcVisitor` отслеживает все типы вызовов
- [ ] `ClassRfcData` корректно вычисляет RFC
- [ ] `RfcCollector` возвращает `rfc`, `rfc_own`, `rfc_external`
- [ ] `RfcRule` генерирует violations
- [ ] Unit-тесты для visitor
- [ ] Integration-тест с реальным кодом
- [ ] CLI alias `--rfc-threshold`
- [ ] YAML конфигурация
- [ ] `composer check` проходит
- [ ] Документация в METRICS.md

---

## Будущие улучшения

- [ ] RFC∞ (transitive) — требует call graph
- [ ] RFC per method (а не только per class)
- [ ] Breakdown by dependency type (method calls vs function calls)
- [ ] Integration с Dependency Graph для точного подсчёта
