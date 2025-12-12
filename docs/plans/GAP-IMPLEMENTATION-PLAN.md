# Gap Implementation Plan — Сводный анализ

> **Дата:** 2025-12-11
> **Источник:** [FEATURE_GAP_ANALYSIS.md](../FEATURE_GAP_ANALYSIS.md)

---

## Резюме

Проанализированы недостающие фичи из GAP-анализа. Классифицированы по сложности реализации и ценности.

---

## Анализ инфраструктуры

### Текущая архитектура поддерживает

| Возможность | Статус | Комментарий |
|-------------|--------|-------------|
| Pattern detection в AST | ✅ | Через Visitor + Collector |
| File-level метрики | ✅ | MetricBag с aggregation |
| Method/Class-level метрики | ✅ | SymbolPath routing |
| Namespace-level агрегация | ✅ | MetricAggregator |
| Правила с порогами | ✅ | HierarchicalRuleInterface |
| JSON в метриках | ✅ | MetricBag принимает string |
| Конфигурация правил | ✅ | RuleOptionsInterface |

### Требует доработки для

| Возможность | Сложность | Что нужно |
|-------------|-----------|-----------|
| Unused code detection | Высокая | Data-flow анализ, scope tracking |
| Cross-file analysis | Высокая | Новая фаза pipeline |
| Inheritance tree | Средняя | Расширение DependencyGraph |

---

## Классификация фич

### Группа A: Quick Wins (реализуем)

**Сложность: Низкая | Ценность: Высокая**

| Фича | RFC | Оценка работы |
|------|-----|---------------|
| Code smell rules (goto, eval, etc.) | [RFC-009](RFC-009-CODE-SMELL-RULES.md) | 4-6 часов |
| Package metrics (functionCount) | [RFC-010](RFC-010-PACKAGE-METRICS.md) | 1-2 часа |

### Группа B: Средняя сложность (отложено)

**Сложность: Средняя | Ценность: Средняя**

| Фича | Блокер |
|------|--------|
| BooleanArgumentFlag | Много false positives |
| StaticAccess | Спорная ценность, много исключений |

### Группа C: Высокая сложность (не реализуем)

**Сложность: Высокая | Ценность: Высокая, но PHPStan лучше**

| Фича | Причина отказа |
|------|----------------|
| UnusedPrivateField | PHPStan делает это с data-flow анализом |
| UnusedPrivateMethod | То же |
| UnusedFormalParameter | То же |
| UnusedLocalVariable | То же |

### Группа D: Вне scope (не реализуем)

| Фича | Причина |
|------|---------|
| Naming conventions | PHP-CS-Fixer, Rector |
| CamelCase rules | Code style, не качество |
| HTML reports | Не core функционал |
| Dependency graph visualization | Есть DOT export, достаточно |

---

## План реализации

### Фаза 1: RFC-010 — Package Metrics (1-2 часа)

1. Расширить `ClassCountVisitor` — добавить `functionCount`
2. Расширить `ClassCountCollector` — добавить метрику
3. Тесты
4. Обновить README

**Зависимости:** Нет

### Фаза 2: RFC-009 — Code Smell Rules (4-6 часов)

**Этап 2.1: Коллектор (2 часа)**
1. `CodeSmellVisitor` — все паттерны
2. `CodeSmellCollector` — сбор метрик
3. Unit-тесты

**Этап 2.2: Правила высокого приоритета (2 часа)**
1. `GotoRule`, `EvalRule`, `EmptyCatchRule`, `DebugCodeRule`
2. Unit-тесты
3. Интеграционные тесты

**Этап 2.3: Правила среднего приоритета (2 часа)**
1. `ExitRule`, `ErrorSuppressionRule`, `CountInLoopRule`, `SuperglobalsRule`
2. Тесты

**Зависимости:** Нет

---

## Критерии приёмки

### RFC-010
- [ ] `functionCount` метрика работает
- [ ] Агрегация по namespace/project
- [ ] `composer check` проходит

### RFC-009
- [ ] 8 правил реализованы
- [ ] Конфигурация через aimd.yaml
- [ ] Baseline/suppression работают
- [ ] `composer check` проходит
- [ ] Документация обновлена

---

## Рекомендация

Начать с **RFC-010** (минимальные изменения, быстрый результат), затем **RFC-009** (больше ценности для пользователей).

---

## Ответ на вопрос: достаточно ли инфраструктуры?

**Да, для Quick Wins — полностью достаточно:**

1. Visitor + Collector паттерн работает
2. MetricBag поддерживает string (для JSON locations)
3. Rule options система готова
4. Автоматическая регистрация через DI

**Не хватает только для Unused Code Detection:**

Требуется data-flow анализ, который выходит за рамки текущей архитектуры. PHPStan решает эту задачу лучше — рекомендую интеграцию, а не дублирование.

---

## История изменений

| Дата | Изменение |
|------|-----------|
| 2025-12-11 | Создан сводный план |
