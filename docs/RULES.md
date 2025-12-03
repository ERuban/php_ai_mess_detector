# Rules — Реализации правил

## Обзор

Rules — реализации правил статического анализа. Правила **полностью stateless**:
- Не собирают данные — читают из `MetricRepository`
- Не хранят состояние между вызовами
- Один метод `analyze()` — единственная точка входа

## Структура

```
Rules/
├── AbstractRule.php                     # Базовый класс
├── Complexity/
│   └── CyclomaticComplexityRule.php
├── Size/
│   └── NamespaceSizeRule.php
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

## Правило: Cyclomatic Complexity

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `cyclomatic-complexity` |
| Category | `Complexity` |
| Requires | `ccn` |

### Алгоритм analyze()

1. Итерация по всем методам через `context.metrics.allMethods()`
2. Получение метрики `ccn` для каждого метода
3. Сравнение с порогами из `options`
4. Генерация `Violation` при превышении

### Options

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включено ли правило |
| `warningThreshold` | int | 10 | Порог для warning |
| `errorThreshold` | int | 20 | Порог для error |

### Violation

- **Location:** файл + строка метода
- **SymbolPath:** `forMethod(namespace, class, method)`
- **Message:** `"Cyclomatic complexity is {value}"`

---

## Правило: Namespace Size

### Характеристики

| Атрибут | Значение |
|---------|----------|
| Name | `namespace-size` |
| Category | `Size` |
| Requires | `classCount` (агрегированная) |

### Алгоритм analyze()

1. Итерация по всем namespaces через `context.metrics.allNamespaces()`
2. Получение `AggregatedMetrics` для каждого namespace
3. Проверка `classCount` против порогов
4. Генерация `Violation` при превышении

### Options

| Опция | Тип | Default | Описание |
|-------|-----|---------|----------|
| `enabled` | bool | true | Включено ли правило |
| `warningThreshold` | int | 10 | Порог для warning |
| `errorThreshold` | int | 15 | Порог для error |
| `countInterfaces` | bool | true | Учитывать интерфейсы |
| `countTraits` | bool | true | Учитывать трейты |
| `countEnums` | bool | true | Учитывать enum |

### Violation

- **Location:** первый файл namespace, line = null
- **SymbolPath:** `forNamespace(namespace)`
- **Message:** `"Namespace has {count} classes"`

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

### Чеклист

1. [ ] Создать класс `{Name}Rule` в соответствующей категории
2. [ ] Наследовать от `AbstractRule`
3. [ ] Реализовать `requires(): array` — какие метрики нужны
4. [ ] Реализовать `analyze(AnalysisContext): array`
5. [ ] Создать класс `{Name}Options` с порогами
6. [ ] Добавить тег `aimd.rule` в DI
7. [ ] Написать unit-тесты

### Контракт правила (напоминание)

**Методы:**
- `getName(): string`
- `getDescription(): string`
- `getCategory(): RuleCategory`
- `requires(): array<string>`
- `analyze(AnalysisContext $context): array<Violation>`

**Static:**
- `getOptionsClass(): class-string<RuleOptionsInterface>`
- `getCliAliases(): array<string, string>` — CLI short aliases для опций

---

## Этапы реализации

### Этап 1: Cyclomatic Complexity

1. [ ] CyclomaticComplexityOptions
2. [ ] CyclomaticComplexityRule
3. [ ] Unit-тесты

**DoD:** Правило читает метрику `ccn`, генерирует violations с корректными Location и SymbolPath

### Этап 2: Namespace Size

1. [ ] NamespaceSizeOptions
2. [ ] NamespaceSizeRule
3. [ ] Unit-тесты

**DoD:** Правило читает агрегированные метрики, генерирует violations для namespace

---

## Граничные случаи

- Метод без метрики `ccn` → пропускать (коллектор не запущен)
- Namespace без классов → `classCount = 0`, не генерировать violation
- Глобальные функции → `SymbolPath::forGlobalFunction(namespace, name)`
- Анонимные классы → не учитывать
- Методы в trait → `SymbolPath::forMethod(namespace, trait, method)`
