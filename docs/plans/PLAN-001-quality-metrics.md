# План 001: Метрики качества кода

**Scope:** Halstead, Maintainability Index, Method Counts, LCOM, Depth of Inheritance

---

## 1. Обзор

### Цель
Добавить классические метрики качества кода для оценки сложности, поддерживаемости и связности.

### Метрики

| Метрика | Уровень сбора | Описание |
|---------|---------------|----------|
| Halstead (volume, difficulty, effort, bugs, time) | Method | Сложность на основе операторов/операндов |
| Maintainability Index (MI) | Method/Class | Композитная метрика поддерживаемости |
| Method Counts | Class | Количество методов по видимости |
| LCOM | Class | Lack of Cohesion of Methods |
| Depth of Inheritance | Class | Глубина дерева наследования |

---

## 2. Архитектура

### 2.1 Новые компоненты

```
src/Metrics/
├── Halstead/
│   ├── HalsteadCollector.php
│   ├── HalsteadVisitor.php
│   └── HalsteadMetrics.php          # VO для результатов
├── Maintainability/
│   ├── MaintainabilityIndexCollector.php
│   └── MaintainabilityIndexCalculator.php
├── Structure/
│   ├── MethodCountCollector.php
│   ├── MethodCountVisitor.php
│   ├── LcomCollector.php
│   ├── LcomVisitor.php
│   ├── InheritanceDepthCollector.php
│   └── InheritanceDepthVisitor.php
```

### 2.2 Зависимости между коллекторами

```
MaintainabilityIndexCollector
    ├── requires: HalsteadCollector (volume)
    ├── requires: CyclomaticComplexityCollector (ccn)
    └── requires: LocCollector (loc)
```

**Важно:** MI — derived metric, вычисляется ПОСЛЕ сбора базовых метрик.

---

## 3. Контракты (интерфейсы)

### 3.1 HalsteadMetrics (Value Object)

```php
final readonly class HalsteadMetrics
{
    public function __construct(
        public int $n1,           // unique operators
        public int $n2,           // unique operands
        public int $N1,           // total operators
        public int $N2,           // total operands
    ) {}

    public function vocabulary(): int;      // η = n1 + n2
    public function length(): int;          // N = N1 + N2
    public function volume(): float;        // V = N × log2(η)
    public function difficulty(): float;    // D = (n1/2) × (N2/n2)
    public function effort(): float;        // E = D × V
    public function bugs(): float;          // B = V / 3000
    public function time(): float;          // T = E / 18 (seconds)
}
```

### 3.2 HalsteadCollector

```php
final class HalsteadCollector extends AbstractCollector
    implements MethodMetricsProviderInterface
{
    // Метрики: halstead.volume, halstead.difficulty, halstead.effort,
    //          halstead.bugs, halstead.time

    public function getMetricDefinitions(): array;
    // collectedAt: Method
    // aggregations: Class → [Avg, Max], Namespace → [Avg, Max]
}
```

### 3.3 MaintainabilityIndexCollector

```php
/**
 * Derived collector — вычисляется из других метрик.
 *
 * MI = 171 - 5.2×ln(V) - 0.23×CCN - 16.2×ln(LOC)
 *
 * Где:
 * - V = Halstead Volume
 * - CCN = Cyclomatic Complexity
 * - LOC = Lines of Code
 */
final class MaintainabilityIndexCollector implements DerivedCollectorInterface
{
    public function requires(): array;  // ['halstead', 'cyclomatic-complexity', 'loc']
    public function calculate(MetricBag $sourceBag): MetricBag;
}
```

### 3.4 DerivedCollectorInterface (новый интерфейс)

```php
/**
 * Collector that derives metrics from other collectors' results.
 * Executed AFTER all regular collectors in a separate phase.
 */
interface DerivedCollectorInterface
{
    public function getName(): string;

    /** @return list<string> Names of required collectors */
    public function requires(): array;

    /** Calculate derived metrics from source metrics */
    public function calculate(MetricBag $sourceBag): MetricBag;

    /** @return list<MetricDefinition> */
    public function getMetricDefinitions(): array;
}
```

### 3.5 MethodCountCollector

```php
final class MethodCountCollector extends AbstractCollector
{
    // Метрики на уровне Class:
    // - methodCount (всего, исключая getters/setters)
    // - methodCountTotal (включая getters/setters)
    // - methodCountPublic
    // - methodCountProtected
    // - methodCountPrivate
    // - getterCount
    // - setterCount
}
```

### 3.6 LcomCollector

```php
/**
 * LCOM4 (Lack of Cohesion of Methods) — Henderson-Sellers variant.
 *
 * Считает количество "связных компонент" в графе методов.
 * Два метода связаны, если используют общее свойство.
 *
 * LCOM = 1: идеально связный класс
 * LCOM > 1: класс можно разбить на LCOM частей
 */
final class LcomCollector extends AbstractCollector
{
    // Метрика: lcom (на уровне Class)
    // aggregations: Namespace → [Avg, Max]
}
```

### 3.7 InheritanceDepthCollector

```php
/**
 * Depth of Inheritance Tree (DIT).
 *
 * Считает глубину от класса до корня иерархии.
 * Игнорирует стандартные классы PHP.
 */
final class InheritanceDepthCollector extends AbstractCollector
{
    // Метрика: dit (на уровне Class)
    // aggregations: Namespace → [Avg, Max], Project → [Max]
}
```

---

## 4. Алгоритмы

### 4.1 Halstead: Классификация операторов/операндов

**Операторы (n1, N1):**
- Арифметические: `+`, `-`, `*`, `/`, `%`, `**`
- Логические: `&&`, `||`, `!`, `and`, `or`, `xor`
- Сравнения: `==`, `===`, `!=`, `!==`, `<`, `>`, `<=`, `>=`, `<=>`
- Присваивания: `=`, `+=`, `-=`, `*=`, `/=`, `.=`, `??=`
- Битовые: `&`, `|`, `^`, `~`, `<<`, `>>`
- Управляющие: `if`, `else`, `elseif`, `switch`, `case`, `for`, `foreach`, `while`, `do`, `try`, `catch`, `throw`, `return`, `yield`, `break`, `continue`
- Вызовы: `->`, `::`, `new`, `clone`, `instanceof`
- Прочие: `?:`, `??`, `?->`, `...`, `@`

**Операнды (n2, N2):**
- Переменные: `$var`
- Константы: `true`, `false`, `null`, числа, строки
- Имена функций/методов/классов (при вызове)
- Свойства класса

### 4.2 LCOM4: Алгоритм связных компонент

```
1. Построить граф G = (V, E):
   - V = множество методов класса
   - E = {(m1, m2) | m1 и m2 используют общее свойство}

2. Найти количество связных компонент в G (BFS/DFS)

3. LCOM = количество компонент
```

### 4.3 Depth of Inheritance

```
1. Получить extends класса
2. Если extends === null → DIT = 0
3. Если extends в том же файле → рекурсивно вычислить DIT родителя + 1
4. Если extends внешний:
   - Попробовать загрузить через autoload
   - Если не удалось → DIT = 1 (консервативная оценка)
```

---

## 5. Интеграция в Pipeline

### 5.1 Изменения в CompositeCollector

```php
// Добавить поддержку DerivedCollectorInterface
final class CompositeCollector
{
    /** @var list<MetricCollectorInterface> */
    private array $collectors;

    /** @var list<DerivedCollectorInterface> */
    private array $derivedCollectors;

    public function collect(SplFileInfo $file, array $ast): MetricBag
    {
        // 1. Собрать базовые метрики
        $bag = $this->collectBase($file, $ast);

        // 2. Вычислить derived метрики
        return $this->collectDerived($bag);
    }
}
```

### 5.2 Регистрация в ContainerFactory

```php
// В registerCollectors():
$container->register(HalsteadCollector::class)->addTag('collector');
$container->register(MethodCountCollector::class)->addTag('collector');
$container->register(LcomCollector::class)->addTag('collector');
$container->register(InheritanceDepthCollector::class)->addTag('collector');

// Derived collectors (отдельный tag)
$container->register(MaintainabilityIndexCollector::class)->addTag('derived_collector');
```

---

## 6. Правила анализа

### 6.1 MaintainabilityRule (новое)

```php
// Пороговые значения (настраиваемые):
// MI > 85: хорошо
// MI 65-85: предупреждение
// MI < 65: ошибка

final class MaintainabilityRule implements HierarchicalRuleInterface
{
    public function getSupportedLevels(): array; // [Method, Class]
}
```

### 6.2 LcomRule (новое)

```php
// LCOM > 1: предупреждение (класс можно разбить)
// LCOM > 3: ошибка (класс явно делает слишком много)
```

### 6.3 InheritanceRule (новое)

```php
// DIT > 4: предупреждение
// DIT > 6: ошибка
```

---

## 7. Порядок реализации

### Этап 1: Halstead (3-4 часа)
1. `HalsteadMetrics` VO с формулами
2. `HalsteadVisitor` — классификация операторов/операндов
3. `HalsteadCollector`
4. Unit-тесты

### Этап 2: Maintainability Index (1-2 часа)
1. `DerivedCollectorInterface`
2. Изменения в `CompositeCollector`
3. `MaintainabilityIndexCollector`
4. Unit-тесты

### Этап 3: Method Counts (1-2 часа)
1. `MethodCountVisitor`
2. `MethodCountCollector`
3. Unit-тесты

### Этап 4: LCOM (2-3 часа)
1. `LcomVisitor` — сбор использования свойств
2. Алгоритм связных компонент
3. `LcomCollector`
4. Unit-тесты

### Этап 5: Inheritance Depth (1-2 часа)
1. `InheritanceDepthVisitor`
2. `InheritanceDepthCollector`
3. Unit-тесты

### Этап 6: Правила (2-3 часа)
1. `MaintainabilityRule`
2. `LcomRule`
3. `InheritanceRule`
4. Интеграционные тесты

---

## 8. Definition of Done

### Halstead Collector:
- [x] Реализован collector + visitor (`HalsteadCollector`, `HalsteadVisitor`, `HalsteadMetrics` VO)
- [x] Метрики: halstead.volume, halstead.difficulty, halstead.effort, halstead.bugs, halstead.time
- [x] Unit-тесты (38 тестов)
- [x] PHPStan level 8 без ошибок
- [x] Добавлен в ContainerFactory

### Maintainability Index Collector:
- [x] Реализован `DerivedCollectorInterface` (новый интерфейс)
- [x] Реализован `MaintainabilityIndexCollector`, `MaintainabilityIndexCalculator`
- [x] Изменён `CompositeCollector` для поддержки derived collectors
- [x] Изменён `CollectorCompilerPass` для регистрации derived collectors
- [x] Unit-тесты (17 тестов)
- [x] PHPStan level 8 без ошибок
- [x] Добавлен в ContainerFactory

### Method Counts Collector:
- [x] Реализован collector + visitor (`MethodCountCollector`, `MethodCountVisitor`, `MethodCountMetrics` VO)
- [x] Unit-тесты (20 тестов)
- [x] Добавлен в ContainerFactory

### LCOM Collector:
- [x] Реализован collector + visitor (`LcomCollector`, `LcomVisitor`, `LcomClassData` VO)
- [x] Алгоритм связных компонент (BFS)
- [x] Unit-тесты (18 тестов)
- [x] Добавлен в ContainerFactory

### Inheritance Depth Collector:
- [x] Реализован collector + visitor (`InheritanceDepthCollector`, `InheritanceDepthVisitor`)
- [x] Unit-тесты (19 тестов)
- [x] Добавлен в ContainerFactory

### Правила:
- [x] `MaintainabilityRule` реализовано (с `MaintainabilityOptions`)
- [x] `LcomRule` реализовано (с `LcomOptions`)
- [x] `InheritanceRule` реализовано (с `InheritanceOptions`)
- [x] Поддержка CLI-опций для настройки (через RuleOptionsFactory)

### Общее:
- [x] `composer check` проходит (543 тестов, 0 ошибок PHPStan, 0 violations deptrac)
- [x] E2E тест с реальным кодом (QualityMetricsE2ETest)
- [x] Документация в docs/METRICS.md обновлена

---

**ПЛАН ЗАВЕРШЁН: 2024-12-07**

---

## 9. Тестовые кейсы

### Halstead
- Пустой метод → N=0, V=0
- Метод с одним оператором → volume > 0
- Сложный метод → difficulty, effort > 0

### MI
- Простой getter → MI > 100
- Сложный метод с высоким CCN → MI < 65

### LCOM
- Класс с одним свойством, используемым всеми методами → LCOM = 1
- Класс с двумя независимыми группами методов → LCOM = 2
- God class → LCOM > 5

### DIT
- Класс без extends → DIT = 0
- Класс extends одного уровня → DIT = 1
- Глубокая иерархия → DIT = N

---

## 10. Риски и митигации

| Риск | Митигация |
|------|-----------|
| Halstead для PHP не стандартизован | Использовать определения из PhpMetrics |
| LCOM сложен для трейтов | Игнорировать трейты в v1 |
| DIT с внешними классами | Консервативная оценка (DIT=1) |
| Производительность LCOM | Ленивая загрузка графа, кеширование |
