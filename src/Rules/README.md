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

---

## Реализованные правила

| Правило | Категория | Описание | Default Thresholds |
|---------|-----------|----------|-------------------|
| **complexity** | Complexity | Cyclomatic Complexity (CCN) | method: 10/20, class.max: 30/50 |
| **cognitive** | Complexity | Cognitive Complexity | threshold: 15 |
| **npath** | Complexity | NPATH Complexity | method: 200/500, class.max: 500/1000 |
| **size** | Size | Количество методов/классов | class: 15/25, namespace: 10/15 |
| **property-count** | Size | Количество свойств класса | warning: 10, error: 15 |
| **maintainability** | Maintainability | Maintainability Index | warning: 65, error: 20 |
| **lcom** | Structure | Lack of Cohesion (LCOM4) | warning: 2, error: 3 |
| **wmc** | Structure | Weighted Methods per Class | warning: 35, error: 50 |
| **noc** | Structure | Number of Children | warning: 5, error: 10 |
| **inheritance** | Structure | Depth of Inheritance Tree (DIT) | warning: 4, error: 6 |
| **coupling** | Coupling | Instability (Ca/Ce) | class/ns: 0.8/0.95 |
| **distance** | Coupling | Distance from Main Sequence | warning: 0.3, error: 0.5 |
| **circular-dependency** | Architecture | Циклические зависимости | enabled: true |

---

## Иерархические правила

Правила, работающие на нескольких уровнях иерархии кода (method/class/namespace).

**Интерфейс:**
```php
interface HierarchicalRuleInterface extends RuleInterface {
    public function getSupportedLevels(): array; // [RuleLevel::Method, RuleLevel::Class_]
    public function analyzeLevel(RuleLevel $level, AnalysisContext $context): array;
}
```

**CLI с точечной нотацией:**
```bash
--disable-rule=complexity.class    # Отключить конкретный уровень
--only-rule=complexity.method      # Включить только method-level
--disable-rule=complexity          # Отключить всё правило
```

---

## Complexity Rule (Hierarchical)

**Name:** `complexity` | **Category:** Complexity | **Levels:** Method, Class

Проверяет cyclomatic complexity методов и классов.

**Method-level:** Проверяет CCN отдельных методов (default: 10/20)
**Class-level:** Проверяет максимальную CCN методов класса (default: 30/50)

**Конфигурация:**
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

**CLI:** `--cc-warning=10 --cc-error=20 --cc-class-warning=30`

---

## Cognitive Complexity Rule

**Name:** `cognitive` | **Category:** Complexity | **Type:** Simple

Проверяет cognitive complexity методов. В отличие от CCN учитывает:
- **Вложенность** — каждый уровень добавляет штраф
- **Логические цепочки** — `a && b && c` считается как +1 (не +3)
- **Switch** — +1 за весь switch (не за каждый case)

**Конфигурация:**
```yaml
rules:
  cognitive:
    threshold: 15  # warning при превышении
```

**CLI:** `--cognitive-threshold=15`

**Правила подсчёта:**
- `if`, `elseif`, `for`, `foreach`, `while`, `catch`, `?:`, `??` → +1
- Вложенность: каждый уровень добавляет бонус к базовому инкременту
- Guard clauses (`if (!$x) return;`) считаются полностью

---

## Size Rule (Hierarchical)

**Name:** `size` | **Category:** Size | **Levels:** Class, Namespace

**Class-level:** Проверяет количество методов в классе (default: 15/25)
**Namespace-level:** Проверяет количество классов в namespace (default: 10/15)

**Конфигурация:**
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

**CLI:** `--size-class-warning=15 --ns-warning=10`

---

## Property Count Rule

**Name:** `property-count` | **Category:** Size | **Type:** Simple

Проверяет количество свойств в классе (default: 10/15).

**Фильтры (RFC-008):**
- `excludeReadonly: true` — исключить readonly классы
- `excludePromotedOnly: true` — исключить классы с только promoted properties

**CLI:** `--property-exclude-readonly --property-exclude-promoted-only`

---

## Maintainability Rule

**Name:** `maintainability` | **Category:** Maintainability | **Type:** Simple

Проверяет Maintainability Index методов (default: 65/20).
MI = 171 - 5.2×ln(HV) - 0.23×CCN - 16.2×ln(LOC)

**Фильтры (RFC-008):**
- `excludeTests: true` — исключить тестовые файлы
- `minLoc: 10` — минимум LOC для проверки

**CLI:** `--mi-exclude-tests --mi-min-loc=10`

---

## LCOM Rule

**Name:** `lcom` | **Category:** Structure | **Type:** Simple

Проверяет Lack of Cohesion (LCOM4) классов (default: 2/3).
LCOM4 = количество компонентов связности графа методов.

**Фильтры (RFC-008):**
- `excludeReadonly: true` — исключить readonly классы
- `minMethods: 3` — минимум методов для проверки

**CLI:** `--lcom-exclude-readonly --lcom-min-methods=3`

---

## WMC Rule

**Name:** `wmc` | **Category:** Structure | **Type:** Simple

Проверяет Weighted Methods per Class (default: 35/50).
WMC = сумма сложностей всех методов класса.

**Фильтры (RFC-008):**
- `excludeDataClasses: false` — исключить data classes (opt-in)

**CLI:** `--wmc-exclude-data-classes`

---

## NOC Rule

**Name:** `noc` | **Category:** Structure | **Type:** Simple

Проверяет Number of Children — количество прямых наследников (default: 5/10).

---

## Inheritance Rule

**Name:** `inheritance` | **Category:** Structure | **Type:** Simple

Проверяет Depth of Inheritance Tree — глубину дерева наследования (default: 4/6).

---

## Coupling Rule (Hierarchical)

**Name:** `coupling` | **Category:** Coupling | **Levels:** Class, Namespace

Проверяет instability = Ce / (Ca + Ce), где:
- **Ce** — efferent coupling (исходящие зависимости)
- **Ca** — afferent coupling (входящие зависимости)

**Default:** max_instability: 0.8/0.95 для class и namespace

**CLI:** `--coupling-class-warning=0.8 --coupling-ns-warning=0.8`

---

## Distance Rule

**Name:** `distance` | **Category:** Coupling | **Type:** Simple

Проверяет Distance from Main Sequence на уровне namespace.
Distance = |A + I - 1|, где A = abstractness, I = instability.

**Интерпретация:**
- Главная последовательность: A + I = 1
- **Zone of Pain** (D высокий, A≈0, I≈0): сложно изменить
- **Zone of Uselessness** (D высокий, A≈1, I≈1): бесполезные абстракции

**Default:** max_distance: 0.3/0.5

**CLI:** `--distance-warning=0.3 --distance-error=0.5`

---

## Circular Dependency Rule

**Name:** `circular-dependency` | **Category:** Architecture | **Type:** Simple

Обнаруживает циклические зависимости между классами с помощью алгоритма Тарьяна (SCC).

**Severity:**
- **Error** для прямых циклов (A → B → A)
- **Warning** для транзитивных циклов (A → B → C → A)

**Конфигурация:**
```yaml
rules:
  circular-dependency:
    enabled: true
    max_cycle_size: 0  # 0 = report all
```

**CLI:** `--disable-rule=circular-dependency` или `--no-circular-deps`

**Как разбить цикл:**
1. Introduce Interface — зависимость от интерфейса
2. Extract Service — выделить общую зависимость
3. Event-driven — использовать события вместо прямых зависимостей

---

## Создание нового правила

### Простое правило

1. Создать класс `{Name}Rule extends AbstractRule`
2. Реализовать `requires(): array` — требуемые метрики
3. Реализовать `analyze(AnalysisContext): array` — логика проверки
4. Создать класс `{Name}Options implements RuleOptionsInterface`
5. Написать unit-тесты

**Пример:**
```php
final class ExampleRule extends AbstractRule {
    public const NAME = 'example';

    public static function getOptionsClass(): string {
        return ExampleOptions::class;
    }

    public function requires(): array {
        return ['metricName'];
    }

    public function analyze(AnalysisContext $context): array {
        $violations = [];
        foreach ($context->metrics->all(SymbolType::Method) as $method) {
            $value = $context->metrics->get($method->symbolPath, 'metricName');
            if ($value > $this->options->threshold) {
                $violations[] = Violation::create(/* ... */);
            }
        }
        return $violations;
    }
}
```

### Иерархическое правило

1. Создать класс `{Name}Rule extends AbstractRule implements HierarchicalRuleInterface`
2. Реализовать `getSupportedLevels(): array` — список уровней
3. Реализовать `analyzeLevel(RuleLevel, AnalysisContext): array`
4. Создать `{Level}{Name}Options implements LevelOptionsInterface` для каждого уровня
5. Создать `{Name}Options implements HierarchicalRuleOptionsInterface`
6. Написать unit-тесты для каждого уровня

**Автоматическая регистрация:**
- Правила регистрируются автоматически через Symfony DI (autoconfiguration)
- НЕ нужно менять `ContainerFactory` вручную
- Правила должны быть в `src/Rules/{Category}/*Rule.php`

---

## Граничные случаи

- Метод без требуемой метрики → пропускать
- Namespace без классов → не генерировать violation
- Глобальные функции → `SymbolPath::forGlobalFunction(namespace, name)`
- Анонимные классы → не учитывать
- Методы в trait → `SymbolPath::forMethod(namespace, trait, method)`
- `--disable-rule=complexity` → отключает все уровни правила
- `--disable-rule=complexity.class` → отключает только class-level
- DependencyGraph = null → пропустить правила, требующие граф

---

## Фильтрация ложных срабатываний (RFC-008)

Правила поддерживают фильтры для уменьшения false positives:

**Метрики класса:**
- `isReadonly` — класс объявлен как `readonly class`
- `isPromotedPropertiesOnly` — все свойства promoted
- `isDataClass` — методы только геттеры/сеттеры/конструктор

**Конфигурация:**
```yaml
rules:
  lcom:
    exclude_readonly: true
    min_methods: 3
  property-count:
    exclude_readonly: true
    exclude_promoted_only: true
  wmc:
    exclude_data_classes: false  # opt-in
  maintainability:
    exclude_tests: true
    min_loc: 10
```

---

## Связанные документы

- [src/Core/README.md](../Core/README.md) — контракты и интерфейсы
- [src/Metrics/README.md](../Metrics/README.md) — коллекторы метрик
- [docs/ARCHITECTURE.md](../../docs/ARCHITECTURE.md) — общая архитектура
