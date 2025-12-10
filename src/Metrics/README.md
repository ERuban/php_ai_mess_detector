# Metrics — Коллекторы метрик

## Обзор

Metrics — коллекторы, которые собирают метрики из AST. Каждый коллектор:
- Реализует `MetricCollectorInterface`
- Имеет собственный Visitor для обхода AST
- Возвращает `MetricBag` с собранными метриками

Коллекторы **не интерпретируют** метрики — только собирают. Интерпретация происходит в Rules.

## Структура

```
Metrics/
├── AbstractCollector.php                # Базовый класс
├── ResettableVisitorInterface.php       # Интерфейс для сброса visitor'ов
├── Complexity/
│   ├── CyclomaticComplexityCollector.php
│   ├── CyclomaticComplexityVisitor.php
│   ├── CognitiveComplexityCollector.php # Cognitive Complexity
│   └── CognitiveComplexityVisitor.php
├── Size/
│   ├── LocCollector.php                 # LOC, LLOC, CLOC
│   ├── LocVisitor.php
│   ├── ClassCountCollector.php          # Подсчёт классов
│   └── ClassCountVisitor.php
├── Halstead/
│   ├── HalsteadCollector.php            # Halstead метрики
│   └── HalsteadVisitor.php
├── Maintainability/
│   ├── MaintainabilityIndexCollector.php  # Maintainability Index (derived)
│   └── MaintainabilityIndexCalculator.php
├── Structure/
│   ├── MethodCountCollector.php         # Подсчёт методов
│   ├── MethodCountVisitor.php
│   ├── MethodCountMetrics.php
│   ├── LcomCollector.php                # LCOM4 (Lack of Cohesion of Methods)
│   ├── LcomVisitor.php
│   ├── LcomClassData.php
│   ├── TccLccCollector.php              # TCC/LCC (Tight/Loose Class Cohesion)
│   ├── TccLccVisitor.php
│   ├── TccLccClassData.php
│   ├── InheritanceDepthCollector.php    # DIT (Depth of Inheritance Tree)
│   ├── InheritanceDepthVisitor.php
│   ├── InheritanceClassInfo.php
│   ├── NocCollector.php                 # NOC (Number of Children)
│   ├── RfcCollector.php                 # RFC (Response For Class)
│   └── RfcVisitor.php
└── Coupling/                            # GlobalContextCollectors
    ├── CouplingCollector.php            # Ca, Ce, CBO, Instability
    ├── AbstractnessCollector.php        # Abstractness
    └── DistanceCollector.php            # Distance from main sequence
```

---

## Контракт коллектора (напоминание)

**Методы:**
- `getName(): string` — уникальное имя
- `provides(): array<string>` — какие метрики собирает
- `getMetricDefinitions(): array<MetricDefinition>` — описание метрик и стратегий агрегации
- `getVisitor(): NodeVisitorAbstract` — visitor для AST
- `collect(SplFileInfo $file, array $ast): MetricBag` — сбор после обхода
- `reset(): void` — сброс состояния между файлами

**Опциональные интерфейсы:**
- `MethodMetricsProviderInterface` — предоставляет метрики на уровне методов
- `ClassMetricsProviderInterface` — предоставляет метрики на уровне классов

**Теги DI:** `aimd.collector`

---

## Self-Aggregating Metrics

Система использует паттерн Self-Aggregating Metrics — каждый коллектор декларирует, как его метрики должны агрегироваться. Агрегатор становится generic и не содержит хардкода имён метрик.

### AggregationStrategy (Enum)

Определяет, как значения метрик объединяются при переходе на более высокий уровень иерархии.

| Значение | Описание | Пример |
|----------|----------|--------|
| `Sum` | Сумма значений | `loc.sum`, `ccn.sum` |
| `Average` | Среднее арифметическое | `ccn.avg`, `loc.avg` |
| `Max` | Максимум | `ccn.max` |
| `Min` | Минимум | `mi.min` |
| `Count` | Количество элементов | — |

### SymbolLevel (Enum)

Иерархия символов для агрегации:

```
Project
  └── Namespace
      └── Class/Interface/Trait/Enum
          └── Method/Function

(File — отдельный уровень для file-scoped метрик)
```

| Уровень | Описание |
|---------|----------|
| `Method` | Метод или функция (leaf-level для CCN, Halstead, MI) |
| `Class_` | Класс, интерфейс, трейт, enum |
| `File` | Файл (для LOC, classCount) |
| `Namespace_` | Namespace (агрегация) |
| `Project` | Проект (корень агрегации) |

### MetricDefinition (VO)

Описывает метрику и её стратегии агрегации.

**Поля:**
- `name: string` — базовое имя (`ccn`, `loc`, `classCount`)
- `collectedAt: SymbolLevel` — уровень сбора (Method, File, ...)
- `aggregations: array<SymbolLevel, list<AggregationStrategy>>` — стратегии по уровням

**Методы:**
- `aggregatedName(AggregationStrategy $strategy): string` — возвращает `{name}.{strategy}`
- `getStrategiesForLevel(SymbolLevel $level): list<AggregationStrategy>`
- `hasAggregationsForLevel(SymbolLevel $level): bool`

### Naming Convention

Агрегированные метрики именуются: `{metric}.{strategy}`

| Исходная метрика | Агрегированные имена |
|------------------|---------------------|
| `ccn` (Method) | `ccn.sum`, `ccn.avg`, `ccn.max` |
| `cognitive` (Method) | `cognitive.sum`, `cognitive.avg`, `cognitive.max` |
| `loc` (File) | `loc.sum`, `loc.avg` |
| `classCount` (File) | `classCount.sum` |
| `methodCount` (Class) | `methodCount.sum`, `methodCount.avg`, `methodCount.max` |
| `lcom` (Class) | `lcom.avg`, `lcom.max` |
| `tcc` (Class) | `tcc.avg`, `tcc.max` |
| `lcc` (Class) | `lcc.avg`, `lcc.max` |
| `dit` (Class) | `dit.avg`, `dit.max` |
| `rfc` (Class) | `rfc.sum`, `rfc.avg`, `rfc.max` |
| `mi` (Method) | `mi.avg`, `mi.min` |

---

## Коллектор: Cyclomatic Complexity

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `cyclomatic-complexity` |
| Provides | `ccn` |

### Алгоритм

CC = 1 + количество точек ветвления:

| Конструкция | Вклад |
|-------------|-------|
| `if` | +1 |
| `elseif` | +1 |
| `while` | +1 |
| `for` | +1 |
| `foreach` | +1 |
| `case` (в switch) | +1 |
| `catch` | +1 |
| `&&`, `and` | +1 |
| `\|\|`, `or` | +1 |
| `?:` (тернарный) | +1 |
| `??` (null coalescing) | +1 (опционально) |
| `?->` (nullsafe) | +1 (опционально) |

### MetricDefinition

```php
new MetricDefinition(
    name: 'ccn',
    collectedAt: SymbolLevel::Method,
    aggregations: [
        SymbolLevel::Class_->value => [Sum, Average, Max],
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

---

## Коллектор: Cognitive Complexity

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `cognitive-complexity` |
| Provides | `cognitive` |

### Описание

Cognitive Complexity — метрика, разработанная SonarSource, которая измеряет **сложность понимания** кода человеком, а не просто количество путей выполнения (как CCN).

### Отличия от Cyclomatic Complexity

| Аспект | CCN | Cognitive |
|--------|-----|-----------|
| Цель | Количество путей выполнения | Сложность понимания |
| `a && b && c` | +3 | +1 (одна логическая цепочка) |
| Вложенность | Не учитывается | Инкремент за каждый уровень |
| `switch` | +N cases | +1 (один выбор) |
| Рекурсия | Не учитывается | +1 |

### Алгоритм

**Базовые инкременты (+1):**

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
| `match` expression | +1 |

**Инкремент вложенности (+nesting):**

За каждый уровень вложенности добавляется бонус к базовому инкременту:

```php
if ($a) {                    // +1 (базовый, nesting=0)
    if ($b) {                // +2 (1 + nesting=1)
        foreach ($c as $d) { // +3 (1 + nesting=2)
            // ...
        }
    }
}
```

Структуры, увеличивающие nesting:
- `if`, `elseif`, `else`
- `switch`
- `for`, `foreach`, `while`, `do-while`
- `catch`
- Вложенные функции/closures
- `match` expressions

### Примеры

```php
// CCN = 4, Cognitive = 1
function allTrue(bool $a, bool $b, bool $c, bool $d): bool {
    return $a && $b && $c && $d;  // одна логическая цепочка
}

// CCN = 4, Cognitive = 7
function processItems(array $data): void {
    if ($data) {                      // +1
        foreach ($data as $item) {    // +2 (1 + nesting=1)
            if ($item->isValid()) {   // +3 (1 + nesting=2)
                $this->process($item);
            }
        }
    }
}
```

### Интерпретация

| Cognitive | Интерпретация |
|-----------|---------------|
| 0-10 | Простой, понятный код |
| 11-15 | Средняя сложность |
| 16-25 | Сложный код, требует внимания |
| 25+ | Очень сложный, рефакторинг необходим |

### MetricDefinition

```php
new MetricDefinition(
    name: 'cognitive',
    collectedAt: SymbolLevel::Method,
    aggregations: [
        SymbolLevel::Class_->value => [Sum, Average, Max],
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

---

## Коллектор: LOC (Lines of Code)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `loc` |
| Provides | `loc`, `lloc`, `cloc` |

### Метрики

| Метрика | Описание |
|---------|----------|
| `loc` | Общее количество строк |
| `lloc` | Логические строки (без пустых и комментариев) |
| `cloc` | Строки комментариев |

### MetricDefinition

```php
new MetricDefinition(
    name: 'loc', // аналогично для 'lloc', 'cloc'
    collectedAt: SymbolLevel::File,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average],
        SymbolLevel::Project->value => [Sum, Average],
    ],
)
```

---

## Коллектор: Class Count

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `class-count` |
| Provides | `classCount`, `interfaceCount`, `traitCount`, `enumCount` |

### Visitor

Обрабатывает:
- `Class_` (именованные, не анонимные)
- `Interface_`
- `Trait_`
- `Enum_`

### MetricDefinition

```php
new MetricDefinition(
    name: 'classCount', // аналогично для остальных
    collectedAt: SymbolLevel::File,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum],
        SymbolLevel::Project->value => [Sum],
    ],
)
```

---

## Коллектор: Halstead

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `halstead` |
| Provides | `halstead.volume`, `halstead.difficulty`, `halstead.effort`, `halstead.bugs`, `halstead.time` |

### Метрики

| Метрика | Формула | Описание |
|---------|---------|----------|
| n1 | — | Уникальные операторы |
| n2 | — | Уникальные операнды |
| N1 | — | Всего операторов |
| N2 | — | Всего операндов |
| Vocabulary | n1 + n2 | Словарь |
| Length | N1 + N2 | Длина программы |
| Volume | Length × log₂(Vocabulary) | Объём |
| Difficulty | (n1/2) × (N2/n2) | Сложность |
| Effort | Volume × Difficulty | Усилие |
| Bugs | Volume / 3000 | Оценка багов |
| Time | Effort / 18 | Время (секунды) |

### Методология Halstead

AIMD использует **семантический подход** к классификации токенов — считает только элементы,
несущие смысловую нагрузку, игнорируя синтаксический "шум" (скобки, запятые, точки с запятой).

**Операторы (n1, N1) — действия над данными:**
- Арифметические: `+`, `-`, `*`, `/`, `%`, `**`
- Логические: `&&`, `||`, `!`, `and`, `or`, `xor`
- Сравнения: `==`, `===`, `!=`, `<`, `>`, `<=`, `>=`, `<=>`
- Присваивания: `=`, `+=`, `-=`, `*=`, `/=`, `??=`
- Битовые: `&`, `|`, `^`, `~`, `<<`, `>>`
- Control flow: `if`, `else`, `switch`, `case`, `for`, `foreach`, `while`, `do`, `return`, `throw`, `try`, `catch`
- Доступ: `->`, `::`, `??`
- Вызовы: function call, method call, `new`
- Массивы: `[]`, `array()`

**Операнды (n2, N2) — данные:**
- Переменные: `$var`, `$this`
- Литералы: числа, строки, `true`, `false`, `null`
- Константы: `CONST_NAME`, `self::CONST`
- Идентификаторы: имена функций, методов, классов

**НЕ считается (синтаксический "шум"):**
- Точка с запятой: `;`
- Скобки: `(`, `)`, `{`, `}`, `[`, `]`
- Запятые: `,`
- Двоеточия в типах: `: int`

#### Отличия от PDepend

PDepend использует токен-ориентированный подход, считая синтаксические элементы (`;`, `(`, `,`)
как операторы. Это приводит к завышенным значениям:
- **Difficulty:** +75-220%
- **Effort:** +100-350%

AIMD следует оригинальной методологии Halstead (1977), измеряя семантическую сложность кода,
а не синтаксическую плотность.

**Подробности реализации:** См. docblock в `HalsteadCollector.php` и `HalsteadVisitor.php`

### MetricDefinition

```php
new MetricDefinition(
    name: 'halstead.volume',
    collectedAt: SymbolLevel::Method,
    aggregations: [
        SymbolLevel::Class_->value => [Average, Max],
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

---

## Коллектор: Maintainability Index (Derived)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `maintainability-index` |
| Type | `DerivedCollectorInterface` |
| Requires | `halstead`, `cyclomatic-complexity` |
| Provides | `mi` |

### Формула

```
MI = 171 - 5.2×ln(V) - 0.23×CCN - 16.2×ln(LOC)
```

Где:
- V — Halstead Volume
- CCN — Cyclomatic Complexity
- LOC — Lines of Code (estimated from volume)

Нормализуется к 0-100.

### Интерпретация

| Значение MI | Качество |
|-------------|----------|
| 85-100 | Отличная поддерживаемость |
| 65-84 | Хорошая поддерживаемость |
| 20-64 | Средняя поддерживаемость |
| 0-19 | Плохая поддерживаемость |

### MetricDefinition

```php
new MetricDefinition(
    name: 'mi',
    collectedAt: SymbolLevel::Method,
    aggregations: [
        SymbolLevel::Class_->value => [Average, Min],
        SymbolLevel::Namespace_->value => [Average, Min],
        SymbolLevel::Project->value => [Average, Min],
    ],
)
```

---

## Коллектор: Method Count

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `method-count` |
| Provides | `methodCount`, `methodCountTotal`, `methodCountPublic`, `methodCountProtected`, `methodCountPrivate`, `getterCount`, `setterCount` |

### Метрики

| Метрика | Описание |
|---------|----------|
| `methodCount` | Методы без геттеров/сеттеров |
| `methodCountTotal` | Все методы |
| `methodCountPublic` | Public методы (без геттеров/сеттеров) |
| `methodCountProtected` | Protected методы (без геттеров/сеттеров) |
| `methodCountPrivate` | Private методы (без геттеров/сеттеров) |
| `getterCount` | Геттеры (get*, is*, has*) |
| `setterCount` | Сеттеры (set*) |

### Определение геттеров/сеттеров

- **Геттеры**: методы, начинающиеся с `get`, `is`, `has` (case-insensitive)
- **Сеттеры**: методы, начинающиеся с `set` (case-insensitive)

### MetricDefinition

```php
new MetricDefinition(
    name: 'methodCount',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

---

## Коллектор: LCOM (Lack of Cohesion of Methods)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `lcom` |
| Provides | `lcom` |

### Алгоритм LCOM4

LCOM4 — количество связных компонентов в графе, где:
- **Вершины** = методы класса
- **Рёбра** = связи между методами, использующими общие свойства

Граф строится так:
1. Для каждого метода собираются обращения к `$this->property`
2. Два метода связаны, если оба обращаются хотя бы к одному общему свойству
3. Подсчитывается количество связных компонентов (BFS)

### Интерпретация

| LCOM | Описание |
|------|----------|
| 0 | Класс без методов |
| 1 | Идеально связный класс |
| 2+ | Класс можно разбить на N частей |

### MetricDefinition

```php
new MetricDefinition(
    name: 'lcom',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

---

## Коллектор: TCC/LCC (Tight/Loose Class Cohesion)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `tcc-lcc` |
| Provides | `tcc`, `lcc` |

### Описание

TCC (Tight Class Cohesion) и LCC (Loose Class Cohesion) — метрики связности методов в классе, основанные на использовании общих атрибутов. Это альтернатива LCOM с более интуитивными значениями в диапазоне 0-1.

### Формулы

**TCC (Tight Class Cohesion):**

```
TCC = NDC / NP

Где:
- NDC = Number of Direct Connections (пары методов, использующих общий атрибут)
- NP = Maximum Possible Pairs = N * (N - 1) / 2
- N = количество публичных методов
```

**LCC (Loose Class Cohesion):**

```
LCC = NIC / NP

Где:
- NIC = Number of Indirect Connections
  (пары методов, связанные через цепочку общих атрибутов)
```

### Отличия от LCOM

| Аспект | LCOM | TCC/LCC |
|--------|------|---------|
| Диапазон | 0 to ∞ | 0 to 1 |
| Интерпретация | Сложная (чем меньше — лучше) | Простая (1 = идеально) |
| Публичные методы | Все методы | Только public |
| Транзитивность | Нет | LCC учитывает транзитивные связи |

### Алгоритм

**TCC:**
1. Для каждого публичного метода собираются обращения к `$this->property`
2. Два метода связаны напрямую, если оба обращаются хотя бы к одному общему свойству
3. Подсчитывается количество связанных пар (NDC)
4. TCC = NDC / NP

**LCC:**
1. Строится граф, где вершины — методы, рёбра — прямые связи (общие свойства)
2. Используя BFS, находятся все транзитивно связанные пары методов
3. LCC = количество связанных пар / NP

### Примеры

**Высокая связность (TCC = 1.0):**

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

// NDC = 6 (все пары связаны через общие свойства)
// NP = 4 * 3 / 2 = 6
// TCC = 6/6 = 1.0
```

**Низкая связность (TCC = 0.0):**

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

// NDC = 0 (нет методов с общими свойствами)
// NP = 3 * 2 / 2 = 3
// TCC = 0/3 = 0.0
```

**Транзитивная связность (TCC < LCC):**

```php
class Service
{
    private $a;
    private $b;

    public function m1() { return $this->a; }  // uses a
    public function m2() { return $this->a + $this->b; }  // uses a, b
    public function m3() { return $this->b; }  // uses b
}

// m1-m2 связаны (share a), m2-m3 связаны (share b), m1-m3 НЕ связаны напрямую
// TCC = 2/3 ≈ 0.67 (only direct connections)
// LCC = 3/3 = 1.0 (m1 reaches m3 through m2)
```

### Интерпретация

| TCC | Интерпретация |
|-----|---------------|
| 1.0 | Идеальная связность — все методы используют общие атрибуты |
| 0.5-1.0 | Хорошая связность |
| 0.3-0.5 | Средняя связность |
| < 0.3 | Низкая связность — класс может нарушать SRP |
| 0.0 | Нет связи между методами — класс нужно разделить |

### MetricDefinition

```php
new MetricDefinition(
    name: 'tcc',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
),
new MetricDefinition(
    name: 'lcc',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

---

## Коллектор: Inheritance Depth (DIT)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `inheritance-depth` |
| Provides | `dit` |

### Алгоритм

DIT (Depth of Inheritance Tree) — глубина класса в иерархии наследования:
- Классы без родителей: DIT = 0
- Классы со стандартным PHP родителем (Exception и т.д.): DIT = 1
- Для других: рекурсивный подсчёт через цепочку наследования

### Стандартные PHP классы

Считаются корневыми (DIT = 0 при наследовании от них):
- `Exception`, `Error` и их подклассы
- `stdClass`
- `DateTime`, `DateTimeImmutable`
- `SplFileInfo`, `ArrayObject`, `ArrayIterator`
- Reflection-классы
- PDO-классы
- И другие встроенные классы PHP

### Интерпретация

| DIT | Описание |
|-----|----------|
| 0-2 | Нормально |
| 3-4 | Внимание |
| 5+ | Слишком глубокая иерархия |

### MetricDefinition

```php
new MetricDefinition(
    name: 'dit',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

---

## Коллекторы связанности (Coupling)

Coupling metrics вычисляются на основе графа зависимостей и используют `GlobalContextCollectorInterface`.

### CouplingCollector

#### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `coupling` |
| Type | `GlobalContextCollectorInterface` |
| Requires | — (базовый коллектор) |
| Provides | `ca`, `ce`, `instability` |

#### Метрики

| Метрика | Описание | Формула |
|---------|----------|---------|
| `ca` | Afferent Coupling — входящие зависимости | count(dependents) |
| `ce` | Efferent Coupling — исходящие зависимости | count(dependencies) |
| `instability` | Нестабильность | Ce / (Ca + Ce) |

#### Интерпретация instability

| Значение | Описание |
|----------|----------|
| 0.0 | Максимально стабильный (только входящие зависимости) |
| 1.0 | Максимально нестабильный (только исходящие зависимости) |

#### MetricDefinition

```php
new MetricDefinition(
    name: 'instability',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average],
    ],
)
```

### AbstractnessCollector

#### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `abstractness` |
| Type | `GlobalContextCollectorInterface` |
| Requires | `classCount.sum`, `abstractClassCount.sum`, `interfaceCount.sum` |
| Provides | `abstractness` |

#### Формула

```
A = (abstractClassCount + interfaceCount) / classCount
```

#### Интерпретация abstractness

| Значение | Описание |
|----------|----------|
| 0.0 | Все классы конкретные |
| 1.0 | Все классы абстрактные/интерфейсы |

### DistanceCollector

#### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `distance` |
| Type | `GlobalContextCollectorInterface` |
| Requires | `instability`, `abstractness` |
| Provides | `distance` |

#### Формула

```
D = |A + I - 1|
```

#### Интерпретация distance

Главная последовательность (Main Sequence) — линия A + I = 1.

| Значение | Описание |
|----------|----------|
| 0.0 | На главной последовательности (идеально) |
| 0.5+ | Далеко от главной последовательности (проблема) |

#### Зоны проблем

- **Zone of Pain** (A≈0, I≈0): стабильный, но конкретный — сложно менять
- **Zone of Uselessness** (A≈1, I≈1): абстрактный, но нестабильный — бесполезные абстракции

---

## Коллектор: RFC (Response For Class)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `rfc` |
| Provides | `rfc`, `rfc_own`, `rfc_external` |

### Описание

RFC (Response for a Class) — метрика, измеряющая количество методов, которые могут быть вызваны в ответ на сообщение к классу. Это показатель сложности тестирования и связанности класса.

### Формула

```
RFC = |RS|

Где RS (Response Set) включает:
- Все методы класса (public, protected, private)
- Все методы, вызываемые из методов класса (первый уровень)
```

### Компоненты RFC

| Метрика | Описание |
|---------|----------|
| `rfc` | Общее количество методов в response set |
| `rfc_own` | Количество собственных методов класса |
| `rfc_external` | Количество уникальных внешних методов/функций, вызываемых из класса |

### Алгоритм

1. Подсчитываются все методы класса (включая abstract)
2. Для каждого метода отслеживаются вызовы:
   - `$obj->method()` — внешний метод
   - `ClassName::staticMethod()` — внешний статический метод
   - `globalFunction()` — глобальная функция
   - `self::`, `static::`, `parent::` — не учитываются как внешние
   - `$this->internalMethod()` — уже учтены в собственных методах
3. RFC = количество собственных методов + количество уникальных внешних вызовов

### Примеры

**Низкий RFC (хорошо):**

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

// rfc_own = 2
// rfc_external = 0
// RFC = 2
```

**Высокий RFC (проблема):**

```php
class OrderProcessor
{
    public function process(Order $order): void
    {
        $user = $this->userRepo->find($order->userId);      // +1 (find)
        $this->validator->validate($order);                  // +1 (validate)
        $items = $this->inventoryService->checkStock($order->items); // +1 (checkStock)
        $this->priceCalculator->calculate($order);           // +1 (calculate)
        $this->discountService->apply($order, $user);        // +1 (apply)
        $payment = $this->paymentGateway->process($order);   // +1 (process)
        $this->notificationService->notify($user, $order);   // +1 (notify)
        $this->logger->info('Order processed');              // +1 (info)
        $this->eventBus->dispatch(new OrderCreated($order)); // +1 (dispatch)
    }
}

// rfc_own = 1 (process method)
// rfc_external = 9 (find, validate, checkStock, calculate, apply, process, notify, info, dispatch)
// RFC = 10
```

### Интерпретация

| RFC | Интерпретация |
|-----|---------------|
| 0-20 | Простой класс, легко тестировать |
| 20-50 | Средняя сложность |
| 50-100 | Сложный класс, много зависимостей |
| > 100 | Очень сложный класс, трудно тестировать и поддерживать |

### Почему это важно

1. **Тестируемость** — чем выше RFC, тем сложнее написать unit-тесты (больше моков/стабов)
2. **Coupling** — высокий RFC = много зависимостей = высокая связанность
3. **Понятность** — трудно понять полное поведение класса
4. **Change propagation** — изменения распространяются на много мест

### MetricDefinition

```php
new MetricDefinition(
    name: 'rfc',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
),
new MetricDefinition(
    name: 'rfc_own',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average],
        SymbolLevel::Project->value => [Sum, Average],
    ],
),
new MetricDefinition(
    name: 'rfc_external',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average],
        SymbolLevel::Project->value => [Sum, Average],
    ],
)
```

---

## Коллектор: WMC (Weighted Methods per Class)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `wmc` |
| Provides | `wmc` |

### Описание

WMC (Weighted Methods per Class) — метрика, измеряющая сложность класса как сумму сложностей его методов. В отличие от простого подсчёта методов, WMC учитывает внутреннюю сложность каждого метода.

### Формула

```
WMC = Σ CCN(method_i)

Где CCN — Cyclomatic Complexity каждого метода
```

### Отличия от Method Count

| Метрика | Что считает | Пример |
|---------|-------------|--------|
| Method Count | Количество методов | 10 методов = 10 |
| WMC | Сумму сложностей методов | 10 методов × CCN=5 = 50 |

### Интерпретация

| WMC | Интерпретация |
|-----|---------------|
| 0-20 | Простой класс |
| 20-50 | Средняя сложность |
| 50-100 | Сложный класс |
| > 100 | Очень сложный класс, рефакторинг необходим |

### Почему это важно

1. **Тестируемость** — чем выше WMC, тем сложнее протестировать класс полностью
2. **Понятность** — высокий WMC = много сложной логики в одном классе
3. **SRP нарушение** — высокий WMC часто означает, что класс делает слишком много
4. **Рефакторинг** — высокий WMC подсказывает, где нужно разбить класс

### MetricDefinition

```php
new MetricDefinition(
    name: 'wmc',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

---

## Коллектор: CBO (Coupling Between Objects)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `cbo` |
| Provides | `cbo` |

### Описание

CBO (Coupling Between Objects) — метрика связанности класса, измеряющая количество других классов, с которыми класс связан через:
- Наследование
- Использование типов в сигнатурах методов (параметры, возвращаемые типы)
- Обращения к свойствам и методам других классов

### Формула

```
CBO = количество уникальных классов, с которыми класс связан
```

### Что учитывается

**Связи через наследование:**
- extends
- implements
- use (traits)

**Связи через типы:**
- Параметры методов
- Возвращаемые типы
- Типы свойств
- catch блоки
- instanceof проверки

**Связи через использование:**
- new ClassName()
- ClassName::staticMethod()
- ClassName::$staticProperty

**Что НЕ учитывается:**
- Встроенные PHP классы (Exception, DateTime, и т.д.)
- Самообращения (self::, static::, parent::, $this->)

### Примеры

**Низкий CBO (хорошо):**

```php
class Calculator
{
    public function add(int $a, int $b): int
    {
        return $a + $b;
    }
}

// CBO = 0 (нет зависимостей от других классов)
```

**Высокий CBO (проблема):**

```php
class OrderProcessor
{
    public function __construct(
        private UserRepository $userRepo,        // +1
        private Validator $validator,            // +1
        private InventoryService $inventory,     // +1
        private PriceCalculator $calculator,     // +1
        private DiscountService $discount,       // +1
        private PaymentGateway $payment,         // +1
        private NotificationService $notify,     // +1
        private Logger $logger,                  // +1
    ) {}

    public function process(Order $order): Result  // +2 (Order, Result)
    {
        // ...
    }
}

// CBO = 10
```

### Интерпретация

| CBO | Интерпретация |
|-----|---------------|
| 0-5 | Низкая связанность (хорошо) |
| 6-10 | Средняя связанность |
| 11-20 | Высокая связанность (внимание) |
| > 20 | Очень высокая связанность (проблема) |

### Почему это важно

1. **Тестируемость** — высокий CBO = много моков в тестах
2. **Change propagation** — изменения распространяются на много классов
3. **Переиспользуемость** — сложно использовать класс в другом контексте
4. **Понятность** — трудно понять класс без понимания его зависимостей

### MetricDefinition

```php
new MetricDefinition(
    name: 'cbo',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

---

## Коллектор: Property Count

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `property-count` |
| Provides | `propertyCount`, `propertyCountPublic`, `propertyCountProtected`, `propertyCountPrivate`, `propertyCountStatic` |

### Метрики

| Метрика | Описание |
|---------|----------|
| `propertyCount` | Общее количество свойств класса |
| `propertyCountPublic` | Public свойства |
| `propertyCountProtected` | Protected свойства |
| `propertyCountPrivate` | Private свойства |
| `propertyCountStatic` | Static свойства (любой видимости) |

### Что учитывается

- Обычные свойства
- Promoted properties (PHP 8.0+)
- Static свойства
- Typed и untyped свойства

**Что НЕ учитывается:**
- Dynamic properties (`$this->dynamicProp = 1`)
- Constants

### Интерпретация

| Property Count | Интерпретация |
|----------------|---------------|
| 0-5 | Нормально |
| 6-10 | Средняя сложность |
| 11-15 | Много свойств, возможно нарушение SRP |
| > 15 | Слишком много состояния, рефакторинг необходим |

### Почему это важно

1. **SRP** — много свойств часто означает, что класс делает слишком много
2. **Cohesion** — больше свойств = сложнее обеспечить связность методов
3. **Memory** — каждое свойство занимает память в каждом экземпляре
4. **Тестируемость** — больше свойств = больше состояний для тестирования

### MetricDefinition

```php
new MetricDefinition(
    name: 'propertyCount',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

---

## Коллектор: NPath Complexity

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `npath-complexity` |
| Provides | `npath` |

### Описание

NPath Complexity — метрика, измеряющая количество **ациклических** путей выполнения через функцию или метод. В отличие от Cyclomatic Complexity (количество независимых путей), NPath показывает **все возможные комбинации** выполнения.

### Отличия от Cyclomatic Complexity

| Аспект | CCN | NPath |
|--------|-----|-------|
| Что считает | Независимые пути (линейно) | Все комбинации (экспоненциально) |
| Вложенность | Не учитывается | Мультипликация |
| if + if | +2 | ×2 (2 пути × 2 пути = 4) |
| Рост | Линейный | Экспоненциальный |

### Алгоритм

**Базовый путь:** NPath = 1 (пустая функция)

**Последовательность:** NPath = NPath(A) × NPath(B)

**Ветвление (if/else):**

```php
if (cond) {         // NPath = NPath(cond) + NPath(then) + NPath(else)
    // then block
} else {
    // else block
}
```

**Циклы:**

```php
while (cond) {      // NPath = NPath(cond) + NPath(body)
    // body
}
```

**Switch:**

```php
switch ($x) {       // NPath = Σ NPath(case_i)
    case A: ...
    case B: ...
}
```

**Тернарный оператор:**

```php
$x = $a ? $b : $c;  // NPath = NPath($a) + NPath($b) + NPath($c)
```

### Примеры

**Простая функция:**

```php
function simple(int $x): int
{
    return $x + 1;
}

// NPath = 1 (один путь выполнения)
```

**Одно ветвление:**

```php
function withIf(int $x): int
{
    if ($x > 0) {
        return $x;
    }
    return 0;
}

// NPath = 2 (путь через if + путь мимо if)
```

**Вложенные условия:**

```php
function nested(int $x, int $y): int
{
    if ($x > 0) {           // 2 пути
        if ($y > 0) {       // × 2 пути = 4 комбинации
            return $x + $y;
        }
        return $x;
    }
    return 0;
}

// NPath = 4 (комбинации: x>0∧y>0, x>0∧y≤0, x≤0, ...)
// CCN = 3 для сравнения
```

**Экспоненциальный рост:**

```php
function manyIfs(bool $a, bool $b, bool $c, bool $d): int
{
    $result = 0;
    if ($a) $result += 1;
    if ($b) $result += 2;
    if ($c) $result += 4;
    if ($d) $result += 8;
    return $result;
}

// NPath = 2^4 = 16 (все комбинации true/false)
// CCN = 5 для сравнения
```

### Интерпретация

| NPath | Интерпретация |
|-------|---------------|
| 1-10 | Простая функция |
| 11-50 | Средняя сложность |
| 51-200 | Сложная функция, много путей |
| > 200 | Очень сложная функция, практически невозможно протестировать все пути |

### Почему это важно

1. **Тестируемость** — NPath показывает, сколько тестов нужно для полного покрытия путей
2. **Понятность** — высокий NPath = трудно предсказать поведение
3. **Отладка** — больше путей = больше мест, где может быть баг
4. **Экспоненциальный рост** — вложенность быстро увеличивает NPath

### MetricDefinition

```php
new MetricDefinition(
    name: 'npath',
    collectedAt: SymbolLevel::Method,
    aggregations: [
        SymbolLevel::Class_->value => [Average, Max],
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

---

## Коллектор: NOC (Number of Children)

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `noc` |
| Type | `GlobalContextCollectorInterface` |
| Requires | — (строит граф наследования) |
| Provides | `noc` |

### Описание

NOC (Number of Children) — метрика, измеряющая количество **прямых** наследников класса. Это показатель того, насколько широко класс используется как базовый.

### Формула

```
NOC = количество классов, которые напрямую extends/implements данный класс
```

### Что учитывается

- Классы, наследующие через extends
- Классы, реализующие через implements
- Только прямые наследники (не транзитивные)

**Что НЕ учитывается:**
- Встроенные PHP классы (Exception, DateTime, и т.д.)
- Traits (use)
- Транзитивные наследники (внуки и т.д.)

### Примеры

**Без наследников:**

```php
class Calculator
{
    // ...
}

// NOC = 0 (нет наследников)
```

**С прямыми наследниками:**

```php
interface PaymentGateway
{
    // ...
}

class StripeGateway implements PaymentGateway { }  // +1
class PayPalGateway implements PaymentGateway { }  // +1
class BraintreeGateway implements PaymentGateway { }  // +1

// NOC(PaymentGateway) = 3
```

**Глубокая иерархия:**

```php
class Base { }

class Child1 extends Base { }  // NOC(Base) = 1
class Child2 extends Base { }  // NOC(Base) = 2

class GrandChild1 extends Child1 { }  // NOC(Child1) = 1, NOC(Base) не меняется

// NOC(Base) = 2 (только прямые дети)
// NOC(Child1) = 1
// NOC(Child2) = 0
```

### Интерпретация

| NOC | Интерпретация |
|-----|---------------|
| 0 | Leaf-класс (не используется как базовый) |
| 1-5 | Нормальная иерархия |
| 6-10 | Широкая иерархия (внимание) |
| > 10 | Слишком много наследников (проблема) |

### Почему это важно

1. **Change impact** — изменения в базовом классе влияют на все наследники
2. **Тестирование** — нужно тестировать поведение с учётом всех наследников
3. **Понятность** — много наследников = нужно понимать их всех
4. **Composition vs Inheritance** — высокий NOC может намекать на необходимость использовать композицию

### Когда высокий NOC — это нормально

- **Интерфейсы стратегий** (PaymentGateway, Logger, etc.)
- **Abstract factory patterns**
- **Plugin architectures**

### Когда высокий NOC — это проблема

- **God class** — базовый класс делает слишком много
- **Fragile Base Class Problem** — изменения в базовом классе ломают наследников
- **Liskov Substitution нарушение** — наследники не могут заменить базовый класс

### MetricDefinition

```php
new MetricDefinition(
    name: 'noc',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

---

## Создание нового коллектора

### Чеклист

1. [ ] Создать класс `{Name}Collector` в соответствующей категории
2. [ ] Создать `{Name}Visitor` для обхода AST (с ResettableVisitorInterface)
3. [ ] Реализовать `provides(): array` — список метрик
4. [ ] Реализовать `getMetricDefinitions(): array` — описание агрегаций
5. [ ] Реализовать `collect()` — сбор метрик из visitor
6. [ ] Для class-level метрик: реализовать `ClassMetricsProviderInterface`
7. [ ] Для method-level метрик: реализовать `MethodMetricsProviderInterface`
8. [ ] Добавить тег `aimd.collector` в DI
9. [ ] Написать unit-тесты (включая тест на getMetricDefinitions)

### Соглашения по именам метрик

Метрики хранятся в отдельных `MetricBag` для каждого символа, поэтому ключи не содержат FQN.

| Уровень | Примеры ключей |
|---------|----------------|
| Method | `ccn`, `cognitive`, `mi`, `halstead.volume` |
| Class | `methodCount`, `lcom`, `tcc`, `lcc`, `dit`, `rfc`, `ccn.sum`, `ccn.avg`, `ccn.max` |
| File | `loc`, `lloc`, `cloc`, `classCount` |
| Namespace | `loc.sum`, `loc.avg`, `ccn.sum`, `cognitive.avg`, `methodCount.sum`, `lcom.max`, `tcc.avg`, `rfc.max` |
| Project | аналогично Namespace |

---

## Граничные случаи

- Анонимные классы → не учитывать в classCount, LCOM, TCC/LCC, DIT, RFC
- Вложенные функции → отдельные метрики
- Closure → учитывать как отдельный метод с generated именем
- Файл без классов → только file-level метрики
- Пустой файл → `loc = 0`, `classCount = 0`
- Класс без методов → `lcom = 0`, `methodCount = 0`, `tcc = 1.0`, `lcc = 1.0`, `rfc = 0`
- Класс с одним методом → `tcc = 1.0`, `lcc = 1.0` (perfect cohesion by definition)
- Класс без свойств → все методы изолированы, `lcom = methodCount`, `tcc = 0.0`, `lcc = 0.0`
- TCC/LCC → учитывать только публичные методы, protected/private не учитываются
- RFC → абстрактные методы учитываются в `rfc_own`
- RFC → `self::`, `static::`, `parent::` вызовы не учитываются как внешние
- RFC → дубликаты внешних методов учитываются один раз
- Cognitive Complexity → обрабатывается аналогично CCN (метод-уровень метрик)
