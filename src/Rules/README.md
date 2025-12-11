# Rules — Реализации правил

## Обзор

Rules — реализации правил статического анализа. Правила **полностью stateless**:
- Не собирают данные — читают из `MetricRepository`
- Не хранят состояние между вызовами
- Один метод `analyze()` — единственная точка входа

### Типы правил

| Тип | Интерфейс | Описание |
|-----|-----------|----------|
| Простое | `RuleInterface` | Один уровень анализа |
| Иерархическое | `HierarchicalRuleInterface` | Несколько уровней (method, class, namespace) |

## Структура

```
Rules/
├── AbstractRule.php                     # Базовый класс
├── Complexity/
│   ├── ComplexityRule.php               # Hierarchical: method + class (CCN)
│   ├── ComplexityOptions.php
│   ├── MethodComplexityOptions.php
│   ├── ClassComplexityOptions.php
│   ├── CognitiveComplexityRule.php      # Hierarchical: method + class (Cognitive)
│   ├── CognitiveComplexityOptions.php
│   ├── MethodCognitiveComplexityOptions.php
│   ├── ClassCognitiveComplexityOptions.php
│   ├── NpathComplexityRule.php          # Hierarchical: method + class (NPATH)
│   ├── NpathComplexityOptions.php
│   ├── MethodNpathComplexityOptions.php
│   └── ClassNpathComplexityOptions.php
├── Size/
│   ├── SizeRule.php                    # Hierarchical: class + namespace
│   ├── SizeOptions.php
│   ├── ClassSizeOptions.php
│   ├── NamespaceLevelOptions.php
│   ├── PropertyCountRule.php           # Simple: class (количество свойств)
│   └── PropertyCountOptions.php
├── Coupling/
│   ├── CouplingRule.php                # Hierarchical: class + namespace (instability)
│   ├── CouplingOptions.php
│   ├── ClassCouplingOptions.php
│   ├── NamespaceCouplingOptions.php
│   ├── DistanceRule.php                # Simple: namespace (distance from main sequence)
│   └── DistanceOptions.php
├── Architecture/
│   ├── CircularDependencyRule.php       # Simple: обнаружение циклов
│   └── CircularDependencyOptions.php
├── Structure/
│   ├── LcomRule.php                     # Simple: class (LCOM4)
│   ├── LcomOptions.php
│   ├── NocRule.php                      # Simple: class (Number of Children)
│   ├── NocOptions.php
│   ├── WmcRule.php                      # Simple: class (Weighted Methods per Class)
│   ├── WmcOptions.php
│   ├── InheritanceRule.php              # Simple: class (DIT)
│   └── InheritanceOptions.php
├── Maintainability/
│   ├── MaintainabilityRule.php          # Simple: method (Maintainability Index)
│   └── MaintainabilityOptions.php
└── Module/                              # [PLANNED]
    └── ModuleComplexityRule.php         # [PLANNED]
```

---

## AbstractRule

Базовый класс для правил.

**Конструктор:** `__construct(RuleOptionsInterface $options)`

**Предоставляет:**
- `protected readonly $options` — доступ к опциям
- Базовые реализации `getName()`, `getDescription()`, `getCategory()`

---

## Иерархические правила (HierarchicalRuleInterface)

Правила, работающие на нескольких уровнях иерархии кода.

### Уровни (RuleLevel)

| Уровень | Enum | Символы | Метрики |
|---------|------|---------|---------|
| Method | `RuleLevel::Method` | Методы, функции | `ccn`, `loc` |
| Class | `RuleLevel::Class_` | Классы, traits, interfaces | `ccn.max`, `methodCount` |
| Namespace | `RuleLevel::Namespace_` | Namespaces | `classCount`, `totalLoc` |

### Интерфейс

```php
interface HierarchicalRuleInterface extends RuleInterface {
    /** @return list<RuleLevel> */
    public function getSupportedLevels(): array;

    /** @return list<Violation> */
    public function analyzeLevel(RuleLevel $level, AnalysisContext $context): array;
}
```

### Конфигурация

```yaml
rules:
  complexity:
    method:
      warning: 10
      error: 20
    class:
      max_warning: 30
      max_error: 50
```

### CLI с точечной нотацией

```bash
# Отключить конкретный уровень
--disable-rule=complexity.class

# Включить только method-level
--only-rule=complexity.method

# Отключить всё правило
--disable-rule=complexity
```

---

## Правило: Complexity (Hierarchical)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `complexity` |
| Category | `Complexity` |
| Requires | `ccn` |
| Levels | Method, Class |

### Method-level

Проверяет cyclomatic complexity отдельных методов.

**Алгоритм:**
1. Итерация по всем методам через `context.metrics.all(SymbolType::Method)`
2. Получение метрики `ccn` для каждого метода
3. Сравнение с порогами `warning` / `error`
4. Генерация `Violation` с `level: RuleLevel::Method`

**Options (MethodComplexityOptions):**

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включён ли уровень |
| `warning` | int | 10 | Порог для warning |
| `error` | int | 20 | Порог для error |

**Violation:**
- **Location:** файл + строка метода
- **SymbolPath:** `forMethod(namespace, class, method)`
- **Message:** `"Cyclomatic complexity is {value}"`
- **Level:** `RuleLevel::Method`

### Class-level

Проверяет максимальную сложность методов класса.

**Алгоритм:**
1. Итерация по всем классам через `context.metrics.all(SymbolType::Class_)`
2. Получение агрегированной метрики `ccn.max`
3. Сравнение с порогами `maxWarning` / `maxError`
4. Генерация `Violation` с `level: RuleLevel::Class_`

**Options (ClassComplexityOptions):**

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включён ли уровень |
| `maxWarning` | int | 30 | Порог max CCN для warning |
| `maxError` | int | 50 | Порог max CCN для error |

**Violation:**
- **Location:** файл + строка класса
- **SymbolPath:** `forClass(namespace, class)`
- **Message:** `"Class has maximum method complexity of {value}"`
- **Level:** `RuleLevel::Class_`

### Legacy конфигурация

Для обратной совместимости поддерживается плоский формат:

```yaml
rules:
  complexity:
    warningThreshold: 10    # → method.warning
    errorThreshold: 20      # → method.error
```

### CLI aliases

| Alias | Maps to |
|-------|---------|
| `cc-warning` | `method.warning` |
| `cc-error` | `method.error` |
| `cc-class-warning` | `class.max_warning` |
| `cc-class-error` | `class.max_error` |

---

## Правило: Size (Hierarchical)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `size` |
| Category | `Size` |
| Requires | `classCount`, `methodCount` |
| Levels | Class, Namespace |

### Class-level

Проверяет количество методов в классе.

**Алгоритм:**
1. Итерация по всем классам через `context.metrics.all(SymbolType::Class_)`
2. Получение метрики `methodCount` для каждого класса
3. Сравнение с порогами `warning` / `error`
4. Генерация `Violation` с `level: RuleLevel::Class_`

**Options (ClassSizeOptions):**

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включён ли уровень |
| `warning` | int | 15 | Порог для warning |
| `error` | int | 25 | Порог для error |

**Violation:**
- **Location:** файл + строка класса
- **SymbolPath:** `forClass(namespace, class)`
- **Message:** `"Class has {value} methods"`
- **Level:** `RuleLevel::Class_`

### Namespace-level

Проверяет количество классов в namespace.

**Алгоритм:**
1. Итерация по всем namespaces через `context.metrics.all(SymbolType::Namespace_)`
2. Получение агрегированной метрики `classCount.sum`
3. Сравнение с порогами `warning` / `error`
4. Генерация `Violation` с `level: RuleLevel::Namespace_`

**Options (NamespaceLevelOptions):**

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включён ли уровень |
| `warning` | int | 10 | Порог для warning |
| `error` | int | 15 | Порог для error |

**Violation:**
- **Location:** первый файл namespace
- **SymbolPath:** `forNamespace(namespace)`
- **Message:** `"Namespace has {count} classes"`
- **Level:** `RuleLevel::Namespace_`

### CLI aliases

| Alias | Maps to |
|-------|---------|
| `size-class-warning` | `class.warning` |
| `size-class-error` | `class.error` |
| `ns-warning` | `namespace.warning` |
| `ns-error` | `namespace.error` |

### Конфигурация

```yaml
rules:
  size:
    class:
      warning: 15
      error: 25
    namespace:
      warning: 10
      error: 15
```

### Legacy конфигурация

Для обратной совместимости поддерживается плоский формат:

```yaml
rules:
  size:
    warningThreshold: 10    # → namespace.warning
    errorThreshold: 15      # → namespace.error
```

---

## Правило: Coupling (Hierarchical)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `coupling` |
| Category | `Coupling` |
| Requires | `instability`, `ca`, `ce` |
| Levels | Class, Namespace |

### Class-level

Проверяет instability отдельных классов.

**Алгоритм:**
1. Итерация по всем классам через `context.metrics.all(SymbolType::Class_)`
2. Получение метрики `instability` для каждого класса
3. Сравнение с порогами `maxInstabilityWarning` / `maxInstabilityError`
4. Генерация `Violation` с `level: RuleLevel::Class_`

**Options (ClassCouplingOptions):**

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включён ли уровень |
| `maxInstabilityWarning` | float | 0.8 | Порог instability для warning |
| `maxInstabilityError` | float | 0.95 | Порог instability для error |

**Violation:**
- **Location:** файл + строка класса
- **SymbolPath:** `forClass(namespace, class)`
- **Message:** `"Class has instability of {value} (Ca={ca}, Ce={ce})"`
- **Level:** `RuleLevel::Class_`

### Namespace-level

Проверяет instability namespace.

**Алгоритм:**
1. Итерация по всем namespaces через `context.metrics.all(SymbolType::Namespace_)`
2. Получение метрики `instability` для каждого namespace
3. Сравнение с порогами `maxInstabilityWarning` / `maxInstabilityError`
4. Генерация `Violation` с `level: RuleLevel::Namespace_`

**Options (NamespaceCouplingOptions):**

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включён ли уровень |
| `maxInstabilityWarning` | float | 0.8 | Порог instability для warning |
| `maxInstabilityError` | float | 0.95 | Порог instability для error |

**Violation:**
- **Location:** первый файл namespace
- **SymbolPath:** `forNamespace(namespace)`
- **Message:** `"Namespace has instability of {value} (Ca={ca}, Ce={ce})"`
- **Level:** `RuleLevel::Namespace_`

### CLI aliases

| Alias | Maps to |
|-------|---------|
| `coupling-class-warning` | `class.max_instability_warning` |
| `coupling-class-error` | `class.max_instability_error` |
| `coupling-ns-warning` | `namespace.max_instability_warning` |
| `coupling-ns-error` | `namespace.max_instability_error` |

### Конфигурация

```yaml
rules:
  coupling:
    class:
      max_instability_warning: 0.8
      max_instability_error: 0.95
    namespace:
      max_instability_warning: 0.8
      max_instability_error: 0.95
```

---

## Правило: Distance

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `distance` |
| Category | `Coupling` |
| Requires | `distance`, `abstractness`, `instability` |
| Levels | Namespace (simple rule) |

### Алгоритм

Проверяет distance from main sequence на уровне namespace.

1. Итерация по всем namespaces через `context.metrics.all(SymbolType::Namespace_)`
2. Получение метрики `distance` для каждого namespace
3. Сравнение с порогами `maxDistanceWarning` / `maxDistanceError`
4. Генерация `Violation`

### Options (DistanceOptions)

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включено ли правило |
| `maxDistanceWarning` | float | 0.3 | Порог distance для warning |
| `maxDistanceError` | float | 0.5 | Порог distance для error |

### Violation

- **Location:** первый файл namespace
- **SymbolPath:** `forNamespace(namespace)`
- **Message:** `"Namespace has distance from main sequence of {value} (A={a}, I={i})"`

### CLI aliases

| Alias | Maps to |
|-------|---------|
| `distance-warning` | `max_distance_warning` |
| `distance-error` | `max_distance_error` |

### Конфигурация

```yaml
rules:
  distance:
    max_distance_warning: 0.3
    max_distance_error: 0.5
```

### Интерпретация

Distance = |A + I - 1|, где A = abstractness, I = instability.

Главная последовательность — линия A + I = 1. Пакеты близко к этой линии сбалансированы:
- Стабильные пакеты должны быть абстрактными
- Нестабильные пакеты должны быть конкретными

Зоны проблем:
- **Zone of Pain** (D высокий, A≈0, I≈0): сложно изменить из-за зависимостей
- **Zone of Uselessness** (D высокий, A≈1, I≈1): бесполезные абстракции

---

## Правило: Cognitive Complexity

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `cognitive` |
| Category | `Complexity` |
| Requires | `cognitive` |
| Type | Simple (не иерархическое) |

### Обзор

Cognitive Complexity — метрика для измерения сложности **понимания** кода, разработанная SonarSource. В отличие от Cyclomatic Complexity, которая считает количество путей выполнения, Cognitive Complexity учитывает:

- **Вложенность** — каждый уровень вложенности добавляет штраф
- **Последовательные операторы** — `&&`/`||` цепочки считаются одним инкрементом
- **Структурная сложность** — `switch` считается как +1, а не за каждый case

**Отличия от CCN:**

| Конструкция | CCN | Cognitive |
|-------------|-----|-----------|
| `a && b && c` | +3 | +1 (одна цепочка) |
| Вложенность | Не учитывается | Инкремент за уровень |
| `switch` (5 cases) | +5 | +1 (один выбор) |
| Рекурсия | Не учитывается | +1 |

### Алгоритм

1. Итерация по всем методам через `context.metrics.all(SymbolType::Method)`
2. Получение метрики `cognitive` для каждого метода
3. Сравнение с порогом `threshold`
4. Генерация `Violation` при превышении
5. Severity зависит от степени превышения (>threshold — Warning, >2*threshold — Error)

### Options

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включено ли правило |
| `threshold` | int | 15 | Порог cognitive complexity для warning |

### Violation

- **Location:** файл + строка метода
- **SymbolPath:** `forMethod(namespace, class, method)`
- **Message:** `"Cognitive complexity {value} exceeds threshold {threshold}"`
- **Context:** текущее значение и порог

### Конфигурация

```yaml
rules:
  cognitive:
    threshold: 15       # default
    enabled: true
```

### CLI aliases

| Alias | Maps to |
|-------|---------|
| `cognitive-threshold` | `threshold` |

**Примеры:**

```bash
# Установить порог 20
bin/aimd analyze src/ --cognitive-threshold=20

# Отключить правило
bin/aimd analyze src/ --disable-rule=cognitive
```

### Правила подсчёта

**Базовые инкременты (+1):**
- `if`, `elseif` (но НЕ `else`)
- `for`, `foreach`, `while`, `do-while`
- `switch` (+1 за весь switch, не за каждый case!)
- `catch` блоки
- Логические цепочки `&&`, `||` (вся цепочка = +1)
- Тернарный оператор `?:`
- Null coalescing `??`
- Рекурсивные вызовы

**Инкремент вложенности:**
Каждый уровень вложенности добавляет дополнительный инкремент к базовым конструкциям:

```php
if ($a) {                    // +1 (nesting=0)
    if ($b) {                // +2 (1 + nesting bonus=1)
        foreach ($c as $d) { // +3 (1 + nesting bonus=2)
            // ...
        }
    }
}
```

Структуры, увеличивающие nesting:
- `if`, `elseif`, `else`
- `for`, `foreach`, `while`, `do-while`
- `switch`, `match`
- `catch`
- Closures, arrow functions

**Что НЕ увеличивает сложность:**
- `finally` блоки
- Простые guards (`if (!$x) return;`)
- Последовательные `if` (без вложенности)

### Примеры

```php
// Cognitive = 1
function allTrue(bool $a, bool $b, bool $c): bool {
    return $a && $b && $c;  // одна логическая цепочка
}

// Cognitive = 7
function processOrder($order): void {
    if (!$order) {                      // +1
        return;
    }

    if ($order->isPaid()) {             // +1
        foreach ($order->items as $item) {  // +2 (nesting=1)
            if ($item->inStock()) {     // +3 (nesting=2)
                $this->ship($item);
            } else {                    // +1
                $this->backorder($item);
            }
        }
    } elseif ($order->isPending()) {    // +1
        $this->remind($order);
    }
}
```

---

## Правило: Circular Dependency

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `circular-dependency` |
| Category | `Architecture` |
| Requires | Dependency Graph |
| Type | Simple (не иерархическое) |

### Обзор

Циклические зависимости (circular dependencies) — антипаттерн, когда компоненты зависят друг от друга напрямую или транзитивно:

```
A → B → C → A  (цикл длины 3)
A → B → A      (цикл длины 2)
```

**Почему это проблема:**
1. Невозможность изолированного тестирования — нельзя протестировать A без B
2. Сложность понимания — unclear ownership и responsibilities
3. Проблемы с загрузкой — autoloader issues, инициализация
4. Архитектурный smell — признак tight coupling

### Алгоритм

1. Получение `DependencyGraph` из `AnalysisContext`
2. Поиск циклов с помощью алгоритма Тарьяна (Tarjan's SCC)
3. Каждая SCC размером > 1 — это цикл
4. Для каждого цикла генерируется `Violation`
5. Severity зависит от размера:
   - **Error** для прямых циклов (A → B → A)
   - **Warning** для транзитивных циклов (A → B → C → A)

### Options

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включено ли правило |
| `max_cycle_size` | int | 0 | Максимальный размер цикла для репорта (0 = все) |

### Violation

- **Location:** файл первого класса в цикле
- **SymbolPath:** `forClass(namespace, class)` первого класса в цикле
- **Message:** `"Circular dependency detected: A → B → C → A"`
- **Severity:** Error для A→B→A, Warning для больших циклов
- **Context:** размер цикла, полный путь, список классов

### Конфигурация

```yaml
rules:
  circular-dependency:
    enabled: true
    max_cycle_size: 0    # 0 = report all, или ограничение
```

### CLI aliases

| Alias | Maps to |
|-------|---------|
| `no-circular-deps` | `enabled: false` |

**Примеры:**

```bash
# Отключить проверку
bin/aimd analyze src/ --disable-rule=circular-dependency

# Или через alias
bin/aimd analyze src/ --no-circular-deps

# Не репортить циклы > 5 классов
bin/aimd analyze src/ --max-cycle-size=5
```

### Вывод примеры

**Text Formatter:**

```
ARCHITECTURE VIOLATIONS

Circular dependency detected: UserService → OrderService → UserService
  at src/Service/UserService.php
  Cycle size: 2
  Full path: App\Service\UserService → App\Service\OrderService → App\Service\UserService

Circular dependency detected: A → B → C → D → A
  at src/A.php
  Cycle size: 4
```

**JSON Formatter:**

```json
{
  "rule": "circular-dependency",
  "message": "Circular dependency detected: UserService → OrderService → UserService",
  "severity": "error",
  "location": {
    "file": "src/Service/UserService.php",
    "line": 5
  },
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

### Примеры циклов

**Прямой цикл (2 класса):**
```php
// UserService.php
class UserService {
    public function __construct(private OrderService $orderService) {}
}

// OrderService.php
class OrderService {
    public function __construct(private UserService $userService) {}  // Цикл!
}
```

**Транзитивный цикл (3+ класса):**
```php
// A → B → C → A
class ServiceA {
    public function __construct(private ServiceB $b) {}
}
class ServiceB {
    public function __construct(private ServiceC $c) {}
}
class ServiceC {
    public function __construct(private ServiceA $a) {}  // Цикл!
}
```

### Как разбить цикл

Типичные решения:
1. **Introduce Interface** — создать интерфейс и зависимость от интерфейса
2. **Extract Service** — выделить общую зависимость
3. **Event-driven** — использовать события вместо прямых зависимостей
4. **Dependency Injection** — перепроверить граф зависимостей

---

## Правило: Module Complexity [PLANNED]

> **Статус:** Не реализован. Раздел описывает планируемую функциональность.

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `module-complexity` |
| Category | `Complexity` |
| Requires | `ccn` |

### Алгоритм analyze()

1. Итерация по настроенным префиксам модулей
2. Получение `AggregatedMetrics` через `forModule(prefix)`
3. Проверка `avgCyclomaticComplexity` против порогов
4. Генерация `Violation` при превышении

### Options

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `modulePrefixes` | array | [] | Префиксы модулей для проверки |
| `avgCcWarning` | float | 8.0 | Порог avg CC для warning |
| `avgCcError` | float | 12.0 | Порог avg CC для error |

---

## Создание нового правила

### Простое правило

1. Создать класс `{Name}Rule` наследующий `AbstractRule`
2. Реализовать `requires(): array` — какие метрики нужны
3. Реализовать `analyze(AnalysisContext): array`
4. Создать класс `{Name}Options implements RuleOptionsInterface`
5. Зарегистрировать в `ContainerFactory::registerRules()`
6. Написать unit-тесты

### Иерархическое правило

1. Создать класс `{Name}Rule` наследующий `AbstractRule` и реализующий `HierarchicalRuleInterface`
2. Реализовать `getSupportedLevels(): array`
3. Реализовать `analyzeLevel(RuleLevel, AnalysisContext): array`
4. Создать `{Level}{Name}Options implements LevelOptionsInterface` для каждого уровня
5. Создать `{Name}Options implements HierarchicalRuleOptionsInterface`
6. Зарегистрировать в `ContainerFactory::registerRules()`
7. Написать unit-тесты для каждого уровня

### Контракт правила

**Методы:**
- `getName(): string`
- `getDescription(): string`
- `getCategory(): RuleCategory`
- `requires(): array<string>`
- `analyze(AnalysisContext $context): array<Violation>`

**Дополнительно для HierarchicalRuleInterface:**
- `getSupportedLevels(): array<RuleLevel>`
- `analyzeLevel(RuleLevel $level, AnalysisContext $context): array<Violation>`

**Static:**
- `getOptionsClass(): class-string<RuleOptionsInterface>`
- `getCliAliases(): array<string, string>` — CLI short aliases для опций

---

## Граничные случаи

### Общие

- Метод без метрики `ccn` → пропускать (коллектор не запущен)
- Namespace без классов → `classCount = 0`, не генерировать violation
- Глобальные функции → `SymbolPath::forGlobalFunction(namespace, name)`
- Анонимные классы → не учитывать
- Методы в trait → `SymbolPath::forMethod(namespace, trait, method)`
- Уровень не указан в конфиге → уровень отключён
- `--disable-rule=complexity` → отключает все уровни
- `--disable-rule=complexity.class` → отключает только class-level

### Cognitive Complexity

- Метод без метрики `cognitive` → пропускать (коллектор не запущен)
- Threshold = 0 → все методы будут violations
- Guard clauses (e.g., `if (!$x) return;`) учитываются в полном объёме
- Последовательные `if` без вложенности → каждый считается отдельно

### Circular Dependency

- DependencyGraph = null → пропустить (не собирались зависимости)
- Self-loop (A → A) → может быть включён или нет в зависимости от реализации
- Self-referencing через интерфейсы → считаются циклом
- max_cycle_size = 0 → репортируются все циклы
- max_cycle_size > 0 → репортируются только циклы размером ≤ limit

---

## Фильтрация ложных срабатываний (RFC-008)

Для уменьшения false positives правила поддерживают дополнительные фильтры на основе характеристик классов.

### Метрики класса для фильтрации

Собираются в `MethodCountCollector`:

| Метрика | Тип | Описание |
|---------|-----|----------|
| `isReadonly` | int (0/1) | Класс объявлен как `readonly class` |
| `isPromotedPropertiesOnly` | int (0/1) | Все свойства — promoted (в конструкторе) |
| `isDataClass` | int (0/1) | Методы только геттеры/сеттеры/конструктор |

### LcomRule

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `excludeReadonly` | bool | true | Исключить readonly классы |
| `minMethods` | int | 3 | Минимум методов для проверки |

**CLI алиасы:**
- `--lcom-exclude-readonly`
- `--lcom-min-methods`

### PropertyCountRule

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `excludeReadonly` | bool | true | Исключить readonly классы |
| `excludePromotedOnly` | bool | true | Исключить классы только с promoted properties |

**CLI алиасы:**
- `--property-exclude-readonly`
- `--property-exclude-promoted-only`

### WmcRule

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `excludeDataClasses` | bool | false | Исключить data classes (opt-in) |

**CLI алиасы:**
- `--wmc-exclude-data-classes`

### MaintainabilityRule

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `excludeTests` | bool | true | Исключить тестовые файлы |
| `minLoc` | int | 10 | Минимум LOC метода для проверки |

**CLI алиасы:**
- `--mi-exclude-tests`
- `--mi-min-loc`

### Пример конфигурации YAML

```yaml
rules:
  lcom:
    enabled: true
    warning: 2
    error: 3
    exclude_readonly: true
    min_methods: 3

  property-count:
    enabled: true
    warning: 10
    error: 15
    exclude_readonly: true
    exclude_promoted_only: true

  wmc:
    enabled: true
    warning: 35
    error: 50
    exclude_data_classes: false  # opt-in

  maintainability:
    enabled: true
    warning: 65
    error: 20
    exclude_tests: true
    min_loc: 10
```
