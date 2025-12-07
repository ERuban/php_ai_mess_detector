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
| 1.1 | Cognitive Complexity | [COGNITIVE_COMPLEXITY.md](COGNITIVE_COMPLEXITY.md) | Средняя | — |
| 1.2 | Baseline Support | [BASELINE.md](BASELINE.md) | Средняя | — |
| 1.3 | Circular Dependency Detection | [CIRCULAR_DEPS.md](CIRCULAR_DEPS.md) | Низкая | DependencyGraph (готов) |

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
| 2.1 | Parallel Collection | [PARALLEL.md](PARALLEL.md) | Высокая | — |
| 2.2 | Incremental Analysis | [INCREMENTAL.md](INCREMENTAL.md) | Высокая | 2.1 (опционально) |
| 2.3 | SQLite Repository | [SQLITE_REPOSITORY.md](SQLITE_REPOSITORY.md) | Средняя | — |

### Порядок реализации

```
2.1 Parallel Collection ──→ 2.2 Incremental (использует parallel)
         │
2.3 SQLite Repository ────→ (независимо)
```

---

## Этап 3: Практическая ценность

> **Цель:** Интеграция в реальные workflow разработки

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 3.1 | Git Diff Integration | [GIT_INTEGRATION.md](GIT_INTEGRATION.md) | Средняя | — |
| 3.2 | TCC/LCC Metrics | [TCC_LCC.md](TCC_LCC.md) | Средняя | — |
| 3.3 | RFC Metric | [RFC.md](RFC.md) | Низкая | DependencyGraph |
| 3.4 | Dead Code Detection | [DEAD_CODE.md](DEAD_CODE.md) | Высокая | DependencyGraph |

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
| 4.1 | GitLab Code Quality Formatter | [FORMATTERS.md](FORMATTERS.md) | Низкая | — |
| 4.2 | SARIF Formatter | [FORMATTERS.md](FORMATTERS.md) | Средняя | — |
| 4.3 | XML Formatter (PHPMD) | [FORMATTERS.md](FORMATTERS.md) | Низкая | — |
| 4.4 | PSR-3 Logger | [LOGGER.md](LOGGER.md) | Низкая | — |
| 4.5 | Progress Bar | [PROGRESS.md](PROGRESS.md) | Низкая | — |
| 4.6 | Dependency Graph Export (DOT) | [DOT_EXPORT.md](DOT_EXPORT.md) | Низкая | DependencyGraph |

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
- [COGNITIVE_COMPLEXITY.md](COGNITIVE_COMPLEXITY.md) — Cognitive Complexity метрика
- [BASELINE.md](BASELINE.md) — Baseline support для legacy проектов
- [CIRCULAR_DEPS.md](CIRCULAR_DEPS.md) — Детекция циклических зависимостей

### Этап 2
- [PARALLEL.md](PARALLEL.md) — Параллельный сбор метрик
- [INCREMENTAL.md](INCREMENTAL.md) — Инкрементальный анализ
- [SQLITE_REPOSITORY.md](SQLITE_REPOSITORY.md) — SQLite хранилище метрик

### Этап 3
- [GIT_INTEGRATION.md](GIT_INTEGRATION.md) — Интеграция с Git
- [TCC_LCC.md](TCC_LCC.md) — Tight/Loose Class Cohesion
- [RFC.md](RFC.md) — Response for a Class
- [DEAD_CODE.md](DEAD_CODE.md) — Детекция мёртвого кода

### Этап 4
- [FORMATTERS.md](FORMATTERS.md) — Новые форматтеры (GitLab, SARIF, XML)
- [LOGGER.md](LOGGER.md) — PSR-3 логирование
- [PROGRESS.md](PROGRESS.md) — Progress bar
- [DOT_EXPORT.md](DOT_EXPORT.md) — Экспорт графа зависимостей
