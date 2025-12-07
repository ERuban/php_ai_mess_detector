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
│   └── CyclomaticComplexityVisitor.php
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
│   ├── InheritanceDepthCollector.php    # DIT (Depth of Inheritance Tree)
│   ├── InheritanceDepthVisitor.php
│   └── InheritanceClassInfo.php
└── Coupling/                            # GlobalContextCollectors
    ├── CouplingCollector.php            # Ca, Ce, Instability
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
| `loc` (File) | `loc.sum`, `loc.avg` |
| `classCount` (File) | `classCount.sum` |
| `methodCount` (Class) | `methodCount.sum`, `methodCount.avg`, `methodCount.max` |
| `lcom` (Class) | `lcom.avg`, `lcom.max` |
| `dit` (Class) | `dit.avg`, `dit.max` |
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

### Операторы и операнды

**Операторы:**
- Арифметические: `+`, `-`, `*`, `/`, `%`, `**`
- Сравнения: `==`, `===`, `!=`, `<`, `>`, `<=`, `>=`, `<=>`
- Логические: `&&`, `||`, `!`, `and`, `or`, `xor`
- Присваивания: `=`, `+=`, `-=`, etc.
- Управления: `if`, `else`, `for`, `foreach`, `while`, `switch`, `case`, `return`, `throw`
- Прочие: `->`, `::`, `new`, `instanceof`

**Операнды:**
- Переменные: `$var`
- Константы: `true`, `false`, `null`, числа, строки
- Имена: классы, функции, методы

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
| Method | `ccn`, `mi`, `halstead.volume` |
| Class | `methodCount`, `lcom`, `dit`, `ccn.sum`, `ccn.avg`, `ccn.max` |
| File | `loc`, `lloc`, `cloc`, `classCount` |
| Namespace | `loc.sum`, `loc.avg`, `ccn.sum`, `methodCount.sum`, `lcom.max` |
| Project | аналогично Namespace |

---

## Граничные случаи

- Анонимные классы → не учитывать в classCount, LCOM, DIT
- Вложенные функции → отдельные метрики
- Closure → учитывать как отдельный метод с generated именем
- Файл без классов → только file-level метрики
- Пустой файл → `loc = 0`, `classCount = 0`
- Класс без методов → `lcom = 0`, `methodCount = 0`
- Класс без свойств → все методы изолированы, `lcom = methodCount`
