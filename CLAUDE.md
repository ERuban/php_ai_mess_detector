# CLAUDE.md — Руководство для ИИ агентов

**AI Mess Detector** — CLI-инструмент статического анализа PHP кода

---

## Среда разработки

Проект разрабатывается с помощью ИИ-агента в двух средах:
- **Локально** — Claude Code CLI на macOS
- **Удалённо** — [Claude Code on the Web](https://claude.ai/code) (Ubuntu)

При старте сессии в веб-среде автоматически выполняется `scripts/init-environment.sh` (через SessionStart hook), который устанавливает необходимые зависимости и инструменты.

---

## Обязательно прочитай

**Перед началом работы:**
1. Этот файл (CLAUDE.md) — правила работы
2. [ARCHITECTURE.md](docs/ARCHITECTURE.md) — понимание архитектуры
3. Документ в `/docs` для текущей задачи

**Перед реализацией компонента:**
- Прочитай соответствующий документ в `/docs`
- Проверь Definition of Done в конце документа
- Изучи связанные интерфейсы в `/docs/CORE.md`

---

## Структура проекта

```
src/
├── Core/                   # Контракты и примитивы (CORE.md)
│   ├── Metric/             # MetricBag, MetricCollectorInterface
│   ├── Rule/               # RuleInterface, RuleCategory, AnalysisContext
│   ├── Symbol/             # SymbolType, MethodInfo, ClassInfo
│   ├── Violation/          # Violation, Severity, SymbolPath
│   │   └── Filter/         # BaselineFilter, ViolationFilterInterface
│   ├── Dependency/         # DependencyGraphInterface, Dependency, CycleInterface
│   ├── Progress/           # ProgressReporter, NullProgressReporter
│   ├── Util/               # StringSet, утилиты
│   ├── Ast/                # FileParserInterface
│   ├── Namespace_/         # NamespaceDetectorInterface
│   └── Exception/
│
├── Metrics/                # Коллекторы метрик (METRICS.md)
│   ├── Complexity/         # CyclomaticComplexityCollector, CognitiveComplexityCollector
│   ├── Size/               # LocCollector, ClassCountCollector
│   ├── Coupling/           # RfcCollector
│   ├── Structure/          # TccLccCollector (cohesion)
│   ├── Halstead/           # HalsteadCollector
│   └── Maintainability/    # MaintainabilityIndexCollector
│
├── Rules/                  # Правила анализа (RULES.md)
│   ├── Complexity/         # ComplexityRule, CognitiveComplexityRule
│   ├── Size/               # SizeRule (hierarchical)
│   ├── Architecture/       # CircularDependencyRule
│   ├── Coupling/           # CouplingRule, DistanceRule
│   ├── Structure/          # CohesionRule (LCOM)
│   └── Maintainability/    # MaintainabilityIndexRule
│
├── Baseline/               # Baseline Support (BASELINE.md)
│   ├── Baseline.php        # Value object для baseline
│   ├── BaselineEntry.php   # Entry в baseline
│   ├── BaselineLoader.php  # Загрузка из JSON
│   ├── BaselineWriter.php  # Запись в JSON (atomic)
│   ├── BaselineGenerator.php  # Генерация из violations
│   ├── ViolationHasher.php    # Стабильные хеши
│   └── Suppression/           # @aimd-ignore теги
│       ├── Suppression.php
│       ├── SuppressionExtractor.php
│       └── SuppressionFilter.php
│
├── Analysis/               # Оркестрация (ANALYSIS.md)
│   ├── Analyzer.php        # Главный оркестратор
│   ├── Discovery/          # FileDiscoveryInterface
│   ├── Namespace_/         # PSR-4, Tokenizer детекторы
│   ├── Collector/          # CompositeCollector
│   ├── Aggregator/         # MetricAggregator
│   ├── Repository/         # InMemoryMetricRepository, SqliteMetricRepository
│   ├── Dependency/         # DependencyGraphBuilder
│   └── Parallel/           # ParallelExecutor, ParallelStrategyInterface
│
├── Reporting/              # Вывод (REPORTING.md)
│   └── Formatter/          # Text, JSON, Checkstyle, SARIF, GitLabCodeQuality
│
├── Configuration/          # Конфигурация (CONFIGURATION.md)
│   └── Loader/             # YamlConfigLoader
│
└── Infrastructure/         # CLI, DI, кеш (INFRASTRUCTURE.md, CACHING.md)
    ├── Ast/                # PhpFileParser, CachedFileParser
    ├── Cache/              # FileCache
    ├── Storage/            # Sqlite storage для метрик
    ├── Git/                # GitDiffParser, ChangedFilesProvider
    ├── Logging/            # PSR-3 Logger, FileLogger
    ├── DependencyInjection/
    └── Console/            # AnalyzeCommand, BaselineCleanupCommand, Hook commands
        ├── Command/        # Команды CLI
        └── Progress/       # ConsoleProgressReporter
```

---

## Ключевые возможности

### Метрики и правила
- **Complexity**: Cyclomatic (CCN), Cognitive Complexity
- **Maintainability**: Halstead, Maintainability Index
- **Coupling**: RFC (Response for Class), Distance from Main Sequence
- **Cohesion**: TCC/LCC (Tight/Loose Class Cohesion), LCOM4
- **Size**: LOC, Class Count, Namespace Size
- **Architecture**: Circular Dependency Detection, Dependency Graph

### Инфраструктура
- **Parallel Processing**: Multi-worker обработка файлов
- **Git Integration**: Анализ только измененных файлов, staged files
- **Baseline Support**: Игнорирование известных проблем, @aimd-ignore tags
- **Multiple Formats**: Text, JSON, Checkstyle, SARIF, GitLab Code Quality
- **Caching**: Кеширование AST для ускорения повторных запусков
- **Progress Reporting**: Progress bar, PSR-3 logging
- **Git Hooks**: Автоматическая проверка перед коммитом

---

## Критические правила

### 1. Граф зависимостей (НЕ НАРУШАТЬ!)

```
Infrastructure → Analysis → Metrics/Rules/Reporting/Configuration → Core
```

- **Core** не зависит ни от чего (только PHP + php-parser types)
- **Infrastructure** зависит от всех доменов
- Зависимости только ВНИЗ по графу

### 2. Stateless Rules, Stateful-per-file Collectors

```php
// ✅ Правильно: Rule читает готовые метрики
public function analyze(AnalysisContext $context): array {
    foreach ($context->metrics->all(SymbolType::Method) as $method) {
        $ccn = $context->metrics->get($method->symbolPath);
    }
}

// ❌ Неправильно: Rule обходит AST
public function analyze(AnalysisContext $context): array {
    $traverser = new NodeTraverser(); // WRONG!
}
```

### 3. Разделение фаз pipeline

```
Collection (parallel) → Aggregation → Analysis → Reporting
     ↓                      ↓            ↓           ↓
  MetricBag[]        AggregatedMetrics  Violation[]  Output
```

- **Collection** — единственная параллелизуемая фаза (85-95% времени)
- **Aggregation/Analysis/Reporting** — последовательные, быстрые

### 4. SymbolPath для идентификации

```php
// ✅ Используй SymbolPath для violations и метрик
SymbolPath::forMethod('App\Service', 'UserService', 'calculate');
SymbolPath::forClass('App\Service', 'UserService');
SymbolPath::forNamespace('App\Service');
SymbolPath::forFile('src/Service/UserService.php');

// ❌ Не используй строковые FQN напрямую
$repository->forMethod('App\Service\UserService::calculate'); // OLD API
```

### 5. Atomic cache writes

```php
// ✅ Правильно: atomic rename
$tmp = $path . '.tmp.' . getmypid();
file_put_contents($tmp, serialize($data));
rename($tmp, $path);

// ❌ Неправильно: прямая запись (race condition)
file_put_contents($path, serialize($data));
```

### 6. Анонимные классы — игнорировать

```php
// В ClassCountCollector:
if ($node instanceof Class_ && $node->name !== null) {
    // именованный класс — считаем
}
// anonymous — пропускаем
```

---

## Порядок реализации

### Этап 1: Core
1. Severity, RuleCategory (enums)
2. Location, SymbolPath, Violation (VO)
3. MetricBag, AggregatedMetrics (VO)
4. Все интерфейсы

**DoD:** PHPStan level 9, unit-тесты для VO

### Этап 2: Infrastructure/Ast
1. PhpFileParser
2. CacheInterface, FileCache, CacheKeyGenerator
3. CachedFileParser
4. FileParserFactory

**DoD:** Парсинг работает, кеш с atomic writes

### Этап 3: Metrics
1. CyclomaticComplexityCollector + Visitor
2. CognitiveComplexityCollector + Visitor
3. ClassCountCollector
4. LocCollector
5. HalsteadCollector + Visitor (volume, difficulty, effort)
6. MaintainabilityIndexCollector (MI = 171 - 5.2*ln(HV) - 0.23*CCN - 16.2*ln(LOC))
7. RfcCollector (Response for Class)
8. TccLccCollector (Tight/Loose Class Cohesion)

**DoD:** Коллекторы возвращают корректные MetricBag

### Этап 4: Analysis
1. FileDiscovery
2. NamespaceDetectors (PSR-4, Tokenizer, Chain)
3. CompositeCollector
4. InMemoryMetricRepository
5. MetricAggregator
6. Analyzer
7. DependencyGraphBuilder (граф зависимостей)
8. ParallelExecutor (параллельная обработка)

**DoD:** 4-фазный pipeline работает end-to-end

> **Реализовано:** SqliteMetricRepository для больших проектов

### Этап 5: Rules
1. ComplexityRule (hierarchical: method + class) — цикломатическая сложность
2. CognitiveComplexityRule — когнитивная сложность
3. SizeRule (hierarchical: class + namespace) — размер классов/пространств имен
4. MaintainabilityIndexRule — индекс поддерживаемости
5. CohesionRule — связность класса (LCOM4)
6. CouplingRule — связанность (RFC, coupling metrics)
7. DistanceRule — нормализованное расстояние от главной последовательности
8. CircularDependencyRule — циклические зависимости между классами

**DoD:** Правила генерируют корректные Violation

### Этап 6: Reporting
1. TextFormatter — читаемый вывод для консоли
2. JsonFormatter — структурированный JSON
3. CheckstyleFormatter — совместимость с Checkstyle
4. SarifFormatter — SARIF 2.1.0 (Static Analysis Results Interchange Format)
5. GitLabCodeQualityFormatter — GitLab Code Quality Report
6. FormatterRegistry — регистрация и выбор форматтеров

**DoD:** Вывод читаемый, exit codes корректные, поддержка CI/CD

### Этап 7: Configuration
1. YamlConfigLoader
2. RuleOptionsFactory
3. CliOptionsParser

**DoD:** Конфиг мержится: defaults → file → CLI

### Этап 8: Infrastructure/Console
1. ContainerFactory + CompilerPasses
2. AnalyzeCommand (с Git, parallel, logging, progress)
3. BaselineCleanupCommand
4. HookInstallCommand, HookStatusCommand, HookUninstallCommand
5. ConsoleProgressReporter (progress bar)
6. FileLogger (PSR-3)
7. GitDiffParser, ChangedFilesProvider
8. bin/aimd

**DoD:** `bin/aimd analyze src/` работает, Git integration, parallel, hooks

---

## Технологический стек

| Инструмент | Версия | Назначение |
|------------|--------|-----------|
| PHP | ^8.4 | Runtime |
| nikic/php-parser | ^5.0 | Парсинг AST |
| symfony/console | ^8.0 | CLI |
| symfony/dependency-injection | ^8.0 | DI контейнер |
| symfony/yaml | ^8.0 | YAML конфигурация |
| symfony/finder | ^8.0 | Поиск файлов |
| psr/log | ^3.0 | PSR-3 логгирование |
| PHPUnit | ^12.0 | Тесты |
| PHPStan | ^2.0, level 8 | Статический анализ |
| PHP-CS-Fixer | ^3.0 | Code style (PER-CS 2.0) |
| Deptrac | ^2.0 | Архитектурные слои |

## Команды

```bash
# Установка зависимостей
composer install

# Тесты
composer test           # PHPUnit
composer test:coverage  # с coverage

# Статический анализ
composer phpstan        # PHPStan level 8

# Архитектурные правила
composer deptrac        # Проверка слоёв

# Полная валидация
composer check          # tests + phpstan + deptrac

# Code style
composer cs-fix         # PHP-CS-Fixer
```

### Analysis Commands

```bash
# Базовый анализ
bin/aimd analyze src/

# Выбор формата вывода
bin/aimd analyze src/ --format=json
bin/aimd analyze src/ --format=checkstyle
bin/aimd analyze src/ --format=sarif
bin/aimd analyze src/ --format=gitlab

# Параллельная обработка (auto-detect CPU cores)
bin/aimd analyze src/ --workers=0

# Явное указание количества воркеров
bin/aimd analyze src/ --workers=4

# Отключение параллелизма
bin/aimd analyze src/ --workers=1

# Настройка логирования
bin/aimd analyze src/ --log-file=debug.log --log-level=debug

# Отключение прогресс-бара
bin/aimd analyze src/ --no-progress

# Управление кешем
bin/aimd analyze src/ --no-cache
bin/aimd analyze src/ --clear-cache
bin/aimd analyze src/ --cache-dir=.custom-cache
```

### Git Integration Commands

```bash
# Анализировать только staged файлы
bin/aimd analyze src/ --staged

# Анализировать все файлы, показать только violations в изменениях
bin/aimd analyze src/ --diff=main

# Полный контроль над scope
bin/aimd analyze src/ --analyze=git:staged --report=git:main..HEAD

# Strict mode - только точные совпадения (без parent namespaces)
bin/aimd analyze src/ --report=git:main..HEAD --report-strict
```

### Baseline Commands

```bash
# Анализ с baseline (игнорировать известные violations)
bin/aimd analyze src/ --baseline=baseline.json

# Генерация baseline из текущих violations
bin/aimd analyze src/ --generate-baseline=baseline.json

# Показать количество исправленных violations
bin/aimd analyze src/ --baseline=baseline.json --show-resolved

# Игнорировать stale entries в baseline (не fail)
bin/aimd analyze src/ --baseline=baseline.json --baseline-ignore-stale

# Показать suppressed violations (@aimd-ignore)
bin/aimd analyze src/ --show-suppressed

# Игнорировать suppression tags
bin/aimd analyze src/ --no-suppression

# Очистить baseline от stale entries
bin/aimd baseline:cleanup baseline.json
```

### Git Hook Commands

```bash
# Установить pre-commit hook
bin/aimd hook:install

# Проверить статус hook
bin/aimd hook:status

# Удалить pre-commit hook
bin/aimd hook:uninstall
```

### Rule Configuration Commands

```bash
# Настройка пороговых значений для правил
bin/aimd analyze src/ --cc-warning=10 --cc-error=20
bin/aimd analyze src/ --cognitive-warning=15 --cognitive-error=30
bin/aimd analyze src/ --mi-warning=65 --mi-error=50
bin/aimd analyze src/ --lcom-warning=0.5 --lcom-error=0.3

# Отключение конкретных правил
bin/aimd analyze src/ --disable-rule=complexity
bin/aimd analyze src/ --disable-rule=complexity.method
bin/aimd analyze src/ --disable-rule=cognitive

# Запуск только конкретных правил
bin/aimd analyze src/ --only-rule=complexity
bin/aimd analyze src/ --only-rule=complexity.method,cognitive

# Специфичные опции для правил
bin/aimd analyze src/ --rule-opt=circular:max_cycles=5
bin/aimd analyze src/ --rule-opt=distance:instability_threshold=0.8
```

### Suppression Tags

```php
/**
 * @aimd-ignore complexity Сложная бизнес-логика, рефакторинг запланирован
 */
class LegacyService
{
    /**
     * @aimd-ignore-next-line ccn
     */
    public function complexMethod(): void
    {
        // ...
    }
}

// @aimd-ignore-file - игнорировать весь файл
```

---

## Процесс работы

### После каждого этапа

1. `composer check` — тесты + phpstan + deptrac
2. Исправить все ошибки
3. Коммит с описанием этапа

### При реализации компонента

1. Прочитай документ в `/docs`
2. Реализуй контракт (интерфейс)
3. Напиши unit-тесты
4. Проверь граничные случаи из документа
5. `composer check`

### Формат коммитов

```
<тип>: краткое описание

Детали (опционально)

🤖 Generated with Claude Code
Co-Authored-By: Claude <noreply@anthropic.com>
```

Типы: `feat`, `fix`, `refactor`, `test`, `docs`, `chore`

---

## Связанные документы

### Основная документация
- [ARCHITECTURE.md](docs/ARCHITECTURE.md) — общая архитектура
- [CORE.md](docs/CORE.md) — контракты и примитивы
- [METRICS.md](docs/METRICS.md) — коллекторы метрик
- [RULES.md](docs/RULES.md) — правила анализа
- [ANALYSIS.md](docs/ANALYSIS.md) — оркестрация
- [REPORTING.md](docs/REPORTING.md) — форматирование
- [CONFIGURATION.md](docs/CONFIGURATION.md) — конфигурация
- [INFRASTRUCTURE.md](docs/INFRASTRUCTURE.md) — CLI, DI
- [CACHING.md](docs/CACHING.md) — кеширование
- [QUICK_START.md](docs/QUICK_START.md) — быстрый старт
- [GITHUB_ACTION.md](docs/GITHUB_ACTION.md) — GitHub Action интеграция

### Планы реализации
- [plans/0_IMPLEMENTATION_PLAN.md](docs/plans/0_IMPLEMENTATION_PLAN.md) — общий план развития
- [plans/1.1_COGNITIVE_COMPLEXITY.md](docs/plans/1.1_COGNITIVE_COMPLEXITY.md) — когнитивная сложность
- [plans/1.2_BASELINE.md](docs/plans/1.2_BASELINE.md) — baseline support
- [plans/1.3_CIRCULAR_DEPS.md](docs/plans/1.3_CIRCULAR_DEPS.md) — обнаружение циклических зависимостей
- [plans/1.5_QUICK_START.md](docs/plans/1.5_QUICK_START.md) — quick start features
- [plans/2.1_TCC_LCC.md](docs/plans/2.1_TCC_LCC.md) — cohesion метрики (TCC/LCC)
- [plans/2.2_RFC.md](docs/plans/2.2_RFC.md) — Response for Class метрика
- [plans/3.1_GIT_INTEGRATION.md](docs/plans/3.1_GIT_INTEGRATION.md) — Git интеграция
- [plans/3.2_FORMATTERS.md](docs/plans/3.2_FORMATTERS.md) — SARIF, GitLab форматтеры
- [plans/4.1_STORAGE.md](docs/plans/4.1_STORAGE.md) — Sqlite storage
- [plans/4.2_PARALLEL.md](docs/plans/4.2_PARALLEL.md) — параллельная обработка
- [plans/4.3_LOGGER.md](docs/plans/4.3_LOGGER.md) — PSR-3 логгирование
- [plans/4.4_PROGRESS.md](docs/plans/4.4_PROGRESS.md) — progress reporter
- [plans/4.5_DOT_EXPORT.md](docs/plans/4.5_DOT_EXPORT.md) — экспорт графа зависимостей [PLANNED]
- [plans/5.1_DEAD_CODE.md](docs/plans/5.1_DEAD_CODE.md) — обнаружение мертвого кода [PLANNED]
