# Infrastructure — CLI, DI, парсер и кеширование

## Обзор

Infrastructure содержит внешние адаптеры и точки входа:
- **Console**: CLI приложение на Symfony Console с progress reporting
- **DependencyInjection**: Единый Symfony DI контейнер с lazy-сервисами
- **Ast**: Реализация парсера PHP с фабрикой
- **Cache**: Кеширование AST
- **Storage**: SQLite хранилище метрик для больших проектов и metrics cache
- **Git**: Интеграция с git для анализа staged/changed файлов
- **Logging**: PSR-3 логирование для отладки и мониторинга

## Структура

```
Infrastructure/
├── Ast/
│   ├── PhpFileParser.php            # Базовая реализация
│   ├── CachedFileParser.php         # Decorator с кешированием
│   └── FileParserFactory.php        # Фабрика с учётом конфига
├── Cache/
│   ├── CacheInterface.php           # Контракт кеша
│   ├── FileCache.php                # Файловый кеш
│   ├── CacheFactory.php             # Lazy-создание кеша
│   └── CacheKeyGenerator.php        # Генератор ключей
├── Storage/
│   ├── StorageInterface.php         # Контракт хранилища метрик
│   ├── SqliteStorage.php            # SQLite реализация
│   ├── InMemoryStorage.php          # In-memory для малых проектов
│   ├── StorageFactory.php           # Auto-detection
│   ├── ChangeDetector.php           # Определение изменений файла
│   └── FileRecord.php               # Value object для записи файла
├── Collector/
│   └── CachedCollector.php          # Decorator с кешированием метрик
├── Git/
│   ├── GitClient.php                # Обёртка над git commands
│   ├── GitScopeParser.php           # Парсинг git:staged, git:main..HEAD
│   ├── GitScope.php                 # Value object для git scope
│   ├── ChangedFile.php              # Value object
│   ├── ChangeStatus.php             # Enum (Added/Modified/Deleted/Renamed)
│   ├── GitFileDiscovery.php         # FileDiscovery на основе git
│   └── GitScopeFilter.php           # Фильтр violations по git scope
├── Logging/
│   ├── LoggerFactory.php            # Создание логгеров
│   ├── LoggerHolder.php             # Holder для lazy-логгера
│   ├── DelegatingLogger.php         # Делегирующий логгер
│   ├── ConsoleLogger.php            # PSR-3 вывод в консоль
│   └── FileLogger.php               # PSR-3 вывод в файл
├── DependencyInjection/
│   ├── ContainerFactory.php         # Единая фабрика контейнера
│   └── CompilerPass/
│       ├── CollectorCompilerPass.php        # Сбор коллекторов
│       ├── GlobalCollectorCompilerPass.php  # Сбор GlobalContextCollectors
│       ├── RuleCompilerPass.php             # Сбор правил в RuleExecutor
│       ├── RuleRegistryCompilerPass.php     # Сбор классов правил
│       └── FormatterCompilerPass.php        # Сбор форматтеров
├── Rule/
│   ├── RuleRegistryInterface.php    # Контракт реестра правил
│   ├── RuleRegistry.php             # Реестр классов правил
│   └── Exception/
│       └── ConflictingCliAliasException.php
└── Console/
    ├── Application.php              # Symfony Console Application
    ├── CliOptionsParser.php         # Парсинг CLI опций
    ├── Progress/
    │   ├── ConsoleProgressBar.php       # Symfony ProgressBar wrapper
    │   ├── ProgressReporterHolder.php   # Holder для lazy-progress
    │   └── DelegatingProgressReporter.php # Делегирующий reporter
    └── Command/
        ├── AnalyzeCommand.php           # Команда analyze
        ├── BaselineCleanupCommand.php   # Команда baseline:cleanup
        ├── GraphExportCommand.php       # Команда graph:export
        ├── HookInstallCommand.php       # Команда hook:install
        ├── HookStatusCommand.php        # Команда hook:status
        └── HookUninstallCommand.php     # Команда hook:uninstall
```

---

## Dependency Injection

### Архитектура (после рефакторинга)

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
- `aimd.rule` — правила анализа (lazy)
- `aimd.formatter` — форматтеры вывода

### Lazy Services

Правила и их Options делаются lazy через `->setLazy(true)`:
- Правила не создаются при компиляции контейнера
- Правила создаются при первом использовании в RuleExecutor
- К этому моменту RuleOptionsFactory уже настроен с CLI опциями

### CompilerPass

**CollectorCompilerPass:**
- Собирает сервисы с тегом `aimd.collector`
- Инжектит в `CompositeCollector`

**RuleCompilerPass:**
- Собирает сервисы с тегом `aimd.rule`
- Инжектит в `RuleExecutor`

**RuleRegistryCompilerPass:**
- Собирает классы правил (не экземпляры)
- Инжектит в `RuleRegistry` для CLI option discovery

**FormatterCompilerPass:**
- Собирает сервисы с тегом `aimd.formatter`
- Регистрирует в `FormatterRegistry`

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

## Кеширование AST

### Обзор

Парсинг PHP в AST — самая дорогая операция. Кеширование позволяет избежать повторного парсинга неизменённых файлов.

### Уровни кеширования

| Уровень | Что кешируем | Ключ зависит от | Когда инвалидируется |
|---------|--------------|-----------------|---------------------|
| **AST** | Результат парсинга | file + mtime + size + php-parser version | Изменение файла, обновление php-parser |
| **Metrics** | MetricBag файла | AST key + коллекторы | Изменение файла, обновление aimd |

**Приоритет:** AST-кеширование первично (80%+ времени). Кеширование MetricBag — дополнительная оптимизация для incremental runs.

### CacheInterface

**Методы:**
- `get(string $key): mixed` — null если не найден
- `set(string $key, mixed $value): void`
- `has(string $key): bool`
- `delete(string $key): void`
- `clear(): void`

### CacheKeyGenerator

Генерирует ключ кеша для файла.

**Методы:**
- `generate(SplFileInfo $file): string`
- `getCacheVersion(): string`

**Компоненты ключа:**

| Компонент | Назначение |
|-----------|------------|
| `realpath` | Абсолютный путь к файлу |
| `mtime` | Время модификации |
| `size` | Размер файла |
| `cacheVersion` | Версия php-parser (для AST) |

**Хеширование:** `xxh128` (быстрый некриптографический хеш)

**Важно:** Для AST-кеша версия aimd **не включается** в ключ — AST не зависит от версии инструмента.

### FileCache

Файловая реализация `CacheInterface`.

**Конструктор:** `__construct(string $directory)`

**Особенности:**
- **Sharding:** первые 2 символа ключа как поддиректория
- **Атомарная запись:** временный файл + rename (POSIX atomic)
- **Сериализация:** igbinary (если доступен) или стандартный serialize

**Атомарная запись (важно для параллелизации):**
```php
public function set(string $key, mixed $value): void
{
    $path = $this->getPath($key);
    $tmp = $path . '.tmp.' . getmypid();

    file_put_contents($tmp, serialize($value));
    rename($tmp, $path); // atomic на POSIX
}
```

Это предотвращает race conditions при параллельной записи из разных workers.

**Структура хранилища:**
```
.aimd-cache/
├── ab/
│   └── cdef1234567890abcdef.cache
├── 12/
│   └── 34567890abcdef1234.cache
└── ...
```

### CacheFactory

Lazy-создание кеша на основе runtime-конфигурации.

**Метод:**
- `create(): CacheInterface` — создаёт FileCache с путём из ConfigurationProvider

**Особенности:**
- Кеш создаётся при первом обращении
- Использует cacheDir из текущей конфигурации

### Стратегия инвалидации

#### Автоматическая инвалидация

| Событие | Результат |
|---------|-----------|
| Изменение файла | Новый mtime/size → новый ключ → cache miss |
| Обновление php-parser | Новый cacheVersion → все ключи новые |
| Обновление PHP | Новый cacheVersion |

#### Ручная инвалидация

- `--clear-cache` — полная очистка директории кеша

#### Orphan записи

При удалении/перемещении файла старые записи остаются в кеше, но не используются.

**Стратегии очистки:**
1. `--clear-cache` — удаляет всё
2. GC команда — удаление orphans
3. TTL — автоматическое удаление старых записей

### Производительность кеша

#### Ожидаемые результаты

| Сценарий | Время относительно cold cache |
|----------|-------------------------------|
| Cold cache | 100% |
| Warm cache | 10-20% |

#### Рекомендации

1. **CI/CD:** Кешировать `.aimd-cache` между builds
2. **Git:** Добавить `.aimd-cache/` в `.gitignore`
3. **Большие изменения:** Использовать `--clear-cache` после рефакторинга

### Кеширование метрик

При добавлении кеша метрик:

**Ключ кеша:**
```
hash(AST_key + collectors_version)
```

**collectors_version** включает:
- Версию aimd
- Хеш списка активных коллекторов

**Важно:** Violations **не кешируем** — зависят от конфигурации порогов.

---

## Git Integration

### Обзор

Git интеграция позволяет гибко управлять scope анализа и отчётности:

1. **--analyze** — какие файлы анализировать (парсинг, метрики)
2. **--report** — какие violations показывать в отчёте

### Use Cases

| Сценарий | --analyze | --report | Aggregated |
|----------|-----------|----------|------------|
| Полный анализ | (весь проект) | (весь проект) | ✅ |
| Быстрый pre-commit | git:staged | (implicit) | ❌ |
| PR review (быстро) | git:main..HEAD | (implicit) | ❌ |
| PR review (полно) | (весь проект) | git:main..HEAD | ✅ |

### GitClient

Обёртка над git commands для получения списка изменённых файлов.

**Методы:**
- `isRepository(): bool` — проверка, является ли директория git-репозиторием
- `getRoot(): string` — получение корня репозитория
- `getChangedFiles(string $scope): array` — получение списка изменённых файлов по scope

**Поддерживаемые scope:**
- `staged` — файлы в staging area
- `HEAD` — uncommitted changes (working tree vs HEAD)
- `main..HEAD` — two-dot syntax (изменения в текущей ветке)
- `main...HEAD` — three-dot syntax (изменения с момента merge-base)
- `HEAD~3` — последние N коммитов

### GitScopeParser

Парсит строки формата `git:staged`, `git:main..HEAD` в объект `GitScope`.

**Методы:**
- `parse(string $scope): ?GitScope` — парсинг scope строки
- `isValid(string $scope): bool` — проверка валидности scope

### GitFileDiscovery

Реализация `FileDiscoveryInterface` для `--analyze=git:...`.

**Поведение:**
- Получает список изменённых файлов через `GitClient`
- Фильтрует только PHP файлы (*.php)
- Исключает удалённые файлы
- Проверяет, что файлы входят в указанные paths

### GitScopeFilter

Реализация `ViolationFilterInterface` для `--report=git:...`.

**Поведение:**
- Фильтрует violations, показывая только те, что относятся к изменённым файлам
- По умолчанию включает parent namespace violations (если класс изменён, показывает и namespace violations)
- Режим `--report-strict` отключает показ parent namespace violations

### CLI Options (Git)

| Опция | Описание |
|-------|----------|
| `--analyze=<scope>` | Какие файлы анализировать (git:staged, git:main..HEAD) |
| `--report=<scope>` | Какие violations показывать в отчёте |
| `--staged` | Алиас для --analyze=git:staged |
| `--diff=<ref>` | Алиас для --report=git:<ref>..HEAD |
| `--report-strict` | Показывать только violations точно в изменённых файлах |

### Примеры использования (Git)

```bash
# Pre-commit: только staged файлы
bin/aimd analyze src/ --staged

# PR review: полный анализ, отчёт только по изменениям
bin/aimd analyze src/ --diff=main

# Быстрый PR: анализ только изменённых файлов
bin/aimd analyze src/ --analyze=git:main..HEAD

# Строгий режим: только violations в изменённых файлах
bin/aimd analyze src/ --diff=main --report-strict

# Комбинация с baseline
bin/aimd analyze src/ --diff=main --baseline=baseline.json
```

### Pre-commit Hook Integration

```bash
#!/bin/bash
# .git/hooks/pre-commit

bin/aimd analyze --staged --format=text

if [ $? -ne 0 ]; then
    echo "AI Mess Detector found issues in staged files"
    exit 1
fi
```

---

## PSR-3 Logging

### Обзор

Интеграция PSR-3 логгера для отладки, мониторинга и логирования parse errors.

**Log Levels:**

| Level | Использование |
|-------|---------------|
| DEBUG | Детали парсинга каждого файла |
| INFO | Прогресс анализа (N files processed) |
| WARNING | Parse errors, deprecated features |
| ERROR | Critical failures |

### ConsoleLogger

Реализация PSR-3 `LoggerInterface` с выводом в Symfony Console Output.

**Особенности:**
- Форматирование с timestamp и level
- Цветной вывод для разных уровней (error/warning/info)
- Фильтрация по минимальному уровню
- DEBUG сообщения только с `-v` флагом

**Формат вывода:**
```
[10:15:30] [INFO] Starting analysis
[10:15:31] [WARNING] Failed to parse file {"file":"src/Legacy.php","error":"Syntax error"}
[10:15:45] [INFO] Analysis complete {"violations":23}
```

### FileLogger

Реализация PSR-3 `LoggerInterface` с выводом в файл в формате JSON Lines.

**Особенности:**
- Каждая запись — отдельная строка JSON
- Автоматическое создание директорий
- Запись всех уровней (включая DEBUG)

**Формат вывода:**
```json
{"timestamp":"2025-12-07T10:15:30+00:00","level":"info","message":"Starting analysis","context":{"paths":["src/"]}}
{"timestamp":"2025-12-07T10:15:30+00:00","level":"debug","message":"Parsing file","context":{"file":"src/Foo.php"}}
```

### LoggerFactory

Создаёт appropriate logger на основе CLI опций.

**Логика:**
- Console logger создаётся при `-v` флаге
- File logger создаётся при `--log-file`
- Возвращает composite logger если оба активны
- Возвращает `NullLogger` по умолчанию

### Интеграция логгера

Logger передаётся в:
- `Analyzer` — логирование прогресса и ошибок
- `PhpFileParser` — логирование parse errors

**Parse errors:**
- Логируются с уровнем WARNING
- Анализ продолжается для остальных файлов
- Итоговая статистика показывает количество ошибок

### CLI Options (Logging)

| Опция | Описание |
|-------|----------|
| `--log-file=<path>` | Путь к лог-файлу (JSON Lines) |
| `--log-level=<level>` | Минимальный уровень логирования (debug/info/warning/error) |
| `-v` | Включить INFO логи в консоль |
| `-vvv` | Включить DEBUG логи в консоль |

### Примеры использования (Logging)

```bash
# Verbose console output
bin/aimd analyze src/ -v

# Very verbose (debug level)
bin/aimd analyze src/ -vvv

# Log to file
bin/aimd analyze src/ --log-file=/tmp/aimd.log

# Set log level
bin/aimd analyze src/ --log-level=debug --log-file=/tmp/aimd.log
```

---

## SQLite Storage

### Обзор

Единая архитектура хранения метрик на базе SQLite, решающая две задачи:

1. **Metrics Cache** — избежание повторного анализа неизменённых файлов
2. **Memory Efficiency** — экономия памяти для больших проектов (10K+ файлов)

**Сценарии ускорения:**

| Сценарий | Без кеша | С кешом | Ускорение |
|----------|----------|---------|-----------|
| 1000 файлов, 0 изменено | 30s | 0.5s | 60x |
| 1000 файлов, 1 изменён | 30s | 0.8s | 37x |
| 10000 файлов, InMemory | OOM | 10s | — |

### Архитектурное решение

**Разделение хранилищ:**

| Данные | Хранилище | Причина |
|--------|-----------|---------|
| AST | File-based | Большие объекты, быстрая PHP сериализация |
| Метрики | SQLite | Много мелких записей, нужны запросы |
| Зависимости | SQLite | Граф, нужны JOIN'ы |
| Aggregated | SQLite | Нужны GROUP BY |

```
.aimd-cache/
├── ast/
│   ├── a1b2c3.php      # Сериализованные AST
│   └── d4e5f6.php
└── metrics.db          # SQLite база
```

### StorageInterface

Абстракция над хранилищем метрик.

**Основные операции:**
- `getFile(string $path): ?FileRecord` — получение информации о файле
- `storeFile(FileRecord $record): int` — сохранение файла
- `hasFileChanged(string $path, string $contentHash): bool` — проверка изменений
- `getMetrics(SymbolPath $path): ?array` — получение метрик по symbol path
- `storeMetrics(SymbolPath $path, array $metrics): void` — сохранение метрик
- `allMetrics(SymbolType $type): iterable` — получение всех метрик типа (Generator)

**Транзакции:**
- `beginTransaction(): void`
- `commit(): void`
- `rollback(): void`

### SqliteStorage

Реализация `StorageInterface` на базе SQLite.

**Database Schema:**

```sql
-- Информация о файлах
CREATE TABLE files (
    id INTEGER PRIMARY KEY,
    path TEXT UNIQUE NOT NULL,
    content_hash TEXT NOT NULL,
    mtime INTEGER NOT NULL,
    size INTEGER NOT NULL,
    namespace TEXT,
    collected_at INTEGER NOT NULL
);

-- Метрики на уровне файла/класса/метода
CREATE TABLE file_metrics (...);
CREATE TABLE class_metrics (...);
CREATE TABLE method_metrics (...);

-- Агрегированные метрики
CREATE TABLE aggregated_metrics (...);
```

**Оптимизации:**
- WAL mode для concurrent reads
- 64MB cache size
- Memory-mapped I/O (256MB)
- Prepared statements для всех запросов

### InMemoryStorage

Реализация `StorageInterface` в памяти для малых проектов (<1000 файлов).

**Использование:**
- Простая реализация на PHP массивах
- Используется по умолчанию для малых проектов
- Нет персистентности

### StorageFactory

Автоматический выбор хранилища на основе размера проекта.

**Логика:**
- Explicit config (`storage: sqlite` или `storage: memory`)
- Auto-detect: SQLite для проектов > 1000 файлов
- InMemory для малых проектов по умолчанию

### ChangeDetector

Определение изменений файлов для cache invalidation.

**Методы:**
- `getContentHash(SplFileInfo $file): string` — hash содержимого (xxh3)
- `quickCheck(SplFileInfo $file, int $cachedMtime, int $cachedSize): bool` — быстрая проверка по mtime+size

**Cache Invalidation Rules:**
- File changed (content_hash) → Invalidate file + children
- File deleted → CASCADE removes all metrics
- Config changed → НЕ инвалидирует metrics cache (метрики не зависят от config)
- AIMD version changed → Full cache clear

### Интеграция Storage

`CachedCollector` оборачивает `CompositeCollector`:

```php
public function collect(SplFileInfo $file, array $ast): MetricBag
{
    // Cache hit?
    if (!$this->storage->hasFileChanged($path, $contentHash)) {
        $cached = $this->storage->getMetrics(SymbolPath::forFile($path));
        if ($cached !== null) {
            return MetricBag::fromArray($cached);
        }
    }

    // Cache miss — collect fresh
    $metrics = $this->inner->collect($file, $ast);

    // Store in cache
    $this->storage->storeMetrics(...);

    return $metrics;
}
```

### CLI Options (Storage)

| Опция | Описание |
|-------|----------|
| `--storage=<type>` | Тип хранилища (auto/sqlite/memory) |
| `--cache-dir=<path>` | Директория кеша (default: .aimd-cache) |
| `--no-cache` | Отключить кеш |

### CLI Commands (Storage)

```bash
# Анализ с auto-detect storage
bin/aimd analyze src/

# Явно указать SQLite
bin/aimd analyze src/ --storage=sqlite

# Очистить кеш
bin/aimd cache:clear
bin/aimd cache:clear --only=metrics
bin/aimd cache:clear --only=ast

# Статистика кеша
bin/aimd cache:stats

# Vacuum (сжатие SQLite)
bin/aimd cache:vacuum
```

---

## CLI приложение

### Application

Наследуется от Symfony Console Application.

**Константы:**
- NAME: `AI Mess Detector`
- VERSION: `0.1.0`

### AnalyzeCommand

**Name:** `analyze`

**Зависимости (через конструктор):**
- `RuleRegistryInterface` — для CLI option discovery
- `ConfigLoaderInterface` — загрузка конфиг-файлов
- `AnalyzerInterface` — запуск анализа
- `FormatterRegistryInterface` — форматирование вывода
- `CacheFactory` — для --clear-cache
- `ConfigurationProviderInterface` — установка runtime-конфига
- `RuleOptionsFactory` — установка CLI опций

**Arguments:**
- `paths` (required, array) — пути для анализа

**Options:**

| Опция | Короткая | Default | Описание |
|-------|----------|---------|----------|
| `--config` | `-c` | — | Путь к конфиг-файлу |
| `--format` | `-f` | `text` | Формат вывода |
| `--no-cache` | — | false | Отключить кеширование |
| `--cache-dir` | — | `.aimd-cache` | Директория кеша |
| `--clear-cache` | — | false | Очистить кеш перед анализом |
| `--storage` | — | `auto` | Тип хранилища (auto/sqlite/memory) |
| `--analyze` | — | — | Scope файлов для анализа (git:staged, git:main..HEAD) |
| `--report` | — | — | Scope violations для отчёта (git:staged, git:main..HEAD) |
| `--staged` | — | false | Алиас для --analyze=git:staged |
| `--diff` | — | — | Алиас для --report=git:<ref>..HEAD |
| `--report-strict` | — | false | Показывать только violations в изменённых файлах |
| `--log-file` | — | — | Путь к лог-файлу (JSON Lines) |
| `--log-level` | — | `info` | Минимальный уровень логирования (debug/info/warning/error) |
| `--no-progress` | — | false | Отключить progress bar |
| `--cc-warning` | — | 10 | Порог CC для warning |
| `--cc-error` | — | 20 | Порог CC для error |
| `--ns-warning` | — | 10 | Порог namespace size для warning |
| `--ns-error` | — | 15 | Порог namespace size для error |
| `--disable-rule` | — | — | Отключить правило |
| `--only-rule` | — | — | Запустить только указанное правило |
| `--rule-opt` | — | — | Опция правила `RULE:OPTION=VALUE` |

**Exit codes:**

| Code | Описание |
|------|----------|
| 0 | Нет нарушений |
| 1 | Есть warnings (но нет errors) |
| 2 | Есть errors |

### Progress Reporter

Отображение прогресса анализа для больших проектов.

**Интерфейс:**
```php
interface ProgressReporter
{
    public function start(int $total): void;
    public function advance(int $step = 1): void;
    public function setMessage(string $message): void;
    public function finish(): void;
}
```

#### ConsoleProgressBar

Реализация с использованием Symfony ProgressBar.

**Особенности:**
- Показывается только для проектов > 10 файлов
- Автоматически отключается для non-TTY (CI, pipes)
- Отключается в quiet mode (`-q`)
- Показывает текущий файл, прогресс, ETA, memory usage

**Формат вывода:**
```
Analyzing src/...
 142/500 [========>-------------------]  28% < 1 min  16 MB
 Analyzing UserService.php
```

#### NullProgressReporter

No-op реализация для non-TTY и quiet mode.

**Интеграция в Analyzer:**

```php
final class Analyzer
{
    public function __construct(
        // ... existing deps
        private readonly ProgressReporter $progress = new NullProgressReporter(),
    ) {}

    public function analyze(array $paths): AnalysisResult
    {
        $files = $this->discovery->discover($paths);

        $this->progress->start(count($files));

        foreach ($files as $file) {
            $this->progress->setMessage('Analyzing ' . basename($file->getPathname()));
            // ... parse and collect
            $this->progress->advance();
        }

        $this->progress->finish();
        // ... aggregation and analysis
    }
}
```

**CLI Option:**

| Опция | Описание |
|-------|----------|
| `--no-progress` | Отключить progress bar |

**Автоматическое отключение:**
- Non-TTY output (CI, pipes)
- Quiet mode (`-q`)
- Verbose mode (`-v`, `-vv`, `-vvv`) — показывается детальное логирование вместо progress bar

**Примеры:**
```bash
# С progress bar (default для TTY)
bin/aimd analyze src/

# Без progress bar
bin/aimd analyze src/ --no-progress

# Quiet mode (no progress)
bin/aimd analyze src/ -q
```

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

## CLI примеры

### Базовое использование

```bash
# Полный анализ проекта
./vendor/bin/aimd analyze src/

# С конфиг-файлом
./vendor/bin/aimd analyze src/ --config=aimd.yaml

# Разные форматы вывода
./vendor/bin/aimd analyze src/ --format=json
./vendor/bin/aimd analyze src/ --format=checkstyle
```

### Git Integration

```bash
# Pre-commit: только staged файлы
./vendor/bin/aimd analyze src/ --staged

# PR review: полный анализ, отчёт только по изменениям
./vendor/bin/aimd analyze src/ --diff=main

# Быстрый PR: анализ только изменённых файлов
./vendor/bin/aimd analyze src/ --analyze=git:main..HEAD

# Строгий режим: только violations в изменённых файлах
./vendor/bin/aimd analyze src/ --diff=main --report-strict

# Комбинация с baseline
./vendor/bin/aimd analyze src/ --diff=main --baseline=baseline.json
```

### Logging

```bash
# Verbose console output
./vendor/bin/aimd analyze src/ -v

# Very verbose (debug level)
./vendor/bin/aimd analyze src/ -vvv

# Log to file
./vendor/bin/aimd analyze src/ --log-file=/tmp/aimd.log

# Set log level
./vendor/bin/aimd analyze src/ --log-level=debug --log-file=/tmp/aimd.log
```

### Storage & Caching

```bash
# Отключить кеш
./vendor/bin/aimd analyze src/ --no-cache

# Очистить кеш перед анализом
./vendor/bin/aimd analyze src/ --clear-cache

# Явно указать тип хранилища
./vendor/bin/aimd analyze src/ --storage=sqlite
./vendor/bin/aimd analyze src/ --storage=memory

# Кастомная директория кеша
./vendor/bin/aimd analyze src/ --cache-dir=/tmp/aimd-cache

# Управление кешем
./vendor/bin/aimd cache:clear
./vendor/bin/aimd cache:stats
./vendor/bin/aimd cache:vacuum
```

### Progress & Output

```bash
# Без progress bar
./vendor/bin/aimd analyze src/ --no-progress

# Quiet mode
./vendor/bin/aimd analyze src/ -q
```

### Rules Configuration

```bash
# Пороговые значения
./vendor/bin/aimd analyze src/ --cc-warning=10 --cc-error=20

# Управление правилами
./vendor/bin/aimd analyze src/ --disable-rule=namespace-size
./vendor/bin/aimd analyze src/ --only-rule=cyclomatic-complexity

# Специфичные опции правил
./vendor/bin/aimd analyze src/ --rule-opt=cyclomatic-complexity:count-nullsafe=false
```

### Комплексные примеры

```bash
# CI: полный анализ с отчётом по PR
./vendor/bin/aimd analyze src/ \
  --diff=origin/main \
  --format=checkstyle \
  --log-file=aimd.log \
  --no-progress

# Pre-commit hook: быстрая проверка staged файлов
./vendor/bin/aimd analyze src/ \
  --staged \
  --format=text \
  --no-cache

# Локальная разработка: с progress и debug логами
./vendor/bin/aimd analyze src/ \
  --log-file=debug.log \
  --log-level=debug \
  -v

# Большой проект: SQLite storage с progress
./vendor/bin/aimd analyze src/ \
  --storage=sqlite \
  --cache-dir=.cache
```

### Dependency Graph Export

```bash
# Экспорт графа зависимостей в DOT формат
./vendor/bin/aimd graph:export src/ --output=graph.dot

# С фильтрацией по namespace
./vendor/bin/aimd graph:export src/ --output=graph.dot --namespace=App\\Service

# Генерация PNG изображения через Graphviz
./vendor/bin/aimd graph:export src/ --output=graph.dot
dot -Tpng graph.dot -o graph.png

# Генерация SVG (интерактивный)
./vendor/bin/aimd graph:export src/ --output=graph.dot
dot -Tsvg graph.dot -o graph.svg
```

**GraphExportCommand:**

| Опция | Описание |
|-------|----------|
| `--output` | Путь к выходному файлу (default: stdout) |
| `--namespace` | Фильтр по namespace prefix |

**Формат вывода:**
- DOT format (Graphviz)
- Циклические зависимости выделены красным цветом
- Кластеризация по namespace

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

### Caching
- [ ] Cache miss → парсинг и сохранение
- [ ] Cache hit → чтение без парсинга
- [ ] Изменение файла → cache miss
- [ ] `--clear-cache` очищает кеш
- [ ] `--no-cache` отключает кеширование
- [ ] FileParserFactory возвращает правильную реализацию

### Git Integration
- [ ] `GitClient` с поддержкой всех scope форматов (staged, HEAD, two-dot, three-dot)
- [ ] `GitScopeParser` парсит git:... синтаксис
- [ ] `GitFileDiscovery` реализует `FileDiscoveryInterface`
- [ ] `GitScopeFilter` фильтрует violations по scope
- [ ] CLI опции `--analyze`, `--report`, `--staged`, `--diff` работают
- [ ] `--report-strict` отключает parent namespaces
- [ ] Валидация: report scope ⊆ analyze scope
- [ ] Warning о недоступности aggregated metrics при partial analyze
- [ ] Pre-commit hook пример работает
- [ ] Unit-тесты с реальным git repo
- [ ] Integration-тест end-to-end

### PSR-3 Logging
- [ ] `ConsoleLogger` реализован с PSR-3 интерфейсом
- [ ] `FileLogger` реализован с JSON Lines форматом
- [ ] `LoggerFactory` создаёт appropriate logger
- [ ] Logger интегрирован в `Analyzer` (прогресс и ошибки)
- [ ] Logger интегрирован в `PhpFileParser` (parse errors)
- [ ] CLI опции `--log-file`, `--log-level` работают
- [ ] `-v` флаг включает console logging
- [ ] Parse errors логируются, но анализ продолжается
- [ ] Unit-тесты для всех логгеров
- [ ] Документация обновлена

### SQLite Storage
- [ ] `StorageInterface` определён
- [ ] `SqliteStorage` реализован с полной схемой
- [ ] `InMemoryStorage` для малых проектов
- [ ] `StorageFactory` с auto-detection (> 1000 файлов → SQLite)
- [ ] WAL mode и оптимизации SQLite (64MB cache, mmap)
- [ ] Generator-based итерация для memory efficiency
- [ ] CASCADE delete при удалении файла
- [ ] `ChangeDetector` с content hash (xxh3)
- [ ] `CachedCollector` wrapper
- [ ] Config НЕ влияет на cache invalidation
- [ ] AIMD version влияет на cache
- [ ] CLI опции `--storage`, `--cache-dir`, `--no-cache`
- [ ] Команды `cache:clear`, `cache:stats`, `cache:vacuum`
- [ ] Unit-тесты для SqliteStorage
- [ ] Unit-тесты для CachedCollector
- [ ] Integration-тест показывает ускорение
- [ ] Memory benchmark для больших проектов

### Progress Reporter
- [ ] `ProgressReporter` interface создан
- [ ] `ConsoleProgressBar` реализован с Symfony ProgressBar
- [ ] `NullProgressReporter` реализован
- [ ] Интеграция в `Analyzer`
- [ ] CLI опция `--no-progress`
- [ ] Auto-disable для non-TTY
- [ ] Auto-disable для quiet mode
- [ ] Auto-disable для verbose mode (показывается логирование вместо progress)
- [ ] Показывается только для > 10 файлов
- [ ] Unit-тесты
- [ ] Документация обновлена
