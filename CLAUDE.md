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

## Основные команды

```bash
# Валидация проекта
composer check          # tests + phpstan + deptrac
composer test           # PHPUnit
composer phpstan        # PHPStan level 8

# Базовый анализ
bin/aimd analyze src/
bin/aimd analyze src/ --format=json --workers=0

# Git integration
bin/aimd analyze src/ --staged
bin/aimd analyze src/ --diff=main

# Baseline
bin/aimd analyze src/ --baseline=baseline.json
bin/aimd analyze src/ --generate-baseline=baseline.json

# Hooks
bin/aimd hook:install
bin/aimd hook:status

# Полный список опций
bin/aimd analyze --help
```

---

## Рабочий процесс

**Перед реализацией:** прочитай README.md в соответствующем каталоге `src/`

**Порядок работы:**
1. Реализуй контракт (интерфейс)
2. Напиши unit-тесты
3. `composer check` — валидация
4. Коммит

**Формат коммитов:** `<тип>: краткое описание` (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`)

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
