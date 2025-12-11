# Infrastructure — CLI, DI, парсер и кеширование

## Обзор

Infrastructure содержит внешние адаптеры и точки входа:
- **Console**: CLI приложение на Symfony Console с progress reporting
- **DependencyInjection**: Единый Symfony DI контейнер с lazy-сервисами
- **Ast**: Реализация парсера PHP с фабрикой
- **Cache**: Кеширование AST ([подробнее](Cache/README.md))
- **Storage**: SQLite хранилище метрик для больших проектов ([подробнее](Storage/README.md))
- **Git**: Интеграция с git для анализа staged/changed файлов ([подробнее](Git/README.md))
- **Logging**: PSR-3 логирование ([подробнее](Logging/README.md))
- **Profiler**: Span-based профайлер производительности ([подробнее](Profiler/README.md))

## Структура

```
Infrastructure/
├── Ast/
│   ├── PhpFileParser.php            # Базовая реализация
│   ├── CachedFileParser.php         # Decorator с кешированием
│   └── FileParserFactory.php        # Фабрика с учётом конфига
├── Cache/                            # → См. Cache/README.md
│   ├── CacheInterface.php
│   ├── FileCache.php
│   ├── CacheFactory.php
│   └── CacheKeyGenerator.php
├── Storage/                          # → См. Storage/README.md
│   ├── StorageInterface.php
│   ├── SqliteStorage.php
│   ├── InMemoryStorage.php
│   ├── StorageFactory.php
│   ├── ChangeDetector.php
│   └── FileRecord.php
├── Collector/
│   └── CachedCollector.php          # Decorator с кешированием метрик
├── Git/                              # → См. Git/README.md
│   ├── GitClient.php
│   ├── GitScopeParser.php
│   ├── GitScope.php
│   ├── ChangedFile.php
│   ├── ChangeStatus.php
│   ├── GitFileDiscovery.php
│   └── GitScopeFilter.php
├── Logging/                          # → См. Logging/README.md
│   ├── LoggerFactory.php
│   ├── LoggerHolder.php
│   ├── DelegatingLogger.php
│   ├── ConsoleLogger.php
│   └── FileLogger.php
├── Profiler/                         # → См. Profiler/README.md
│   ├── ProfilerInterface.php
│   ├── Profiler.php
│   ├── NullProfiler.php
│   ├── Span.php
│   └── Export/
├── DependencyInjection/
│   ├── ContainerFactory.php
│   └── CompilerPass/
│       ├── CollectorCompilerPass.php
│       ├── GlobalCollectorCompilerPass.php
│       ├── RuleCompilerPass.php
│       ├── RuleRegistryCompilerPass.php
│       ├── RuleOptionsCompilerPass.php
│       ├── FormatterCompilerPass.php
│       └── ConfigurationStageCompilerPass.php
├── Rule/
│   ├── RuleRegistryInterface.php
│   ├── RuleRegistry.php
│   └── Exception/
│       └── ConflictingCliAliasException.php
└── Console/                          # → См. Console/README.md
    ├── Application.php
    ├── CliOptionsParser.php
    ├── Progress/
    │   ├── ConsoleProgressBar.php
    │   ├── ProgressReporterHolder.php
    │   └── DelegatingProgressReporter.php
    └── Command/
        ├── AnalyzeCommand.php
        ├── BaselineCleanupCommand.php
        ├── GraphExportCommand.php
        ├── HookInstallCommand.php
        ├── HookStatusCommand.php
        └── HookUninstallCommand.php
```

---

## Dependency Injection

### Архитектура

```
ContainerFactory.create()
        ↓
   Единый контейнер с:
   - Lazy Rules (создаются при первом использовании)
   - Mutable providers (ConfigurationProvider, RuleOptionsFactory)
   - CacheFactory для lazy-создания кеша
        ↓
   AnalyzeCommand получает все зависимости через конструктор
        ↓
   В execute():
   1. Парсинг CLI → config + ruleOptions
   2. ConfigurationProvider.setConfiguration(config)
   3. RuleOptionsFactory.setCliOptions(...)
   4. Analyzer.analyze() → Rules создаются с правильными опциями
```

### ContainerFactory

Создаёт единый Symfony DI ContainerBuilder без параметров.

**Метод:**
- `create(): ContainerBuilder` — возвращает скомпилированный контейнер

**Runtime-конфигурация:**
Конфигурация устанавливается через mutable-сервисы ПОСЛЕ создания контейнера:
- `ConfigurationProviderInterface::setConfiguration()` — основная конфигурация
- `RuleOptionsFactory::setCliOptions()` — опции правил из CLI

**Теги:**
- `aimd.collector` — коллекторы метрик
- `aimd.global_collector` — global context коллекторы
- `aimd.rule` — правила анализа (lazy)
- `aimd.formatter` — форматтеры вывода
- `aimd.configuration_stage` — этапы конфигурационного pipeline

### Lazy Services

Правила и их Options делаются lazy через `->setLazy(true)`:
- Правила не создаются при компиляции контейнера
- Правила создаются при первом использовании в RuleExecutor
- К этому моменту RuleOptionsFactory уже настроен с CLI опциями

### CompilerPass

**CollectorCompilerPass:**
- Собирает сервисы с тегом `aimd.collector`
- Инжектит в `CompositeCollector`

**GlobalCollectorCompilerPass:**
- Собирает сервисы с тегом `aimd.global_collector`
- Инжектит в `GlobalCollectorRunner`

**RuleOptionsCompilerPass:**
- Регистрирует Options для каждого правила через `RuleOptionsFactory::create()`
- Инжектирует Options в конструктор правила

**RuleCompilerPass:**
- Собирает сервисы с тегом `aimd.rule`
- Инжектит в `RuleExecutor`

**RuleRegistryCompilerPass:**
- Собирает классы правил (не экземпляры)
- Инжектит в `RuleRegistry` для CLI option discovery

**FormatterCompilerPass:**
- Собирает сервисы с тегом `aimd.formatter`
- Регистрирует в `FormatterRegistry`

**ConfigurationStageCompilerPass:**
- Собирает сервисы с тегом `aimd.configuration_stage`
- Инжектит в `ConfigurationPipeline` в порядке приоритета

---

## Парсер PHP

### PhpFileParser

Реализация `FileParserInterface` через nikic/php-parser.

**Поведение:**
- Создаёт Parser через `ParserFactory::createForNewestSupportedVersion()`
- Выбрасывает `ParseException` при ошибках

### CachedFileParser (Decorator)

Decorator для `FileParserInterface`.

**Зависимости:**
- `FileParserInterface $inner`
- `CacheInterface $cache`
- `CacheKeyGenerator $keyGenerator`

**Алгоритм parse():**
1. Генерация ключа
2. Cache hit → возврат из кеша
3. Cache miss → парсинг через `$inner`, сохранение

### FileParserFactory

Фабрика с учётом runtime-конфигурации.

**Зависимости:**
- `PhpFileParser $parser`
- `CacheInterface $cache`
- `CacheKeyGenerator $keyGenerator`
- `ConfigurationProviderInterface $configurationProvider`

**Метод:**
- `create(): FileParserInterface` — возвращает `CachedFileParser` или `PhpFileParser` в зависимости от `config.cacheEnabled`

---

## Точка входа

### bin/aimd

**Алгоритм:**
1. Поиск autoloader
2. Создание единого DI контейнера через `ContainerFactory::create()`
3. Получение `AnalyzeCommand` из контейнера (все зависимости инжектированы)
4. Запуск Application

**Runtime-конфигурация:**
- CLI опции парсятся в `AnalyzeCommand::execute()`
- ConfigurationProvider и RuleOptionsFactory настраиваются перед анализом
- Lazy-правила создаются с правильными опциями

---

## Детальная документация

- [Cache/README.md](Cache/README.md) — Кеширование AST
- [Storage/README.md](Storage/README.md) — SQLite хранилище метрик
- [Git/README.md](Git/README.md) — Git интеграция
- [Logging/README.md](Logging/README.md) — PSR-3 логирование
- [Console/README.md](Console/README.md) — CLI команды и опции
- [Profiler/README.md](Profiler/README.md) — Span-based профайлер

---

## Definition of Done

### Core Infrastructure
- ✅ `bin/aimd analyze src/` работает
- ✅ Единый DI контейнер собирает все зависимости
- ✅ Lazy Rules создаются с правильными runtime-опциями
- ✅ FileParserFactory возвращает нужную реализацию
- ✅ Все CLI опции работают (включая алиасы --cc-warning, --cc-error)
- ✅ Exit codes корректные
- ✅ Нет ServiceLocator (все зависимости через конструктор)
