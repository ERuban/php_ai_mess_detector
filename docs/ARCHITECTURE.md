# AI Mess Detector — Архитектура

## Навигация

| Задача | Документ |
|--------|----------|
| **Начало работы** | [CLAUDE.md](../CLAUDE.md) — правила, структура, команды |
| **Новый коллектор** | [src/Metrics/README.md](../src/Metrics/README.md) |
| **Новое правило** | [src/Rules/README.md](../src/Rules/README.md) |
| **Понять контракты** | [src/Core/README.md](../src/Core/README.md) |
| **Pipeline анализа** | [src/Analysis/README.md](../src/Analysis/README.md) |
| **Форматтеры** | [src/Reporting/README.md](../src/Reporting/README.md) |
| **Конфигурация** | [src/Configuration/README.md](../src/Configuration/README.md) |
| **DI, кеш, CLI** | [src/Infrastructure/README.md](../src/Infrastructure/README.md) |

---

## Ключевые концепции

### 1. Граф зависимостей слоёв

```
Infrastructure → Analysis → Metrics/Rules/Reporting/Configuration → Core
```

- **Core** — контракты и примитивы (0 зависимостей кроме PHP + php-parser types)
- **Metrics/Rules/Reporting/Configuration** — доменные реализации (зависят только от Core)
- **Analysis** — оркестрация (зависит от доменов)
- **Infrastructure** — точка входа (зависит от всех)

**Правило:** зависимости только ВНИЗ по графу. Нарушения проверяются через `deptrac`.

### 2. Четырёхфазный pipeline

```
Collection (parallel) → Aggregation → RuleExecution → Reporting
     ↓                      ↓              ↓             ↓
  MetricBag[]        AggregatedMetrics  Violation[]   Output
```

| Фаза | % времени | Параллельна |
|------|-----------|-------------|
| Collection | 85-95% | Да (amphp/parallel) |
| Aggregation | 2-5% | Нет |
| RuleExecution | 1-3% | Нет |
| Reporting | <1% | Нет |

**Collection** — единственная параллелизуемая фаза (парсинг AST — узкое место).

### 3. Разделение Collector/Rule

| Компонент | Состояние | Задача |
|-----------|-----------|--------|
| **Collector** | Stateful per-file | Обход AST → MetricBag |
| **Rule** | Stateless | MetricRepository → Violation[] |

**Collectors** собирают метрики (одна метрика = один проход AST).
**Rules** анализируют готовые метрики (НЕ обходят AST).

### 4. SymbolPath — стабильный идентификатор

```php
SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
SymbolPath::forClass('App\Service', 'UserService');
SymbolPath::forNamespace('App\Service');
SymbolPath::forFile('src/Service/UserService.php');
```

Используется для:
- Идентификации violations
- Baseline (игнорирование известных проблем)
- Доступа к метрикам через MetricRepository

### 5. Автоматическая регистрация сервисов

Symfony DI с autoconfiguration — новые компоненты регистрируются автоматически:

| Компонент | Условие | Тег DI |
|-----------|---------|--------|
| Collector | implements `MetricCollectorInterface` | `aimd.collector` |
| Rule | implements `RuleInterface` | `aimd.rule` |
| Formatter | implements `FormatterInterface` | `aimd.formatter` |
| Stage | implements `ConfigurationStageInterface` | `aimd.config_stage` |

**Не нужно** менять `ContainerFactory` при добавлении новых компонентов.

---

## Архитектурные инварианты

### НЕ нарушать

1. **Core без зависимостей** — только PHP + php-parser types
2. **Rules stateless** — не обходят AST, только читают метрики
3. **Collectors stateful per-file** — сбрасываются между файлами через `reset()`
4. **Atomic cache writes** — через tmp + rename (race condition protection)
5. **Анонимные классы игнорируются** — только именованные классы считаются

### Проверка

```bash
composer deptrac   # архитектурные слои
composer phpstan   # типизация, level 8
composer test      # unit/integration тесты
```

---

## Расширение системы

### Добавить новую метрику

1. Создать collector в `src/Metrics/{Category}/`
2. Реализовать `MetricCollectorInterface`
3. **Готово** — автоматическая регистрация через DI

### Добавить новое правило

1. Создать rule в `src/Rules/{Category}/`
2. Реализовать `RuleInterface` + создать класс Options
3. **Готово** — автоматическая регистрация через DI

### Добавить новый формат вывода

1. Создать formatter в `src/Reporting/Formatter/`
2. Реализовать `FormatterInterface`
3. **Готово** — автоматическая регистрация через DI

**Детали** — в README.md соответствующего каталога.
