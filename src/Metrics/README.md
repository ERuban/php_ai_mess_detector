# Metrics — Коллекторы метрик

## Обзор

Metrics — коллекторы, которые собирают метрики из AST. Каждый коллектор:
- Реализует `MetricCollectorInterface`
- Имеет собственный Visitor для обхода AST
- Возвращает `MetricBag` с собранными метриками

Коллекторы **не интерпретируют** метрики — только собирают. Интерпретация происходит в Rules.

---

## Таблица метрик

| Метрика | Категория | Уровень | Описание |
|---------|-----------|---------|----------|
| **Complexity** | | | |
| `ccn` | Complexity | Method | Cyclomatic Complexity — количество путей выполнения |
| `cognitive` | Complexity | Method | Cognitive Complexity — сложность понимания кода |
| `npath` | Complexity | Method | NPath Complexity — количество ациклических путей (экспоненциальный рост) |
| **Maintainability** | | | |
| `halstead.*` | Maintainability | Method | Halstead метрики (volume, difficulty, effort, bugs, time) |
| `mi` | Maintainability | Method | Maintainability Index (derived from Halstead + CCN) |
| **Size** | | | |
| `loc`, `lloc`, `cloc` | Size | File | Lines of Code (total, logical, comments) |
| `classCount`, `interfaceCount`, `traitCount`, `enumCount` | Size | File | Количество классов/интерфейсов/трейтов/enums |
| `propertyCount` | Size | Class | Количество свойств класса (+ по видимости) |
| `methodCount` | Size | Class | Количество методов класса (+ геттеры/сеттеры) |
| **Structure** | | | |
| `lcom` | Structure | Class | LCOM4 — связность методов (количество компонент графа) |
| `tcc`, `lcc` | Structure | Class | TCC/LCC — Tight/Loose Class Cohesion (0-1) |
| `rfc` | Structure | Class | Response for Class — сложность тестирования |
| `wmc` | Structure | Class | Weighted Methods per Class — сумма CCN методов |
| `dit` | Structure | Class | Depth of Inheritance Tree — глубина наследования |
| `noc` | Structure | Class | Number of Children — количество прямых наследников |
| **Coupling** | | | |
| `ca`, `ce`, `instability` | Coupling | Class | Afferent/Efferent Coupling, нестабильность |
| `abstractness` | Coupling | Namespace | Доля абстрактных классов/интерфейсов |
| `distance` | Coupling | Namespace | Distance from Main Sequence (derived) |

---

## Детальная документация по категориям

- **[Complexity/](Complexity/README.md)** — Cyclomatic, Cognitive, NPath Complexity
- **[Maintainability/](Maintainability/README.md)** — Halstead, Maintainability Index
- **[Size/](Size/README.md)** — LOC, Class Count, Property Count, Method Count
- **[Structure/](Structure/README.md)** — TCC/LCC, LCOM, RFC, WMC, DIT, NOC
- **[Coupling/](Coupling/README.md)** — Ca/Ce/Instability, Abstractness, Distance

---

## Self-Aggregating Metrics

Система использует паттерн **Self-Aggregating Metrics** — каждый коллектор декларирует, как его метрики должны агрегироваться. Агрегатор становится generic и не содержит хардкода имён метрик.

### AggregationStrategy (Enum)

| Значение | Описание | Пример |
|----------|----------|--------|
| `Sum` | Сумма значений | `ccn.sum` |
| `Average` | Среднее арифметическое | `ccn.avg` |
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

### Naming Convention

Агрегированные метрики именуются: `{metric}.{strategy}`

**Примеры:**
- `ccn.sum`, `ccn.avg`, `ccn.max` (сумма/среднее/максимум CCN в классе/namespace)
- `loc.sum`, `loc.avg` (сумма/среднее LOC)
- `mi.avg`, `mi.min` (среднее/минимум Maintainability Index)
- `lcom.avg`, `lcom.max` (среднее/максимум LCOM)

---

## Контракт коллектора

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
- `DerivedCollectorInterface` — derived метрики (требуют другие коллекторы)
- `GlobalContextCollectorInterface` — используют глобальный контекст (граф зависимостей)

**Теги DI:** `aimd.collector`

---

## MetricDefinition (VO)

Описывает метрику и её стратегии агрегации.

**Поля:**
- `name: string` — базовое имя (`ccn`, `loc`, `classCount`)
- `collectedAt: SymbolLevel` — уровень сбора (Method, File, ...)
- `aggregations: array<SymbolLevel, list<AggregationStrategy>>` — стратегии по уровням

**Методы:**
- `aggregatedName(AggregationStrategy $strategy): string` — возвращает `{name}.{strategy}`
- `getStrategiesForLevel(SymbolLevel $level): list<AggregationStrategy>`

**Пример:**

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

## Создание нового коллектора

### Чеклист

1. [ ] Создать класс `{Name}Collector` в соответствующей категории
2. [ ] Создать `{Name}Visitor` для обхода AST (с ResettableVisitorInterface)
3. [ ] Реализовать `provides(): array` — список метрик
4. [ ] Реализовать `getMetricDefinitions(): array` — описание агрегаций
5. [ ] Реализовать `collect()` — сбор метрик из visitor
6. [ ] Для class-level метрик: реализовать `ClassMetricsProviderInterface`
7. [ ] Для method-level метрик: реализовать `MethodMetricsProviderInterface`
8. [ ] Добавить тег `aimd.collector` в DI (автоматически через autoconfiguration)
9. [ ] Написать unit-тесты (включая тест на getMetricDefinitions)

### Соглашения по именам метрик

Метрики хранятся в отдельных `MetricBag` для каждого символа, поэтому ключи не содержат FQN.

| Уровень | Примеры ключей |
|---------|----------------|
| Method | `ccn`, `cognitive`, `mi`, `halstead.volume` |
| Class | `methodCount`, `lcom`, `tcc`, `rfc`, `ccn.sum`, `ccn.avg` |
| File | `loc`, `lloc`, `cloc`, `classCount` |
| Namespace | `loc.sum`, `loc.avg`, `ccn.sum`, `lcom.max` |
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
- TCC/LCC → учитывать только публичные методы
- RFC → абстрактные методы учитываются, `self::`/`static::`/`parent::` не учитываются
