# Documentation Index — AI Mess Detector

Полная документация проекта статического анализатора PHP кода. Выберите нужную категорию для быстрого поиска информации.

---

## Getting Started

Начните отсюда, если вы новичок в проекте или хотите быстро интегрировать инструмент.

- **[Quick Start](QUICK_START.md)** — три способа быстрой интеграции (pre-commit hook, GitHub Action, Docker)
- **[GitHub Action Integration](GITHUB_ACTION.md)** — подробное руководство по интеграции с CI/CD pipelines

---

## Architecture & Design

Поймите внутреннее устройство и принципы проектирования AI Mess Detector.

- **[Architecture Overview](ARCHITECTURE.md)** — общая архитектура, граф зависимостей, разделение на слои
- **[Core Primitives](../src/Core/README.md)** — контракты, Value Objects и Enums (Severity, SymbolPath, Violation, MetricBag и т.д.)

---

## Components

Документация по отдельным компонентам системы анализа.

- **[Metrics Collectors](../src/Metrics/README.md)** — коллекторы метрик (Cyclomatic Complexity, LOC, Class Count и т.д.)
- **[Analysis Rules](../src/Rules/README.md)** — правила анализа и интерпретация метрик (ComplexityRule, SizeRule и т.д.)
- **[Analysis Orchestration](../src/Analysis/README.md)** — четырёхфазный pipeline (Collection → Aggregation → Analysis → Reporting)
- **[Reporting](../src/Reporting/README.md)** — форматирование вывода (Text, JSON, Checkstyle форматы)

---

## Configuration & Infrastructure

Настройка инструмента, CLI интерфейс, DI контейнер и кеширование.

- **[Configuration](../src/Configuration/README.md)** — система управления конфигурацией (YAML, defaults, CLI options)
- **[Infrastructure](../src/Infrastructure/README.md)** — CLI (Symfony Console), DI контейнер, парсер PHP, progress reporting, кеширование

---

## For AI Agents

- **[CLAUDE.md](../CLAUDE.md)** — обязательное руководство для ИИ-агентов (правила работы, граф зависимостей, порядок реализации)

---

## Development

Отчёты о качестве, бенчмарки и планы реализации функций.

- **[Test Quality Report](TEST_QUALITY_REPORT.md)** — отчёт о покрытии и качестве тестов
- **[Benchmarks](BENCHMARKS.md)** — сравнительный анализ с конкурентами (PHPMD, PDepend, PHPMetrics)
- **[Implementation Plans](plans/)** — планы реализации функций по версиям:
  - [0. Master Implementation Plan](plans/0_IMPLEMENTATION_PLAN.md) — общий план проекта
  - [1.1 Cognitive Complexity Rule](plans/1.1_COGNITIVE_COMPLEXITY.md)
  - [1.2 Baseline Support](plans/1.2_BASELINE.md)
  - [1.3 Circular Dependencies Detection](plans/1.3_CIRCULAR_DEPS.md)
  - [1.5 Quick Start Integration](plans/1.5_QUICK_START.md)
  - [2.1 Tight & Loose Class Cohesion](plans/2.1_TCC_LCC.md)
  - [2.2 Response For Class (RFC)](plans/2.2_RFC.md)
  - [3.1 Git Integration](plans/3.1_GIT_INTEGRATION.md)
  - [3.2 Additional Formatters](plans/3.2_FORMATTERS.md)
  - [4.1 SQLite Storage](plans/4.1_STORAGE.md)
  - [4.2 Parallel Processing](plans/4.2_PARALLEL.md)
  - [4.3 Structured Logging](plans/4.3_LOGGER.md)
  - [4.4 Progress Reporting](plans/4.4_PROGRESS.md)
  - [4.5 Dependency Graph Export (DOT)](plans/4.5_DOT_EXPORT.md)
  - [5.1 Dead Code Detection](plans/5.1_DEAD_CODE.md)

---

## Quick Navigation

**Я создаю новый компонент:**
1. Прочитайте [CLAUDE.md](../CLAUDE.md) для понимания правил
2. Прочитайте [ARCHITECTURE.md](ARCHITECTURE.md) для контекста
3. Выберите нужный компонент выше и прочитайте соответствующий документ

**Я хочу интегрировать инструмент:**
→ [Quick Start](QUICK_START.md) или [GitHub Action](GITHUB_ACTION.md)

**Я хочу понять систему целиком:**
→ [Architecture Overview](ARCHITECTURE.md) → [Core Primitives](../src/Core/README.md)

**Я хочу реализовать новую функцию:**
→ [Implementation Plans](plans/) → соответствующий документ функции

---

## Key Concepts

Краткая справка по ключевым концепциям:

| Термин | Описание |
|--------|---------|
| **SymbolPath** | Уникальный идентификатор кода (метод, класс, namespace или файл) |
| **MetricBag** | Контейнер для собранных метрик из одного файла |
| **MetricCollector** | Компонент, собирающий метрики из AST (stateful per-file) |
| **Rule** | Компонент, интерпретирующий метрики и генерирующий violations (stateless) |
| **Violation** | Обнаруженное нарушение правила с severity, location и сообщением |
| **AnalysisContext** | Контекст анализа, содержащий метрики и граф зависимостей |
| **Pipeline** | Четырёхфазный процесс: Collection → Aggregation → Analysis → Reporting |

---

## Technology Stack

- **PHP:** ^8.4
- **Parser:** nikic/php-parser ^5.0
- **DI Container:** symfony/dependency-injection ^8.0
- **Console:** symfony/console ^8.0
- **Testing:** PHPUnit ^12.0
- **Static Analysis:** PHPStan ^2.0 (level 8)
- **Code Style:** PHP-CS-Fixer ^3.0 (PER-CS 2.0)
- **Architecture:** Deptrac ^2.0

---

## Essential Commands

```bash
# Install dependencies
composer install

# Run tests
composer test                 # Run PHPUnit
composer test:coverage        # With coverage report

# Static analysis
composer phpstan              # Run PHPStan level 8
composer deptrac              # Check architecture layers
composer cs-fix               # Fix code style

# Full validation
composer check                # tests + phpstan + deptrac + cs-fix

# Analyze your code
bin/aimd analyze src/         # Run analysis
bin/aimd analyze src/ --help  # See all options
```

---

## Contributing

Перед началом работы убедитесь, что вы прочитали:
1. [CLAUDE.md](../CLAUDE.md) — правила для разработчиков-агентов
2. [ARCHITECTURE.md](ARCHITECTURE.md) — архитектура проекта
3. Соответствующий документ компонента из этого индекса

Следуйте процессу:
1. `composer check` после каждого этапа реализации
2. Коммитьте с типом (`feat`, `fix`, `test`, `refactor`, `docs`, `chore`)
3. Создавайте pull requests в основную ветку

---

**Последнее обновление:** 2025-12-10
