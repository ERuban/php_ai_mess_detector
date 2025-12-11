# Complexity Metrics

Метрики сложности измеряют количество путей выполнения и когнитивную нагрузку кода.

---

## Cyclomatic Complexity (CCN)

**Collector:** `CyclomaticComplexityCollector`
**Provides:** `ccn`
**Level:** Method

### Формула

```
CCN = 1 + количество точек ветвления
```

### Точки ветвления

| Конструкция | Вклад |
|-------------|-------|
| `if` | +1 |
| `elseif` | +1 |
| `while`, `for`, `foreach` | +1 |
| `case` (в switch) | +1 |
| `catch` | +1 |
| `&&`, `\|\|`, `and`, `or` | +1 |
| `?:` (тернарный) | +1 |
| `??` (null coalescing) | +1 |
| `?->` (nullsafe) | +1 |

### Интерпретация

| CCN | Качество |
|-----|----------|
| 1-5 | Простая функция |
| 6-10 | Средняя сложность |
| 11-20 | Сложная функция |
| 21+ | Очень сложная, требует рефакторинга |

---

## Cognitive Complexity

**Collector:** `CognitiveComplexityCollector`
**Provides:** `cognitive`
**Level:** Method

### Отличия от CCN

| Аспект | CCN | Cognitive |
|--------|-----|-----------|
| Цель | Количество путей | Сложность понимания |
| `a && b && c` | +3 | +1 (одна цепочка) |
| Вложенность | Не учитывается | +1 за уровень |
| `switch` | +N cases | +1 |

### Алгоритм

**Базовые инкременты (+1):**
- `if`, `elseif`, `else`, `switch`
- `for`, `foreach`, `while`, `do-while`
- `catch`, `goto`, `break LABEL`, `continue LABEL`
- Рекурсивный вызов
- Логическая цепочка (`&&`, `\|\|`)
- Тернарный `?:`, `??`, `match`

**Бонус за вложенность:**

```php
if ($a) {                    // +1 (nesting=0)
    if ($b) {                // +2 (1 + nesting=1)
        foreach ($c as $d) { // +3 (1 + nesting=2)
            // ...
        }
    }
}
```

### Пример

```php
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

| Cognitive | Качество |
|-----------|----------|
| 0-10 | Простой код |
| 11-15 | Средняя сложность |
| 16-25 | Сложный код |
| 25+ | Очень сложный, рефакторинг необходим |

---

## NPath Complexity

**Collector:** `NpathComplexityCollector`
**Provides:** `npath`
**Level:** Method

### Отличия от CCN

| Аспект | CCN | NPath |
|--------|-----|-------|
| Что считает | Независимые пути (линейно) | Все комбинации (экспоненциально) |
| Вложенность | Не учитывается | Мультипликация |
| `if + if` | +2 | ×2 (2 × 2 = 4 пути) |

### Формулы

**Последовательность:** `NPath = NPath(A) × NPath(B)`

**Ветвление:**
```
if (cond) { then } else { else }
NPath = NPath(cond) + NPath(then) + NPath(else)
```

**Циклы:**
```
while (cond) { body }
NPath = NPath(cond) + NPath(body)
```

**Switch:**
```
NPath = Σ NPath(case_i)
```

### Примеры

```php
// NPath = 1
function simple(int $x): int {
    return $x + 1;
}

// NPath = 4, CCN = 3
function nested(int $x, int $y): int {
    if ($x > 0) {           // 2 пути
        if ($y > 0) {       // × 2 = 4 комбинации
            return $x + $y;
        }
        return $x;
    }
    return 0;
}

// NPath = 16, CCN = 5
function manyIfs(bool $a, bool $b, bool $c, bool $d): int {
    $result = 0;
    if ($a) $result += 1;
    if ($b) $result += 2;
    if ($c) $result += 4;
    if ($d) $result += 8;
    return $result;  // 2^4 = 16 комбинаций
}
```

### Интерпретация

| NPath | Качество |
|-------|----------|
| 1-10 | Простая функция |
| 11-50 | Средняя сложность |
| 51-200 | Сложная функция |
| 200+ | Практически невозможно протестировать все пути |

---

## Aggregation

Все метрики собираются на уровне **Method** и агрегируются вверх:

```php
new MetricDefinition(
    name: 'ccn', // 'cognitive', 'npath'
    collectedAt: SymbolLevel::Method,
    aggregations: [
        SymbolLevel::Class_->value => [Sum, Average, Max],
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

**Агрегированные имена:** `ccn.sum`, `ccn.avg`, `ccn.max`, `cognitive.sum`, `npath.avg`, и т.д.
