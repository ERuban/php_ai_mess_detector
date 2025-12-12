# RFC-010: Package-level Metrics Extension

> **Статус:** Draft
> **Дата:** 2025-12-11
> **Источник:** [FEATURE_GAP_ANALYSIS.md](../FEATURE_GAP_ANALYSIS.md) (PDepend metrics)

---

## Цель

Расширить существующий `ClassCountCollector` для сбора дополнительных package-level метрик из PDepend.

---

## Scope

### Реализуем

| Метрика | Описание | PDepend эквивалент |
|---------|----------|-------------------|
| `functionCount` | Количество функций (не методов) в файле | `nof` |
| `interfaceCount` | Уже есть в ClassCountCollector | `noi` |
| `traitCount` | Уже есть в ClassCountCollector | `not` |

### Уже реализовано

- `classCount` — количество классов
- `abstractClassCount` — количество абстрактных классов
- `interfaceCount` — количество интерфейсов
- `traitCount` — количество трейтов
- `enumCount` — количество enum'ов

### НЕ реализуем

| Метрика | Причина |
|---------|---------|
| `noam` (Number of Added Methods) | Требует анализа наследования между файлами |
| `norm` (Number of Overwritten Methods) | То же самое |
| `hnt` (Hierarchy Nesting Level) | Требует построения полного дерева наследования |

---

## Детальный дизайн

### Изменения в ClassCountVisitor

Добавить подсчёт `Stmt\Function_` (standalone функции, не методы классов).

```php
// Текущее состояние
if ($node instanceof Class_ && $node->name !== null) { ... }
if ($node instanceof Interface_) { ... }
if ($node instanceof Trait_) { ... }
if ($node instanceof Enum_) { ... }

// Добавить
if ($node instanceof Function_) {
    ++$this->functionCount;
}
```

### Изменения в ClassCountCollector

1. Добавить метрику `functionCount`
2. Добавить `MetricDefinition` с агрегацией Sum

### Валидация

Проверить, что `Function_` — это именно standalone функции, а не методы классов (методы — это `ClassMethod`).

---

## Контракты

### ClassCountVisitor (расширение)

```php
// Добавить:
private int $functionCount = 0;

public function getFunctionCount(): int
{
    return $this->functionCount;
}
```

### ClassCountCollector (расширение)

```php
private const METRIC_FUNCTION_COUNT = 'functionCount';

public function provides(): array
{
    return [
        // ... existing
        self::METRIC_FUNCTION_COUNT,
    ];
}

public function collect(SplFileInfo $file, array $ast): MetricBag
{
    return (new MetricBag())
        // ... existing
        ->with(self::METRIC_FUNCTION_COUNT, $this->visitor->getFunctionCount());
}
```

---

## Тестовый план

### Unit-тесты

**ClassCountVisitor:**
- Подсчёт standalone функций
- Игнорирование методов классов
- Подсчёт функций в namespace

**ClassCountCollector:**
- Метрика `functionCount` в MetricBag
- Агрегация по namespace и project

### Fixtures

```php
// tests/Fixtures/package_metrics.php
namespace App\Utils;

function helper1() {}
function helper2() {}

class MyClass {
    public function method() {} // Не считается
}

// Expected: functionCount = 2
```

---

## Definition of Done

- [ ] `functionCount` метрика добавлена в ClassCountCollector
- [ ] Unit-тесты покрывают standalone функции
- [ ] Агрегация работает (Sum по namespace/project)
- [ ] `composer check` проходит
- [ ] README для Size metrics обновлён

---

## Сложность

**Оценка: Низкая** — минимальные изменения в существующем коде.

**Файлы для изменения:**
1. `src/Metrics/Size/ClassCountVisitor.php` — +15 строк
2. `src/Metrics/Size/ClassCountCollector.php` — +10 строк
3. `tests/Unit/Metrics/Size/ClassCountVisitorTest.php` — +1 тест
4. `tests/Unit/Metrics/Size/ClassCountCollectorTest.php` — +1 тест

---

## История изменений

| Дата | Изменение |
|------|-----------|
| 2025-12-11 | Создан RFC |
