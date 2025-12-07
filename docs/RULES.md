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
│   ├── ComplexityRule.php               # Hierarchical: method + class
│   ├── ComplexityOptions.php
│   ├── MethodComplexityOptions.php
│   └── ClassComplexityOptions.php
├── Size/
│   ├── SizeRule.php                    # Hierarchical: class + namespace
│   ├── SizeOptions.php
│   ├── ClassSizeOptions.php
│   └── NamespaceLevelOptions.php
├── Coupling/
│   ├── CouplingRule.php                # Hierarchical: class + namespace (instability)
│   ├── CouplingOptions.php
│   ├── ClassCouplingOptions.php
│   ├── NamespaceCouplingOptions.php
│   ├── DistanceRule.php                # Simple: namespace (distance from main sequence)
│   └── DistanceOptions.php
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

- Метод без метрики `ccn` → пропускать (коллектор не запущен)
- Namespace без классов → `classCount = 0`, не генерировать violation
- Глобальные функции → `SymbolPath::forGlobalFunction(namespace, name)`
- Анонимные классы → не учитывать
- Методы в trait → `SymbolPath::forMethod(namespace, trait, method)`
- Уровень не указан в конфиге → уровень отключён
- `--disable-rule=complexity` → отключает все уровни
- `--disable-rule=complexity.class` → отключает только class-level
