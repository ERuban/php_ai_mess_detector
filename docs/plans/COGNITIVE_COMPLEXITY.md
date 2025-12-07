# Cognitive Complexity

**Этап:** 1 (Killer Features)
**ID:** 1.1
**Сложность:** Средняя
**Зависимости:** Нет

---

## Обзор

Cognitive Complexity — метрика, разработанная SonarSource, которая измеряет сложность **понимания** кода, а не просто количество путей выполнения (как CCN).

### Отличия от Cyclomatic Complexity

| Аспект | CCN | Cognitive |
|--------|-----|-----------|
| Цель | Количество путей | Сложность понимания |
| `a && b && c` | +3 | +1 (одна цепочка) |
| Вложенность | Не учитывается | Инкремент за уровень |
| `switch` | +N cases | +1 (один выбор) |
| Рекурсия | Не учитывается | +1 |

### Пример

```php
// CCN = 4, Cognitive = 1
function allTrue(bool $a, bool $b, bool $c, bool $d): bool {
    return $a && $b && $c && $d;  // одна логическая цепочка
}

// CCN = 4, Cognitive = 7
function processItems(array $data): void {
    if ($data) {                      // +1
        foreach ($data as $item) {    // +2 (nesting=1)
            if ($item->isValid()) {   // +3 (nesting=2)
                $this->process($item);
            }
        }
    }
}
```

---

## Правила подсчёта

### Базовые инкременты (+1)

| Конструкция | Инкремент |
|-------------|-----------|
| `if`, `elseif`, `else` | +1 |
| `switch` | +1 (не за каждый case!) |
| `for`, `foreach`, `while`, `do-while` | +1 |
| `catch` | +1 |
| `goto`, `break LABEL`, `continue LABEL` | +1 |
| Рекурсивный вызов | +1 |
| Логическая цепочка (`&&`, `\|\|`) | +1 за цепочку |
| Тернарный оператор `?:` | +1 |
| Null coalescing `??` | +1 |

### Инкремент вложенности (+nesting)

За каждый уровень вложенности добавляется бонус:

```php
if ($a) {                    // +1 (nesting=0)
    if ($b) {                // +2 (1 + nesting=1)
        foreach ($c as $d) { // +3 (1 + nesting=2)
            // ...
        }
    }
}
```

**Структуры, увеличивающие nesting:**
- `if`, `elseif`, `else`
- `switch`
- `for`, `foreach`, `while`, `do-while`
- `catch`
- Вложенные функции/closures
- `match` expressions

### Что НЕ увеличивает сложность

- Последовательные `if`/`elseif` (только +1 за всю цепочку)
- `finally` блок
- Простые guards (`if (!$x) return;`)

---

## Архитектура

### Файловая структура

```
src/Metrics/Complexity/
├── CyclomaticComplexityCollector.php  # существующий
├── CyclomaticComplexityVisitor.php    # существующий
├── CognitiveComplexityCollector.php   # НОВЫЙ
└── CognitiveComplexityVisitor.php     # НОВЫЙ

src/Rules/Complexity/
├── ComplexityRule.php                 # существующий
└── CognitiveComplexityRule.php        # НОВЫЙ
```

### CognitiveComplexityVisitor

```php
final class CognitiveComplexityVisitor extends NodeVisitorAbstract
{
    /** @var array<string, int> method/function => complexity */
    private array $complexities = [];

    private int $nestingLevel = 0;

    public function enterNode(Node $node): ?int
    {
        // Увеличить nesting при входе в структуру
        if ($this->isNestingStructure($node)) {
            $this->nestingLevel++;
        }

        // Посчитать инкремент
        if ($this->isComplexityIncrement($node)) {
            $increment = 1 + $this->getNestingBonus($node);
            $this->addToCurrentScope($increment);
        }

        return null;
    }

    public function leaveNode(Node $node): void
    {
        if ($this->isNestingStructure($node)) {
            $this->nestingLevel--;
        }
    }

    private function isNestingStructure(Node $node): bool
    {
        return $node instanceof If_
            || $node instanceof ElseIf_
            || $node instanceof Else_
            || $node instanceof For_
            || $node instanceof Foreach_
            || $node instanceof While_
            || $node instanceof Do_
            || $node instanceof Catch_
            || $node instanceof Switch_
            || $node instanceof Closure
            || $node instanceof ArrowFunction
            || $node instanceof Match_;
    }

    private function isComplexityIncrement(Node $node): bool
    {
        return $node instanceof If_
            || $node instanceof ElseIf_
            || $node instanceof Else_
            || $node instanceof For_
            || $node instanceof Foreach_
            || $node instanceof While_
            || $node instanceof Do_
            || $node instanceof Catch_
            || $node instanceof Switch_
            || $node instanceof Ternary
            || $node instanceof Coalesce
            || $node instanceof Match_
            || $this->isLogicalOperatorChain($node)
            || $this->isRecursiveCall($node)
            || $this->isLabeledJump($node);
    }

    private function getNestingBonus(Node $node): int
    {
        // Некоторые конструкции получают nesting bonus
        if ($node instanceof If_
            || $node instanceof ElseIf_
            || $node instanceof For_
            || $node instanceof Foreach_
            || $node instanceof While_
            || $node instanceof Do_
            || $node instanceof Catch_
            || $node instanceof Switch_
            || $node instanceof Match_
        ) {
            return $this->nestingLevel;
        }

        return 0;
    }
}
```

### CognitiveComplexityCollector

```php
final class CognitiveComplexityCollector implements
    MetricCollectorInterface,
    MethodMetricsProviderInterface
{
    public function getName(): string
    {
        return 'cognitive_complexity';
    }

    public function provides(): array
    {
        return ['cognitive'];
    }

    public function getMetricDefinitions(): array
    {
        return [
            new MetricDefinition(
                'cognitive',
                SymbolLevel::Method,
                AggregationStrategy::Max,  // для класса берём max
                'Cognitive Complexity'
            ),
        ];
    }
}
```

### CognitiveComplexityRule

```php
final class CognitiveComplexityRule implements RuleInterface
{
    public function getName(): string
    {
        return 'cognitive';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::Complexity;
    }

    public function analyze(AnalysisContext $context): array
    {
        $violations = [];

        foreach ($context->getMetrics()->all(SymbolType::Method) as $path => $metrics) {
            $cognitive = $metrics->get('cognitive');
            if ($cognitive === null) {
                continue;
            }

            $threshold = $this->options->get('threshold', 15);

            if ($cognitive > $threshold) {
                $violations[] = new Violation(
                    rule: $this->getName(),
                    message: sprintf(
                        'Cognitive complexity %d exceeds threshold %d',
                        $cognitive,
                        $threshold
                    ),
                    symbolPath: SymbolPath::fromString($path),
                    severity: $cognitive > $threshold * 2
                        ? Severity::Error
                        : Severity::Warning,
                    metric: 'cognitive',
                    value: $cognitive,
                    threshold: $threshold,
                );
            }
        }

        return $violations;
    }

    public function getDefaultOptions(): array
    {
        return [
            'threshold' => 15,
        ];
    }

    public function getCliAliases(): array
    {
        return [
            'cognitive-threshold' => 'threshold',
        ];
    }
}
```

---

## Конфигурация

### YAML

```yaml
rules:
  cognitive:
    threshold: 15  # default
```

### CLI

```bash
bin/aimd analyze src/ --cognitive-threshold=20
```

---

## Тестовые случаи

### Unit Tests для Visitor

```php
class CognitiveComplexityVisitorTest extends TestCase
{
    /** @dataProvider provideComplexityCases */
    public function testComplexity(string $code, int $expected): void
    {
        $visitor = new CognitiveComplexityVisitor();
        // ... parse and traverse
        $this->assertSame($expected, $visitor->getComplexity('testFunction'));
    }

    public static function provideComplexityCases(): iterable
    {
        // Простые случаи
        yield 'empty function' => ['function f() {}', 0];
        yield 'single if' => ['function f($a) { if ($a) {} }', 1];
        yield 'if-else' => ['function f($a) { if ($a) {} else {} }', 2];

        // Вложенность
        yield 'nested if' => [
            'function f($a, $b) { if ($a) { if ($b) {} } }',
            3  // 1 + (1+1 nesting)
        ];

        yield 'triple nested' => [
            'function f($a, $b, $c) { if ($a) { if ($b) { if ($c) {} } } }',
            6  // 1 + 2 + 3
        ];

        // Логические операторы
        yield 'and chain' => [
            'function f($a, $b, $c) { if ($a && $b && $c) {} }',
            2  // 1 (if) + 1 (chain)
        ];

        yield 'mixed operators' => [
            'function f($a, $b, $c, $d) { if ($a && $b || $c && $d) {} }',
            3  // 1 (if) + 2 (two chains)
        ];

        // Switch
        yield 'switch' => [
            'function f($x) { switch ($x) { case 1: case 2: case 3: } }',
            1  // только 1, не за каждый case!
        ];

        // Рекурсия
        yield 'recursion' => [
            'function factorial($n) { return $n <= 1 ? 1 : $n * factorial($n-1); }',
            3  // 1 (ternary) + 1 (<=) + 1 (recursive call)
        ];

        // Реальный пример
        yield 'real world' => [
            <<<'PHP'
            function processOrder($order) {
                if (!$order) {                           // +1
                    return null;
                }

                if ($order->isPaid()) {                  // +1
                    foreach ($order->items as $item) {   // +2 (nesting=1)
                        if ($item->inStock()) {          // +3 (nesting=2)
                            $this->ship($item);
                        } else {                         // +1
                            $this->backorder($item);
                        }
                    }
                } elseif ($order->isPending()) {         // +1
                    $this->remind($order);
                }

                return $order;
            }
            PHP,
            9
        ];
    }
}
```

### Integration Tests

```php
class CognitiveComplexityCollectorTest extends TestCase
{
    public function testCollectsMethodComplexity(): void
    {
        // ... parse file with multiple methods
        // Assert each method has correct cognitive complexity
    }

    public function testAggregatesMaxForClass(): void
    {
        // Class cognitive = max of all method cognitivities
    }
}
```

---

## Definition of Done

- [ ] `CognitiveComplexityVisitor` реализован с полным набором правил
- [ ] `CognitiveComplexityCollector` возвращает корректные `MetricBag`
- [ ] `CognitiveComplexityRule` генерирует `Violation` при превышении порога
- [ ] Unit-тесты для всех случаев из спецификации SonarSource
- [ ] Integration-тест с реальными файлами
- [ ] CLI alias `--cognitive-threshold` работает
- [ ] YAML конфигурация работает
- [ ] `composer check` проходит без ошибок
- [ ] Документация в METRICS.md обновлена

---

## Ссылки

- [SonarSource Cognitive Complexity Whitepaper](https://www.sonarsource.com/resources/cognitive-complexity/)
- [Cognitive Complexity: A New Way of Measuring Understandability](https://www.sonarsource.com/docs/CognitiveComplexity.pdf)
