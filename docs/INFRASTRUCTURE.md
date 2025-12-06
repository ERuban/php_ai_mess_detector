# Infrastructure — CLI, DI и парсер

## Обзор

Infrastructure содержит внешние адаптеры и точки входа:
- Console: CLI приложение на Symfony Console
- DependencyInjection: Единый Symfony DI контейнер с lazy-сервисами
- Ast: Реализация парсера PHP с фабрикой
- Cache: Кеширование AST (см. CACHING.md)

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
├── DependencyInjection/
│   ├── ContainerFactory.php         # Единая фабрика контейнера
│   └── CompilerPass/
│       ├── CollectorCompilerPass.php    # Сбор коллекторов
│       ├── RuleCompilerPass.php         # Сбор правил в RuleExecutor
│       ├── RuleRegistryCompilerPass.php # Сбор классов правил
│       └── FormatterCompilerPass.php    # Сбор форматтеров
├── Rule/
│   ├── RuleRegistryInterface.php    # Контракт реестра правил
│   └── RuleRegistry.php             # Реестр классов правил
└── Console/
    ├── Application.php              # Symfony Console Application
    ├── CliOptionsParser.php         # Парсинг CLI опций
    └── Command/
        └── AnalyzeCommand.php       # Команда analyze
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

См. [CACHING.md](CACHING.md)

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

## Кеш

### CacheFactory

Lazy-создание кеша на основе runtime-конфигурации.

**Метод:**
- `create(): CacheInterface` — создаёт FileCache с путём из ConfigurationProvider

**Особенности:**
- Кеш создаётся при первом обращении
- Использует cacheDir из текущей конфигурации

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

**Базовое использование:**
```bash
./vendor/bin/aimd analyze src/
```

**С конфиг-файлом:**
```bash
./vendor/bin/aimd analyze src/ --config=aimd.yaml
```

**Пороговые значения:**
```bash
./vendor/bin/aimd analyze src/ --cc-warning=10 --cc-error=20
```

**Управление правилами:**
```bash
./vendor/bin/aimd analyze src/ --disable-rule=namespace-size
./vendor/bin/aimd analyze src/ --only-rule=cyclomatic-complexity
```

**Специфичные опции:**
```bash
./vendor/bin/aimd analyze src/ --rule-opt=cyclomatic-complexity:count-nullsafe=false
```

**Управление кешем:**
```bash
./vendor/bin/aimd analyze src/ --no-cache
./vendor/bin/aimd analyze src/ --clear-cache
```

---

## Definition of Done

- ✅ `bin/aimd analyze src/` работает
- ✅ Единый DI контейнер собирает все зависимости
- ✅ Lazy Rules создаются с правильными runtime-опциями
- ✅ FileParserFactory возвращает нужную реализацию
- ✅ Все CLI опции работают (включая алиасы --cc-warning, --cc-error)
- ✅ Exit codes корректные
- ✅ Нет ServiceLocator (все зависимости через конструктор)
