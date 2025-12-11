# Maintainability Metrics

Метрики поддерживаемости оценивают сложность понимания, изменения и тестирования кода.

---

## Halstead Metrics

**Collector:** `HalsteadCollector`
**Provides:** `halstead.volume`, `halstead.difficulty`, `halstead.effort`, `halstead.bugs`, `halstead.time`
**Level:** Method

### Базовые компоненты

| Компонент | Описание |
|-----------|----------|
| n1 | Уникальные операторы |
| n2 | Уникальные операнды |
| N1 | Всего операторов |
| N2 | Всего операндов |

### Производные метрики

| Метрика | Формула | Описание |
|---------|---------|----------|
| Vocabulary | n1 + n2 | Словарь программы |
| Length | N1 + N2 | Длина программы |
| Volume | Length × log₂(Vocabulary) | Объём (биты) |
| Difficulty | (n1/2) × (N2/n2) | Сложность понимания |
| Effort | Volume × Difficulty | Усилие для понимания |
| Bugs | Volume / 3000 | Оценка количества багов |
| Time | Effort / 18 | Время на понимание (секунды) |

### Методология AIMD

**Семантический подход** — считаются только элементы, несущие смысловую нагрузку.

**Операторы (n1, N1) — действия:**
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

**НЕ считается (синтаксический шум):**
- Точка с запятой: `;`
- Скобки: `(`, `)`, `{`, `}`, `[`, `]`
- Запятые: `,`
- Двоеточия в типах: `: int`

### Отличия от PDepend

PDepend использует **токен-ориентированный** подход, считая синтаксические элементы как операторы.
Это завышает значения:
- **Difficulty:** +75-220%
- **Effort:** +100-350%

AIMD следует **оригинальной методологии Halstead (1977)**, измеряя семантическую сложность.

### Пример

```php
function add(int $a, int $b): int
{
    return $a + $b;
}

// n1 = 2 (return, +)
// N1 = 2
// n2 = 3 (add, a, b)
// N2 = 4 (add, a, b, a, b — второе использование)
// Vocabulary = 5
// Length = 6
// Volume ≈ 13.9
// Difficulty ≈ 1.3
// Effort ≈ 18.7
```

---

## Maintainability Index

**Collector:** `MaintainabilityIndexCollector`
**Type:** `DerivedCollectorInterface`
**Requires:** `halstead.volume`, `ccn`
**Provides:** `mi`
**Level:** Method

### Формула

```
MI = 171 - 5.2×ln(V) - 0.23×CCN - 16.2×ln(LOC)
```

Где:
- V = Halstead Volume
- CCN = Cyclomatic Complexity
- LOC = Lines of Code (estimated from volume)

**Нормализация:** Результат приводится к диапазону 0-100.

### Интерпретация

| MI | Качество |
|----|----------|
| 85-100 | Отличная поддерживаемость |
| 65-84 | Хорошая поддерживаемость |
| 20-64 | Средняя поддерживаемость |
| 0-19 | Плохая поддерживаемость |

### Что влияет на MI

**Снижает MI (хуже):**
- Высокий Halstead Volume (много операторов/операндов)
- Высокая цикломатическая сложность (CCN)
- Большой размер метода (LOC)

**Повышает MI (лучше):**
- Простые методы с малым числом операций
- Мало ветвлений (низкий CCN)
- Компактный код

### Пример

```php
// MI ≈ 95 (отличная поддерживаемость)
function add(int $a, int $b): int
{
    return $a + $b;
}

// MI ≈ 40 (средняя поддерживаемость)
function processComplexData(array $data): array
{
    $result = [];
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            foreach ($value as $subKey => $subValue) {
                if ($subValue > 100) {
                    $result[$key][$subKey] = $subValue * 2;
                } else {
                    $result[$key][$subKey] = $subValue;
                }
            }
        } else {
            $result[$key] = $value;
        }
    }
    return $result;
}
// Высокий Volume (много операций)
// Высокий CCN (много ветвлений)
// Высокий LOC (много строк)
```

---

## Aggregation

### HalsteadCollector

```php
new MetricDefinition(
    name: 'halstead.volume', // аналогично для остальных
    collectedAt: SymbolLevel::Method,
    aggregations: [
        SymbolLevel::Class_->value => [Average, Max],
        SymbolLevel::Namespace_->value => [Average, Max],
        SymbolLevel::Project->value => [Average, Max],
    ],
)
```

### MaintainabilityIndexCollector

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

**Агрегированные имена:**
- `halstead.volume.avg`, `halstead.volume.max`
- `halstead.difficulty.avg`, `halstead.effort.max`
- `mi.avg`, `mi.min` (минимум = наихудший MI в классе/пространстве имён)

---

## Использование

**Halstead Volume** — показывает объём информации в коде. Высокий Volume означает, что код содержит много операций и данных.

**Halstead Difficulty** — оценивает сложность понимания. Высокая Difficulty означает, что код использует много уникальных операторов и переменные повторяются часто.

**Maintainability Index** — комплексная метрика для быстрой оценки качества кода. Используй MI как первичный индикатор проблемных методов, затем смотри детали через CCN, Volume, и другие метрики.
