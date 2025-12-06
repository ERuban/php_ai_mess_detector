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
├── Complexity/
│   ├── CyclomaticComplexityCollector.php
│   └── CyclomaticComplexityVisitor.php
├── Size/
│   ├── LocCollector.php                 # LOC, LLOC, CLOC
│   ├── LocVisitor.php
│   ├── ClassCountCollector.php          # Подсчёт классов
│   └── ClassCountVisitor.php
└── Halstead/                            # [PLANNED]
    └── HalsteadCollector.php            # [PLANNED]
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
| `Min` | Минимум | `ccn.min` |
| `Count` | Количество элементов | `methodCount` |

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
| `Method` | Метод или функция (leaf-level для CCN) |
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

### Visitor

Обрабатывает:
- `ClassMethod`, `Function_` — начало/конец метода
- Точки ветвления согласно таблице

### MetricBag

Для каждого метода:
- `ccn` — значение CC (хранится в MetricBag метода)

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

### Алгоритм

1. Подсчёт общих строк файла
2. Анализ токенов для CLOC (`T_COMMENT`, `T_DOC_COMMENT`)
3. LLOC = LOC - пустые строки - CLOC

### MetricBag

Для файла:
- `loc`, `lloc`, `cloc` — хранятся в MetricBag файла

### MetricDefinition

```php
// Для каждой метрики (loc, lloc, cloc):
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

### MetricBag

Для файла:
- `classCount`, `interfaceCount`, `traitCount`, `enumCount` — хранятся в MetricBag файла

### MetricDefinition

```php
// Для каждой метрики (classCount, interfaceCount, traitCount, enumCount):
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

## Коллектор: Halstead [PLANNED]

> **Статус:** Не реализован. Раздел описывает планируемую функциональность.

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `halstead` |
| Provides | `halsteadVolume`, `halsteadDifficulty`, `halsteadEffort`, `halsteadBugs`, `halsteadTime` |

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

---

## Создание нового коллектора

### Чеклист

1. [ ] Создать класс `{Name}Collector` в соответствующей категории
2. [ ] Создать `{Name}Visitor` для обхода AST
3. [ ] Реализовать `provides(): array` — список метрик
4. [ ] Реализовать `getMetricDefinitions(): array` — описание агрегаций
5. [ ] Реализовать `collect()` — сбор метрик из visitor
6. [ ] Добавить тег `aimd.collector` в DI
7. [ ] Написать unit-тесты (включая тест на getMetricDefinitions)

### Соглашения по именам метрик

Метрики хранятся в отдельных `MetricBag` для каждого символа, поэтому ключи не содержат FQN.

| Уровень | Примеры ключей |
|---------|----------------|
| Method | `ccn` |
| Class | `ccn.sum`, `ccn.avg`, `ccn.max` |
| File | `loc`, `lloc`, `cloc`, `classCount` |
| Namespace | `loc.sum`, `loc.avg`, `ccn.sum`, `classCount.sum` |
| Project | аналогично Namespace |

---

## Этапы реализации

### Этап 1: Cyclomatic Complexity

1. [ ] CyclomaticComplexityVisitor
2. [ ] CyclomaticComplexityCollector
3. [ ] Unit-тесты

**DoD:** Корректно считает CC для методов и функций

### Этап 2: Class Count

1. [ ] ClassCountCollector (без отдельного visitor — простой)
2. [ ] Unit-тесты

**DoD:** Считает классы/интерфейсы/трейты/enum. Анонимные классы игнорируются.

### Этап 3: LOC

1. [ ] LocCollector
2. [ ] Unit-тесты

### Этап 4: Halstead

1. [ ] HalsteadVisitor
2. [ ] HalsteadCollector
3. [ ] Unit-тесты

---

## Граничные случаи

- Анонимные классы → не учитывать в classCount
- Вложенные функции → отдельные метрики
- Closure → учитывать как отдельный метод с generated именем
- Файл без классов → только file-level метрики
- Пустой файл → `loc = 0`, `classCount = 0`
