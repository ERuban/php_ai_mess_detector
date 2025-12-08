# Implementation Plan — AI Mess Detector

**Версия:** 1.0
**Дата:** 2025-12-07

---

## Обзор

Этот документ описывает план развития AI Mess Detector на 4 приоритетных этапа. Каждый этап содержит фичи, которые можно реализовывать независимо в рамках этапа.

### Принципы

1. **Независимость фич** — каждая фича в этапе может быть реализована отдельным PR
2. **Backward Compatibility** — новые фичи не ломают существующий API
3. **Definition of Done** — каждая фича имеет чёткие критерии завершения
4. **Тесты первичны** — фича не считается готовой без тестов

---

## Этап 1: Killer Features

> **Цель:** Конкурентное преимущество и готовность к enterprise

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 1.1 | Cognitive Complexity | [1.1_COGNITIVE_COMPLEXITY.md](1.1_COGNITIVE_COMPLEXITY.md) | Средняя | — |
| 1.2 | Baseline Support | [1.2_BASELINE.md](1.2_BASELINE.md) | Средняя | — |
| 1.3 | Circular Dependency Detection | [1.3_CIRCULAR_DEPS.md](1.3_CIRCULAR_DEPS.md) | Низкая | DependencyGraph (готов) |

### Порядок реализации

```
1.1 Cognitive Complexity  ─┬─→  можно параллельно
1.2 Baseline Support      ─┤
1.3 Circular Dependencies ─┘
```

Все три фичи независимы и могут разрабатываться параллельно.

---

## Этап 2: Производительность

> **Цель:** 10-20x ускорение для больших проектов

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 2.1 | Parallel Collection | [2.1_PARALLEL.md](2.1_PARALLEL.md) | Высокая | — |
| 2.2 | Metrics Caching | [2.2_CACHING.md](2.2_CACHING.md) | Средняя | — |
| 2.3 | SQLite Repository | [2.3_SQLITE_REPOSITORY.md](2.3_SQLITE_REPOSITORY.md) | Средняя | — |

### Порядок реализации

```
2.1 Parallel Collection ─┬─→ можно параллельно
2.2 Metrics Caching ─────┤
2.3 SQLite Repository ───┘
```

Все три фичи независимы. Кеширование ортогонально к параллелизации.

---

## Этап 3: Практическая ценность

> **Цель:** Интеграция в реальные workflow разработки

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 3.1 | Git Integration (--analyze/--report) | [3.1_GIT_INTEGRATION.md](3.1_GIT_INTEGRATION.md) | Средняя | — |
| 3.2 | TCC/LCC Metrics | [3.2_TCC_LCC.md](3.2_TCC_LCC.md) | Средняя | — |
| 3.3 | RFC Metric | [3.3_RFC.md](3.3_RFC.md) | Низкая | DependencyGraph |
| 3.4 | Dead Code Detection | [3.4_DEAD_CODE.md](3.4_DEAD_CODE.md) | Высокая | DependencyGraph |

### Порядок реализации

```
3.1 Git Diff ─────────────┬─→ можно параллельно
3.2 TCC/LCC ──────────────┤
3.3 RFC ──────────────────┤
3.4 Dead Code Detection ──┘
```

---

## Этап 4: Интеграции и DX

> **Цель:** Удобство использования и интеграция с CI/CD

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 4.1 | GitLab Code Quality Formatter | [4.1_FORMATTERS.md](4.1_FORMATTERS.md) | Низкая | — |
| 4.2 | SARIF Formatter | [4.1_FORMATTERS.md](4.1_FORMATTERS.md) | Средняя | — |
| 4.3 | XML Formatter (PHPMD) | [4.1_FORMATTERS.md](4.1_FORMATTERS.md) | Низкая | — |
| 4.4 | PSR-3 Logger | [4.4_LOGGER.md](4.4_LOGGER.md) | Низкая | — |
| 4.5 | Progress Bar | [4.5_PROGRESS.md](4.5_PROGRESS.md) | Низкая | — |
| 4.6 | Dependency Graph Export (DOT) | [4.6_DOT_EXPORT.md](4.6_DOT_EXPORT.md) | Низкая | DependencyGraph |

### Порядок реализации

Все фичи независимы, можно реализовывать в любом порядке.

---

## Сводная таблица

| Этап | Фич | Сложность | Ориентир |
|------|-----|-----------|----------|
| 1. Killer Features | 3 | Средняя | 1-2 недели |
| 2. Производительность | 3 | Высокая | 2-3 недели |
| 3. Практическая ценность | 4 | Средняя-Высокая | 2-3 недели |
| 4. Интеграции и DX | 6 | Низкая-Средняя | 1-2 недели |

**Итого:** 16 фич

---

## Навигация по документам

### Этап 1
- [1.1_COGNITIVE_COMPLEXITY.md](1.1_COGNITIVE_COMPLEXITY.md) — Cognitive Complexity метрика
- [1.2_BASELINE.md](1.2_BASELINE.md) — Baseline support для legacy проектов
- [1.3_CIRCULAR_DEPS.md](1.3_CIRCULAR_DEPS.md) — Детекция циклических зависимостей

### Этап 2
- [2.1_PARALLEL.md](2.1_PARALLEL.md) — Параллельный сбор метрик
- [2.2_CACHING.md](2.2_CACHING.md) — Кеширование метрик
- [2.3_SQLITE_REPOSITORY.md](2.3_SQLITE_REPOSITORY.md) — SQLite хранилище метрик

### Этап 3
- [3.1_GIT_INTEGRATION.md](3.1_GIT_INTEGRATION.md) — Интеграция с Git
- [3.2_TCC_LCC.md](3.2_TCC_LCC.md) — Tight/Loose Class Cohesion
- [3.3_RFC.md](3.3_RFC.md) — Response for a Class
- [3.4_DEAD_CODE.md](3.4_DEAD_CODE.md) — Детекция мёртвого кода

### Этап 4
- [4.1_FORMATTERS.md](4.1_FORMATTERS.md) — Новые форматтеры (GitLab, SARIF, XML)
- [4.4_LOGGER.md](4.4_LOGGER.md) — PSR-3 логирование
- [4.5_PROGRESS.md](4.5_PROGRESS.md) — Progress bar
- [4.6_DOT_EXPORT.md](4.6_DOT_EXPORT.md) — Экспорт графа зависимостей
