# Implementation Plan — AI Mess Detector

**Версия:** 2.0
**Дата:** 2025-12-08
**Изменения:** Переструктуризация по итогам ревью (Claude + Gemini + Codex)

---

## Обзор

Этот документ описывает план развития AI Mess Detector. Структура оптимизирована для:

1. **Быстрого adoption** — Baseline и Quick Start в первую очередь
2. **Практической ценности** — Git Integration раньше Performance
3. **Постепенной сложности** — от простого к сложному

### Принципы

1. **Baseline первым** — без него adoption в legacy проектах невозможен
2. **Quick wins** — pre-commit, GitHub Action снижают порог входа
3. **Performance по запросу** — оптимизация когда есть реальные пользователи
4. **Независимость фич** — каждая фича может быть реализована отдельным PR

---

## Этап 1: Killer Features

> **Цель:** Конкурентное преимущество и готовность к enterprise

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 1.2 | **Baseline Support** | [1.2_BASELINE.md](1.2_BASELINE.md) | Средняя | — |
| 1.1 | Cognitive Complexity | [1.1_COGNITIVE_COMPLEXITY.md](1.1_COGNITIVE_COMPLEXITY.md) | Средняя | — |
| 1.3 | Circular Dependency Detection | [1.3_CIRCULAR_DEPS.md](1.3_CIRCULAR_DEPS.md) | Низкая | DependencyGraph |

### Порядок реализации

```
1.2 Baseline Support ⭐ ─────→  ПЕРВЫМ (блокирует adoption)
         ↓
1.1 Cognitive Complexity ─┬─→  можно параллельно
1.3 Circular Dependencies ─┘
```

**Почему Baseline первым:** Без возможности игнорировать существующие нарушения команды не смогут внедрить инструмент в legacy проекты.

---

## Этап 1.5: Quick Start

> **Цель:** Снижение порога входа для малых и средних команд

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 1.5.1 | Pre-commit Hook | [1.5_QUICK_START.md](1.5_QUICK_START.md) | Низкая | — |
| 1.5.2 | GitHub Action | [1.5_QUICK_START.md](1.5_QUICK_START.md) | Низкая | — |
| 1.5.3 | Docker Image | [1.5_QUICK_START.md](1.5_QUICK_START.md) | Низкая | — |

### Порядок реализации

Все фичи независимы, можно делать параллельно.

---

## Этап 2: Практическая ценность

> **Цель:** Интеграция в реальные workflow разработки

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 2.1 | Git Integration (--analyze/--report) | [2.1_GIT_INTEGRATION.md](2.1_GIT_INTEGRATION.md) | Средняя | — |
| 2.2 | TCC/LCC Metrics | [2.2_TCC_LCC.md](2.2_TCC_LCC.md) | Средняя | — |
| 2.3 | RFC Metric | [2.3_RFC.md](2.3_RFC.md) | Низкая | DependencyGraph |

### Порядок реализации

```
2.1 Git Integration ⭐ ─────→  ПЕРВЫМ (--staged для pre-commit)
         ↓
2.2 TCC/LCC ─┬─→  можно параллельно
2.3 RFC ─────┘
```

**Примечание:** Dead Code Detection перенесён в Этап 5 (Advanced) из-за высокой сложности и конкуренции с PHPStan.

---

## Этап 3: Интеграции и DX

> **Цель:** Удобство использования и интеграция с CI/CD

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 3.1 | SARIF Formatter | [3.1_FORMATTERS.md](3.1_FORMATTERS.md) | Средняя | — |
| 3.2 | GitLab Code Quality Formatter | [3.1_FORMATTERS.md](3.1_FORMATTERS.md) | Низкая | — |
| 3.3 | Progress Bar | [3.3_PROGRESS.md](3.3_PROGRESS.md) | Низкая | — |
| 3.4 | PSR-3 Logger | [3.4_LOGGER.md](3.4_LOGGER.md) | Низкая | — |

### Порядок реализации

```
3.1 SARIF ⭐ ─────────────→  ПЕРВЫМ (GitHub + универсальный)
         ↓
3.2 GitLab ─┬─→  можно параллельно
3.3 Progress ─┤
3.4 Logger ───┘
```

**Почему SARIF первым:** Универсальный формат, поддерживается GitHub, VS Code, Azure DevOps, JetBrains.

---

## Этап 4: Производительность

> **Цель:** 10-20x ускорение для больших проектов (10K+ файлов)

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 4.1 | SQLite Storage + Metrics Cache | [4.1_STORAGE.md](4.1_STORAGE.md) | Средняя | — |
| 4.2 | Parallel Collection | [4.2_PARALLEL.md](4.2_PARALLEL.md) | Высокая | 4.1 |

### Порядок реализации

```
4.1 SQLite Storage ─────→  ПЕРВЫМ (база для кеширования)
         ↓
4.2 Parallel Collection ─→  потом (использует SQLite для результатов)
```

**Примечание:** Планы 2.2_CACHING и 2.3_SQLITE_REPOSITORY объединены в единый 4.1_STORAGE.

---

## Этап 5: Advanced Features (Future)

> **Цель:** Дополнительные возможности для продвинутых пользователей

| ID | Фича | Документ | Сложность | Зависимости |
|----|------|----------|-----------|-------------|
| 5.1 | Dead Code Detection (simplified) | [5.1_DEAD_CODE.md](5.1_DEAD_CODE.md) | Средняя | — |
| 5.2 | XML Formatter (PHPMD) | [3.1_FORMATTERS.md](3.1_FORMATTERS.md) | Низкая | — |
| 5.3 | DOT Export | [5.3_DOT_EXPORT.md](5.3_DOT_EXPORT.md) | Низкая | DependencyGraph |

---

## Сводная таблица

| Этап | Название | Фич | Ориентир |
|------|----------|-----|----------|
| 1 | Killer Features | 3 | 1-2 недели |
| 1.5 | Quick Start | 3 | 3-5 дней |
| 2 | Практическая ценность | 3 | 1-2 недели |
| 3 | Интеграции и DX | 4 | 1 неделя |
| 4 | Производительность | 2 | 2-3 недели |
| 5 | Advanced | 3 | по запросу |

**Итого:** 18 фич

---

## Ключевые изменения (v2.0)

### Переприоритизация

| Было | Стало | Причина |
|------|-------|---------|
| 1.1 Cognitive первым | 1.2 Baseline первым | Baseline блокирует adoption |
| Этап 2: Performance | Этап 4: Performance | Оптимизация без пользователей — waste |
| Этап 3: Practical Value | Этап 2: Practical Value | Git Integration важнее скорости |
| Dead Code в Этапе 3 | Dead Code в Этапе 5 | Сложно, конкурирует с PHPStan |

### Новые планы

- **1.5_QUICK_START.md** — pre-commit, GitHub Action, Docker
- **4.1_STORAGE.md** — объединение Caching + SQLite

### Удалённые/перемещённые планы

- **2.2_CACHING.md** → объединён в 4.1_STORAGE.md
- **2.3_SQLITE_REPOSITORY.md** → объединён в 4.1_STORAGE.md
- **3.4_DEAD_CODE.md** → перемещён в 5.1_DEAD_CODE.md (упрощённый)

---

## Навигация по документам

### Этап 1: Killer Features
- [1.1_COGNITIVE_COMPLEXITY.md](1.1_COGNITIVE_COMPLEXITY.md) — Cognitive Complexity метрика
- [1.2_BASELINE.md](1.2_BASELINE.md) — Baseline support для legacy проектов
- [1.3_CIRCULAR_DEPS.md](1.3_CIRCULAR_DEPS.md) — Детекция циклических зависимостей

### Этап 1.5: Quick Start
- [1.5_QUICK_START.md](1.5_QUICK_START.md) — Pre-commit, GitHub Action, Docker

### Этап 2: Практическая ценность
- [2.1_GIT_INTEGRATION.md](2.1_GIT_INTEGRATION.md) — Интеграция с Git (бывший 3.1)
- [2.2_TCC_LCC.md](2.2_TCC_LCC.md) — Tight/Loose Class Cohesion (бывший 3.2)
- [2.3_RFC.md](2.3_RFC.md) — Response for a Class (бывший 3.3)

### Этап 3: Интеграции и DX
- [3.1_FORMATTERS.md](3.1_FORMATTERS.md) — SARIF, GitLab, XML форматтеры
- [3.3_PROGRESS.md](3.3_PROGRESS.md) — Progress bar (бывший 4.5)
- [3.4_LOGGER.md](3.4_LOGGER.md) — PSR-3 логирование (бывший 4.4)

### Этап 4: Производительность
- [4.1_STORAGE.md](4.1_STORAGE.md) — SQLite Storage + Metrics Cache (объединение 2.2 + 2.3)
- [4.2_PARALLEL.md](4.2_PARALLEL.md) — Параллельный сбор метрик (бывший 2.1)

### Этап 5: Advanced
- [5.1_DEAD_CODE.md](5.1_DEAD_CODE.md) — Dead Code Detection (упрощённый, бывший 3.4)
- [5.3_DOT_EXPORT.md](5.3_DOT_EXPORT.md) — Экспорт графа зависимостей (бывший 4.6)
