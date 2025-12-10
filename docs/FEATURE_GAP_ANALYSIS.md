# Feature Gap Analysis — Возможности конкурентов

Анализ возможностей конкурентов (PHPMD, PHPMetrics, PDepend), которые **отсутствуют** в AIMD.

> **Статус:** Справочный документ для планирования будущих фич.
> **Дата:** 2025-12-10

---

## PHPMD — Правила, которых нет в AIMD

### Clean Code Rules

| Правило | Описание | Приоритет |
|---------|----------|-----------|
| `BooleanArgumentFlag` | Обнаружение boolean флагов в аргументах методов | Средний |
| `ElseExpression` | Использование `else` (предпочтение early return) | Низкий |
| `StaticAccess` | Статические вызовы (нарушение DI) | Средний |
| `UndefinedVariable` | Использование неопределённых переменных | Высокий |
| `DuplicatedArrayKey` | Дублирование ключей в массивах | Средний |
| `MissingImport` | Использование классов без use/import | Средний |
| `ErrorControlOperator` | Использование `@` для подавления ошибок | Средний |

### Naming Rules

| Правило | Описание | Приоритет |
|---------|----------|-----------|
| `ShortVariable` | Слишком короткие имена переменных ($a, $i) | Низкий |
| `LongVariable` | Слишком длинные имена (>20 символов) | Низкий |
| `ShortMethodName` | Слишком короткие имена методов | Низкий |
| `LongClassName` | Слишком длинные имена классов | Низкий |
| `ShortClassName` | Слишком короткие имена классов | Низкий |
| `ConstantNamingConventions` | Константы должны быть UPPER_CASE | Низкий |
| `BooleanGetMethodName` | Геттеры boolean должны быть is/has/can | Низкий |

### Unused Code Rules

| Правило | Описание | Приоритет |
|---------|----------|-----------|
| `UnusedPrivateField` | Неиспользуемые приватные поля | Высокий |
| `UnusedPrivateMethod` | Неиспользуемые приватные методы | Высокий |
| `UnusedFormalParameter` | Неиспользуемые параметры методов | Средний |
| `UnusedLocalVariable` | Неиспользуемые локальные переменные | Средний |

### Design Rules

| Правило | Описание | Приоритет |
|---------|----------|-----------|
| `GotoStatement` | Использование `goto` | Высокий |
| `EvalExpression` | Использование `eval()` | Высокий |
| `ExitExpression` | Использование `exit()`/`die()` | Средний |
| `CountInLoopExpression` | `count()` внутри условия цикла | Средний |
| `DevelopmentCodeFragment` | `var_dump()`, `print_r()` в коде | Высокий |
| `EmptyCatchBlock` | Пустые блоки catch | Высокий |

### Controversial Rules

| Правило | Описание | Приоритет |
|---------|----------|-----------|
| `Superglobals` | Прямой доступ к $_GET, $_POST и т.д. | Средний |
| `CamelCaseClassName` | Имена классов в CamelCase | Низкий |
| `CamelCaseMethodName` | Имена методов в camelCase | Низкий |
| `CamelCasePropertyName` | Имена свойств в camelCase | Низкий |
| `CamelCaseVariableName` | Имена переменных в camelCase | Низкий |
| `CamelCaseParameterName` | Имена параметров в camelCase | Низкий |

---

## PHPMetrics — Уникальные возможности

| Возможность | Описание | Приоритет |
|-------------|----------|-----------|
| **HTML Report** | Интерактивный HTML-отчёт с графиками | Низкий |
| **Violin Charts** | Визуализация распределения метрик | Низкий |
| **Treemap** | Визуализация размера классов | Низкий |
| **Dependency Graph** | Граф зависимостей (SVG) | Средний |
| **Git History Analysis** | Анализ истории изменений | Средний |
| **Coupling Visualization** | Визуализация связанности | Низкий |
| **Class Rank** | PageRank для классов | Низкий |

---

## PDepend — Уникальные метрики

### Package-level метрики

| Метрика | Описание | В AIMD |
|---------|----------|--------|
| `nop` | Number of Packages | Частично (namespace) |
| `nof` | Number of Functions | ❌ |
| `noi` | Number of Interfaces | ❌ |
| `not` | Number of Traits | ❌ |
| `noam` | Number of Added Methods | ❌ |
| `norm` | Number of Overwritten Methods | ❌ |

### Дополнительные метрики

| Метрика | Описание | В AIMD |
|---------|----------|--------|
| `hnt` | Hierarchy Nesting Level | ❌ |
| `varsi` | Variances in Inheritance | ❌ |
| `woc` | Weight of Class | ❌ |
| `rcr` | Reverse Code Reference | ❌ |

### Форматы вывода

| Формат | Описание | В AIMD |
|--------|----------|--------|
| JDepend XML | Для интеграции с Jenkins | ❌ |
| Summary XML | Агрегированные метрики | ❌ (есть JSON) |
| PHPUnit Coverage | Интеграция с покрытием | ❌ |

---

## Рекомендации по приоритетам

### Высокий приоритет (Quick Wins)

1. **UnusedPrivateField / UnusedPrivateMethod** — часто востребовано
2. **DevelopmentCodeFragment** — var_dump/print_r в продакшене
3. **EmptyCatchBlock** — скрытые ошибки
4. **GotoStatement / EvalExpression** — антипаттерны безопасности

### Средний приоритет

1. **BooleanArgumentFlag** — улучшает читаемость API
2. **StaticAccess** — нарушение DI принципов
3. **CountInLoopExpression** — производительность
4. **Superglobals** — архитектурные нарушения

### Низкий приоритет (Optional)

1. **Naming rules** — субъективные, есть PHP-CS-Fixer
2. **CamelCase rules** — стиль кода, не качество
3. **HTML визуализация** — не core функционал

---

## Заметки

- **Naming conventions** лучше оставить PHP-CS-Fixer / Rector
- **Unused code** — конкурирует с PHPStan, но может быть полезно
- **Clean code rules** — хороший кандидат для расширения
- **Визуализация** — не приоритет, есть сторонние инструменты

---

## История изменений

| Дата | Изменение |
|------|-----------|
| 2025-12-10 | Создан документ на основе сравнительного анализа |
