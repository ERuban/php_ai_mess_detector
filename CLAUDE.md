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
3. README.md в соответствующем `src/` каталоге для текущей задачи

**Перед реализацией компонента:**
- Прочитай README.md в соответствующем каталоге `src/`
- Проверь Definition of Done в конце документа
- Изучи связанные интерфейсы в `src/Core/README.md`

---

## Структура проекта

```
src/
├── Core/                   # Контракты и примитивы (README.md)
│   ├── Metric/             # MetricBag, MetricCollectorInterface, MetricDefinition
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
├── Metrics/                # Коллекторы метрик (README.md)
│   ├── Complexity/         # CyclomaticComplexity, CognitiveComplexity, NpathComplexity
│   ├── Size/               # LocCollector, ClassCountCollector
│   ├── Coupling/           # CouplingCollector, AbstractnessCollector, DistanceCollector
│   ├── Structure/          # TccLcc, Rfc, Lcom, Noc, InheritanceDepth, MethodCount
│   ├── Halstead/           # HalsteadCollector
│   └── Maintainability/    # MaintainabilityIndexCollector
│
├── Rules/                  # Правила анализа (README.md)
│   ├── Complexity/         # ComplexityRule, CognitiveComplexityRule, NpathComplexityRule
│   ├── Size/               # SizeRule, PropertyCountRule
│   ├── Architecture/       # CircularDependencyRule
│   ├── Coupling/           # CouplingRule, DistanceRule
│   ├── Structure/          # LcomRule, NocRule, WmcRule, InheritanceRule
│   ├── Maintainability/    # MaintainabilityRule
│   └── Module/             # [PLANNED]
│
├── Baseline/               # Baseline Support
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
├── Analysis/               # Оркестрация (README.md)
│   ├── Pipeline/           # AnalysisPipeline, AnalysisResult
│   ├── Discovery/          # FileDiscoveryInterface
│   ├── Collection/         # Фаза сбора данных
│   │   ├── FileProcessor, CollectionOrchestrator
│   │   ├── Metric/         # CompositeCollector, GlobalCollectorSorter
│   │   ├── Dependency/     # DependencyGraph, DependencyCollector, CircularDependencyDetector
│   │   │   └── Export/     # DotExporter для визуализации графа
│   │   └── Strategy/       # ExecutionStrategy (Sequential, AmphpParallel), Serializer
│   ├── Aggregation/        # MetricAggregator, GlobalCollectorRunner
│   ├── RuleExecution/      # RuleExecutor
│   ├── Repository/         # InMemoryMetricRepository
│   └── Namespace_/         # PSR-4, Tokenizer детекторы
│
├── Reporting/              # Вывод (README.md)
│   └── Formatter/          # Text, JSON, Checkstyle, SARIF, GitLabCodeQuality
│
├── Configuration/          # Конфигурация (README.md)
│   └── Loader/             # YamlConfigLoader
│
└── Infrastructure/         # CLI, DI, кеш (README.md)
    ├── Ast/                # PhpFileParser, CachedFileParser, FileParserFactory
    ├── Cache/              # FileCache, CacheKeyGenerator
    ├── Collector/          # CachedCollector
    ├── Storage/            # SqliteStorage, InMemoryStorage, StorageFactory
    ├── Git/                # GitClient, GitScopeParser, GitFileDiscovery
    ├── Logging/            # ConsoleLogger, FileLogger, LoggerFactory
    ├── Rule/               # RuleRegistry
    ├── Profiler/           # ProfilerInterface, Profiler, NullProfiler, Span, Export
    ├── DependencyInjection/
    └── Console/            # AnalyzeCommand, BaselineCleanupCommand, Hook commands
        ├── Command/        # Команды CLI
        └── Progress/       # ConsoleProgressBar, ProgressReporterHolder
```

---

## Ключевые возможности

### Метрики и правила
- **Complexity**: Cyclomatic (CCN), Cognitive Complexity, NPATH Complexity
- **Maintainability**: Halstead, Maintainability Index
- **Coupling**: RFC (Response for Class), Distance from Main Sequence, Instability, Abstractness
- **Cohesion**: TCC/LCC (Tight/Loose Class Cohesion), LCOM4, WMC (Weighted Methods per Class)
- **Size**: LOC, Class Count, Namespace Size, Property Count, Method Count
- **Structure**: DIT (Depth of Inheritance Tree), NOC (Number of Children)
- **Architecture**: Circular Dependency Detection, Dependency Graph Export (DOT)

### Инфраструктура
- **Parallel Processing**: Multi-worker обработка файлов через amphp/parallel
- **Profiler**: Внутренний span-based профайлер для диагностики производительности
- **Serialization**: Автоматический выбор лучшего сериализатора (igbinary/PHP serialize)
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

### 7. Symfony DI: автоматическая регистрация сервисов

Коллекторы, форматтеры и configuration stages регистрируются **автоматически** через `PhpFileLoader::registerClasses()`.
Используются стандартные практики Symfony: **autowiring** и **autoconfiguration**.

**Как это работает:**
1. `registerForAutoconfiguration()` определяет теги для интерфейсов
2. `registerClasses()` сканирует директории и регистрирует найденные классы
3. Prototype с `setAutoconfigured(true)->setAutowired(true)`:
   - **Autoconfigured** — автоматическое тегирование реализаций интерфейсов
   - **Autowired** — автоматическое разрешение зависимостей через type hints
4. CompilerPass'ы собирают сервисы по тегам

**Добавление нового коллектора:**
1. Создай класс в `src/Metrics/{Category}/` (например, `src/Metrics/Complexity/`)
2. Реализуй `MetricCollectorInterface` (или `DerivedCollectorInterface`, `GlobalContextCollectorInterface`)
3. Класс будет зарегистрирован **автоматически** — НЕ нужно менять `ContainerFactory`

**Добавление нового форматтера:**
1. Создай класс `*Formatter.php` в `src/Reporting/Formatter/`
2. Реализуй `FormatterInterface`
3. Класс будет зарегистрирован **автоматически**

**Добавление нового configuration stage:**
1. Создай класс в `src/Configuration/Pipeline/Stage/`
2. Реализуй `ConfigurationStageInterface`
3. Класс будет зарегистрирован **автоматически** и добавлен в `ConfigurationPipeline`

**Добавление нового правила:**
1. Создай класс `*Rule.php` в `src/Rules/{Category}/` (например, `src/Rules/Complexity/`)
2. Реализуй `RuleInterface` (или расширь `AbstractRule`)
3. Добавь константу `NAME` со slug'ом правила (например, `'complexity'`)
4. Добавь статический метод `getOptionsClass()` возвращающий класс Options
5. Создай класс Options в том же каталоге, реализующий `RuleOptionsInterface`
6. Класс будет зарегистрирован **автоматически** — НЕ нужно менять `ContainerFactory`

**Как работает регистрация правил:**
1. `registerClasses()` сканирует `src/Rules/**/*Rule.php`
2. `registerForAutoconfiguration(RuleInterface::class)` добавляет тег `aimd.rule`
3. `RuleOptionsCompilerPass` автоматически регистрирует Options через `RuleOptionsFactory::create()`
4. `RuleCompilerPass` собирает все правила в `RuleExecutor`

**Важно:** Правила НЕ используют autowiring для конструктора (из-за `RuleOptionsInterface`). Аргумент `$options` инъектируется через `RuleOptionsCompilerPass`.

**Важно:** Коллекторы должны размещаться в подкаталогах `src/Metrics/{Category}/`, файлы в корне `src/Metrics/` (кроме базовых классов) игнорируются.

**Exclude-паттерны (не регистрируются как сервисы):**
- `Abstract*.php` — абстрактные классы
- `*Interface.php` — интерфейсы
- `*Visitor.php` — AST-визиторы
- `*ClassData.php`, `*Metrics.php`, `*Calculator.php` — вспомогательные VO

**CompilerPass'ы собирают сервисы по тегам:**
- `CollectorCompilerPass` → `CompositeCollector`
- `GlobalCollectorCompilerPass` → `GlobalCollectorRunner`
- `RuleOptionsCompilerPass` → регистрирует Options для правил
- `RuleCompilerPass` → `RuleExecutor::$rules`
- `RuleRegistryCompilerPass` → `RuleRegistry::$ruleClasses`
- `FormatterCompilerPass` → `FormatterRegistry`
- `ConfigurationStageCompilerPass` → `ConfigurationPipeline`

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
3. NpathComplexityCollector + Visitor
4. ClassCountCollector + Visitor
5. LocCollector + Visitor
6. HalsteadCollector + Visitor (volume, difficulty, effort)
7. MaintainabilityIndexCollector (MI = 171 - 5.2*ln(HV) - 0.23*CCN - 16.2*ln(LOC))
8. RfcCollector (Response for Class)
9. TccLccCollector (Tight/Loose Class Cohesion)
10. LcomCollector (LCOM4)
11. NocCollector (Number of Children)
12. InheritanceDepthCollector (DIT)
13. MethodCountCollector
14. CouplingCollector (Ca, Ce, Instability)
15. AbstractnessCollector
16. DistanceCollector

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
2. CognitiveComplexityRule (hierarchical: method + class) — когнитивная сложность
3. NpathComplexityRule (hierarchical: method + class) — NPATH сложность
4. SizeRule (hierarchical: class + namespace) — размер классов/пространств имен
5. PropertyCountRule — количество свойств класса
6. MaintainabilityRule — индекс поддерживаемости
7. LcomRule — связность класса (LCOM4)
8. WmcRule — взвешенное количество методов
9. NocRule — количество наследников класса
10. InheritanceRule — глубина дерева наследования (DIT)
11. CouplingRule (hierarchical: class + namespace) — связанность (instability)
12. DistanceRule — нормализованное расстояние от главной последовательности
13. CircularDependencyRule — циклические зависимости между классами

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
| amphp/parallel | ^2.0 | Параллельная обработка файлов |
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

# Профилирование производительности
bin/aimd analyze src/ --profile              # Выводит summary в stderr
bin/aimd analyze src/ --profile=profile.json # Экспортирует в JSON
bin/aimd analyze src/ --profile=trace.json --profile-format=chrome  # Chrome Tracing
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

### Graph Export Commands

```bash
# Экспорт графа зависимостей в DOT формат
bin/aimd graph:export src/ --output=graph.dot

# Фильтрация по namespace
bin/aimd graph:export src/ --namespace=App\\Service

# Генерация PNG через Graphviz
dot -Tpng graph.dot -o graph.png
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

# Фильтрация ложных срабатываний (RFC-008)
bin/aimd analyze src/ --lcom-exclude-readonly=false   # включить readonly классы в LCOM
bin/aimd analyze src/ --lcom-min-methods=5            # минимум 5 методов для LCOM
bin/aimd analyze src/ --property-exclude-readonly=false
bin/aimd analyze src/ --property-exclude-promoted-only=false
bin/aimd analyze src/ --wmc-exclude-data-classes=true # исключить data classes из WMC
bin/aimd analyze src/ --mi-exclude-tests=false        # включить тесты в MI
bin/aimd analyze src/ --mi-min-loc=15                 # минимум 15 LOC для MI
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

### Документация компонентов (в src/)
- [src/Core/README.md](src/Core/README.md) — контракты и примитивы
- [src/Metrics/README.md](src/Metrics/README.md) — коллекторы метрик
- [src/Rules/README.md](src/Rules/README.md) — правила анализа
- [src/Analysis/README.md](src/Analysis/README.md) — оркестрация
- [src/Reporting/README.md](src/Reporting/README.md) — форматирование
- [src/Configuration/README.md](src/Configuration/README.md) — конфигурация
- [src/Infrastructure/README.md](src/Infrastructure/README.md) — CLI, DI, кеширование

### Общая документация (в docs/)
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — общая архитектура
- [docs/QUICK_START.md](docs/QUICK_START.md) — быстрый старт
- [docs/GITHUB_ACTION.md](docs/GITHUB_ACTION.md) — GitHub Action интеграция
