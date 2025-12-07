# Dead Code Detection

**Этап:** 3 (Практическая ценность)
**ID:** 3.4
**Сложность:** Высокая
**Зависимости:** DependencyGraph

---

## Обзор

Dead code detection находит код, который никогда не выполняется:

1. **Unused private methods** — приватные методы без вызовов
2. **Unused private properties** — приватные свойства без обращений
3. **Unused parameters** — параметры методов, которые не используются
4. **Unreachable code** — код после return/throw/exit
5. **Unused imports** — use statements без использования

### Почему это важно

- **Maintainability** — мёртвый код создаёт confusion
- **Tech debt** — накапливается со временем
- **Security** — может содержать уязвимости
- **Performance** — autoloader загружает ненужные классы

---

## Scope

### Phase 1 (MVP)

- Unused private methods
- Unused private properties
- Unreachable code after return/throw

### Phase 2

- Unused parameters
- Unused local variables
- Unused imports (use statements)

### Phase 3

- Unused classes (через dependency graph)
- Unused public methods (cross-file analysis)

---

## Архитектура

### Файловая структура

```
src/Metrics/DeadCode/
├── DeadCodeCollector.php          # Координатор
├── UnusedPrivateMethodVisitor.php
├── UnusedPrivatePropertyVisitor.php
├── UnreachableCodeVisitor.php
├── UnusedParameterVisitor.php     # Phase 2
└── UnusedImportVisitor.php        # Phase 2

src/Rules/DeadCode/
├── DeadCodeRule.php               # Основное правило
└── UnusedImportRule.php           # Phase 2
```

---

## UnusedPrivateMethodVisitor

```php
final class UnusedPrivateMethodVisitor extends NodeVisitorAbstract
{
    /** @var array<string, ClassDeadCodeData> */
    private array $classes = [];

    private ?string $currentClass = null;
    private ?string $currentMethod = null;

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Class_ && $node->name !== null) {
            $this->currentClass = $node->namespacedName?->toString()
                ?? $node->name->toString();

            $this->classes[$this->currentClass] = new ClassDeadCodeData();

            // Collect private methods
            foreach ($node->getMethods() as $method) {
                if ($method->isPrivate()) {
                    $this->classes[$this->currentClass]->addPrivateMethod(
                        $method->name->toString(),
                        $method->getLine()
                    );
                }
            }

            // Collect private properties
            foreach ($node->getProperties() as $property) {
                if ($property->isPrivate()) {
                    foreach ($property->props as $prop) {
                        $this->classes[$this->currentClass]->addPrivateProperty(
                            $prop->name->toString(),
                            $property->getLine()
                        );
                    }
                }
            }

            return null;
        }

        if ($node instanceof ClassMethod) {
            $this->currentMethod = $node->name->toString();
            return null;
        }

        // Track method calls
        if ($this->currentClass !== null && $node instanceof MethodCall) {
            if ($node->var instanceof Variable
                && $node->var->name === 'this'
                && $node->name instanceof Identifier
            ) {
                $this->classes[$this->currentClass]->markMethodUsed(
                    $node->name->toString()
                );
            }
        }

        // Track property access
        if ($this->currentClass !== null && $node instanceof PropertyFetch) {
            if ($node->var instanceof Variable
                && $node->var->name === 'this'
                && $node->name instanceof Identifier
            ) {
                $this->classes[$this->currentClass]->markPropertyUsed(
                    $node->name->toString()
                );
            }
        }

        return null;
    }

    public function leaveNode(Node $node): void
    {
        if ($node instanceof Class_) {
            $this->currentClass = null;
        }
        if ($node instanceof ClassMethod) {
            $this->currentMethod = null;
        }
    }

    /**
     * @return array<string, ClassDeadCodeData>
     */
    public function getClassesData(): array
    {
        return $this->classes;
    }
}

final class ClassDeadCodeData
{
    /** @var array<string, int> method => line */
    private array $privateMethods = [];

    /** @var array<string, int> property => line */
    private array $privateProperties = [];

    /** @var array<string, true> */
    private array $usedMethods = [];

    /** @var array<string, true> */
    private array $usedProperties = [];

    public function addPrivateMethod(string $name, int $line): void
    {
        $this->privateMethods[$name] = $line;
    }

    public function addPrivateProperty(string $name, int $line): void
    {
        $this->privateProperties[$name] = $line;
    }

    public function markMethodUsed(string $name): void
    {
        $this->usedMethods[$name] = true;
    }

    public function markPropertyUsed(string $name): void
    {
        $this->usedProperties[$name] = true;
    }

    /**
     * @return array<string, int> method => line
     */
    public function getUnusedMethods(): array
    {
        $unused = [];
        foreach ($this->privateMethods as $method => $line) {
            if (!isset($this->usedMethods[$method])) {
                $unused[$method] = $line;
            }
        }
        return $unused;
    }

    /**
     * @return array<string, int> property => line
     */
    public function getUnusedProperties(): array
    {
        $unused = [];
        foreach ($this->privateProperties as $property => $line) {
            if (!isset($this->usedProperties[$property])) {
                $unused[$property] = $line;
            }
        }
        return $unused;
    }
}
```

---

## UnreachableCodeVisitor

```php
final class UnreachableCodeVisitor extends NodeVisitorAbstract
{
    /** @var list<UnreachableCode> */
    private array $unreachable = [];

    public function enterNode(Node $node): ?int
    {
        // Check function/method bodies
        if ($node instanceof FunctionLike) {
            $stmts = $node->getStmts();
            if ($stmts !== null) {
                $this->checkStatements($stmts);
            }
        }

        // Check if/else/switch bodies
        if ($node instanceof If_
            || $node instanceof ElseIf_
            || $node instanceof Else_
            || $node instanceof Case_
        ) {
            $this->checkStatements($node->stmts);
        }

        // Check loops
        if ($node instanceof For_
            || $node instanceof Foreach_
            || $node instanceof While_
            || $node instanceof Do_
        ) {
            $this->checkStatements($node->stmts);
        }

        // Check try/catch/finally
        if ($node instanceof TryCatch) {
            $this->checkStatements($node->stmts);
            foreach ($node->catches as $catch) {
                $this->checkStatements($catch->stmts);
            }
            if ($node->finally !== null) {
                $this->checkStatements($node->finally->stmts);
            }
        }

        return null;
    }

    private function checkStatements(array $stmts): void
    {
        $foundTerminator = false;
        $terminatorLine = 0;

        foreach ($stmts as $stmt) {
            if ($foundTerminator) {
                $this->unreachable[] = new UnreachableCode(
                    line: $stmt->getLine(),
                    afterLine: $terminatorLine,
                    reason: 'Code after return/throw/exit is unreachable'
                );
                break; // Report only first unreachable
            }

            if ($this->isTerminator($stmt)) {
                $foundTerminator = true;
                $terminatorLine = $stmt->getLine();
            }
        }
    }

    private function isTerminator(Stmt $stmt): bool
    {
        return $stmt instanceof Return_
            || $stmt instanceof Throw_
            || ($stmt instanceof Expression
                && $stmt->expr instanceof Exit_)
            || $stmt instanceof Goto_
            || ($stmt instanceof Break_ && $stmt->num === null)
            || ($stmt instanceof Continue_ && $stmt->num === null);
    }

    /**
     * @return list<UnreachableCode>
     */
    public function getUnreachableCode(): array
    {
        return $this->unreachable;
    }
}

final readonly class UnreachableCode
{
    public function __construct(
        public int $line,
        public int $afterLine,
        public string $reason,
    ) {}
}
```

---

## DeadCodeCollector

```php
final class DeadCodeCollector implements MetricCollectorInterface
{
    private UnusedPrivateMethodVisitor $unusedVisitor;
    private UnreachableCodeVisitor $unreachableVisitor;

    public function __construct()
    {
        $this->reset();
    }

    public function getName(): string
    {
        return 'dead_code';
    }

    public function provides(): array
    {
        return ['unused_methods', 'unused_properties', 'unreachable_code'];
    }

    public function getMetricDefinitions(): array
    {
        return [
            new MetricDefinition(
                'unused_methods',
                SymbolLevel::Class_,
                AggregationStrategy::Sum,
                'Unused Private Methods'
            ),
            new MetricDefinition(
                'unused_properties',
                SymbolLevel::Class_,
                AggregationStrategy::Sum,
                'Unused Private Properties'
            ),
            new MetricDefinition(
                'unreachable_code',
                SymbolLevel::File,
                AggregationStrategy::Sum,
                'Unreachable Code Blocks'
            ),
        ];
    }

    public function getVisitor(): NodeVisitorAbstract
    {
        // Return composite visitor
        return new CompositeVisitor([
            $this->unusedVisitor,
            $this->unreachableVisitor,
        ]);
    }

    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        $bag = new MetricBag();

        // Unused methods/properties per class
        foreach ($this->unusedVisitor->getClassesData() as $className => $data) {
            $unusedMethods = $data->getUnusedMethods();
            $unusedProps = $data->getUnusedProperties();

            $symbolPath = SymbolPath::forClass(
                $this->extractNamespace($className),
                $this->extractClassName($className)
            );

            $bag->setForSymbol($symbolPath, [
                'unused_methods' => count($unusedMethods),
                'unused_properties' => count($unusedProps),
                '_unused_method_details' => $unusedMethods, // For rule
                '_unused_property_details' => $unusedProps,
            ]);
        }

        // Unreachable code per file
        $unreachable = $this->unreachableVisitor->getUnreachableCode();
        $bag->setForSymbol(
            SymbolPath::forFile($file->getPathname()),
            [
                'unreachable_code' => count($unreachable),
                '_unreachable_details' => $unreachable,
            ]
        );

        return $bag;
    }

    public function reset(): void
    {
        $this->unusedVisitor = new UnusedPrivateMethodVisitor();
        $this->unreachableVisitor = new UnreachableCodeVisitor();
    }
}
```

---

## DeadCodeRule

```php
final class DeadCodeRule implements RuleInterface
{
    public function getName(): string
    {
        return 'dead-code';
    }

    public function getCategory(): RuleCategory
    {
        return RuleCategory::DeadCode;
    }

    public function analyze(AnalysisContext $context): array
    {
        $violations = [];

        // Check unused private methods/properties
        foreach ($context->getMetrics()->all(SymbolType::Class_) as $path => $metrics) {
            $unusedMethods = $metrics->get('_unused_method_details') ?? [];
            $unusedProps = $metrics->get('_unused_property_details') ?? [];

            foreach ($unusedMethods as $method => $line) {
                $violations[] = new Violation(
                    rule: $this->getName(),
                    message: sprintf(
                        'Private method "%s" is never used',
                        $method
                    ),
                    symbolPath: SymbolPath::fromString($path),
                    severity: Severity::Warning,
                    location: new Location($line),
                    context: ['type' => 'unused_method'],
                );
            }

            foreach ($unusedProps as $property => $line) {
                $violations[] = new Violation(
                    rule: $this->getName(),
                    message: sprintf(
                        'Private property "$%s" is never used',
                        $property
                    ),
                    symbolPath: SymbolPath::fromString($path),
                    severity: Severity::Warning,
                    location: new Location($line),
                    context: ['type' => 'unused_property'],
                );
            }
        }

        // Check unreachable code
        foreach ($context->getMetrics()->all(SymbolType::File) as $path => $metrics) {
            $unreachable = $metrics->get('_unreachable_details') ?? [];

            foreach ($unreachable as $code) {
                $violations[] = new Violation(
                    rule: $this->getName(),
                    message: sprintf(
                        'Unreachable code after line %d',
                        $code->afterLine
                    ),
                    symbolPath: SymbolPath::fromString($path),
                    severity: Severity::Warning,
                    location: new Location($code->line),
                    context: ['type' => 'unreachable'],
                );
            }
        }

        return $violations;
    }

    public function getDefaultOptions(): array
    {
        return [
            'check_methods' => true,
            'check_properties' => true,
            'check_unreachable' => true,
        ];
    }

    public function getCliAliases(): array
    {
        return [];
    }
}
```

---

## Edge Cases

### 1. Magic Methods

```php
class Foo
{
    private function handleFoo(): void {} // Used via __call

    public function __call($name, $args)
    {
        $method = 'handle' . ucfirst($name);
        return $this->$method(...$args);
    }
}
```

**Решение:** Если класс имеет `__call`, не репортим unused private methods. Добавить опцию `ignore_magic_call`.

### 2. Reflection Usage

```php
class Foo
{
    private function secret(): void {}
}

// Somewhere else
$method = new ReflectionMethod(Foo::class, 'secret');
$method->invoke($foo);
```

**Решение:** Это cross-file analysis, Phase 3. Или suppressions.

### 3. Serialization

```php
class Foo
{
    private string $data; // Used by serialize()

    public function __serialize(): array
    {
        return ['data' => $this->data];
    }
}
```

**Решение:** `__serialize`, `__sleep` методы маркируют все private properties как used.

### 4. Constructor Property Promotion

```php
class Foo
{
    public function __construct(
        private string $unused, // Never accessed after construction
    ) {}
}
```

**Решение:** Promoted properties могут быть "readonly storage". Добавить опцию `ignore_promoted_properties`.

---

## Конфигурация

### YAML

```yaml
rules:
  dead-code:
    check_methods: true
    check_properties: true
    check_unreachable: true
    ignore_magic_call: true
    ignore_promoted_properties: false
```

### Suppressions

```php
class Foo
{
    /** @aimd-ignore dead-code */
    private function legacyMethod(): void {}
}
```

---

## Тестовые случаи

```php
class UnusedPrivateMethodVisitorTest extends TestCase
{
    public function testFindsUnusedPrivateMethod(): void
    {
        $code = <<<'PHP'
        <?php
        class Foo {
            private function unused(): void {}
            private function used(): void {}

            public function bar(): void {
                $this->used();
            }
        }
        PHP;

        $visitor = new UnusedPrivateMethodVisitor();
        // ...

        $data = $visitor->getClassesData()['Foo'];
        $unused = $data->getUnusedMethods();

        $this->assertArrayHasKey('unused', $unused);
        $this->assertArrayNotHasKey('used', $unused);
    }

    public function testIgnoresPublicAndProtectedMethods(): void;
    public function testTracksMethodCallsInDifferentMethods(): void;
    public function testHandlesStaticMethodCalls(): void;
}

class UnusedPrivatePropertyVisitorTest extends TestCase
{
    public function testFindsUnusedPrivateProperty(): void;
    public function testTracksPropertyAccessInMethods(): void;
    public function testHandlesPropertyAccessInClosure(): void;
}

class UnreachableCodeVisitorTest extends TestCase
{
    public function testFindsCodeAfterReturn(): void
    {
        $code = <<<'PHP'
        <?php
        function foo() {
            return 1;
            echo "unreachable";
        }
        PHP;

        $visitor = new UnreachableCodeVisitor();
        // ...

        $unreachable = $visitor->getUnreachableCode();
        $this->assertCount(1, $unreachable);
    }

    public function testFindsCodeAfterThrow(): void;
    public function testFindsCodeAfterExit(): void;
    public function testHandlesNestedBlocks(): void;
    public function testDoesNotReportConditionalReturns(): void;
}

class DeadCodeRuleTest extends TestCase
{
    public function testGeneratesViolationsForUnusedMethods(): void;
    public function testGeneratesViolationsForUnreachableCode(): void;
    public function testRespectsConfiguration(): void;
}
```

---

## Definition of Done

### Phase 1 (MVP)

- [ ] `UnusedPrivateMethodVisitor` реализован
- [ ] `UnusedPrivatePropertyVisitor` реализован
- [ ] `UnreachableCodeVisitor` реализован
- [ ] `DeadCodeCollector` координирует visitors
- [ ] `DeadCodeRule` генерирует violations
- [ ] Unit-тесты для всех visitors
- [ ] Integration-тест
- [ ] YAML конфигурация
- [ ] `composer check` проходит
- [ ] Документация

---

## Будущие улучшения (Phase 2-3)

- [ ] Unused parameters detection
- [ ] Unused local variables
- [ ] Unused imports (use statements)
- [ ] Cross-file unused public methods (requires call graph)
- [ ] Unused classes (via DependencyGraph)
- [ ] IDE integration (quick fixes)
