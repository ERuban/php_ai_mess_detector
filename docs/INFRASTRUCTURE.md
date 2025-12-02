# Infrastructure — CLI, DI и парсер

## Обзор

Infrastructure содержит внешние адаптеры и точки входа:
- Console: CLI приложение на Symfony Console
- DependencyInjection: Symfony DI с AutowireIterator
- Ast: Реализация парсера PHP с фабрикой

## Структура

```
Infrastructure/
├── Ast/
│   ├── PhpFileParser.php            # Базовая реализация
│   ├── CachedFileParser.php         # Decorator с кешированием
│   └── FileParserFactory.php        # Фабрика с учётом конфига
├── Cache/
│   └── ...                          # См. CACHING.md
├── DependencyInjection/
│   ├── ContainerFactory.php         # Фабрика контейнера
│   └── CompilerPass/
│       ├── CollectorCompilerPass.php # Сбор коллекторов
│       ├── RuleCompilerPass.php      # Сбор правил
│       └── FormatterCompilerPass.php # Сбор форматтеров
└── Console/
    ├── Application.php              # Symfony Console Application
    ├── CliOptionsParser.php         # Парсинг CLI опций
    └── Command/
        └── AnalyzeCommand.php       # Команда analyze
```

---

## Dependency Injection

### ContainerFactory

Создаёт Symfony DI ContainerBuilder.

**Параметры:**
- `aimd.cache_dir` — директория кеша
- `aimd.cache_enabled` — включено ли кеширование
- `aimd.composer_json` — путь к composer.json

**Теги:**
- `aimd.collector` — коллекторы метрик
- `aimd.rule` — правила анализа
- `aimd.formatter` — форматтеры вывода

### AutowireIterator

Symfony 6.1+ позволяет автоматически собирать сервисы по тегам через атрибут `#[AutowireIterator]`.

**Использование в Analyzer:**
```
#[AutowireIterator('aimd.collector')] iterable $collectors
#[AutowireIterator('aimd.rule')] iterable $rules
```

### CompilerPass

**CollectorCompilerPass:**
- Собирает сервисы с тегом `aimd.collector`
- Автоактивация коллекторов на основе `requires()` правил

**RuleCompilerPass:**
- Собирает сервисы с тегом `aimd.rule`
- Настраивает опции через `RuleOptionsFactory`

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

Фабрика с учётом конфигурации — заменяет манипуляции с alias в контейнере.

**Зависимости:**
- `PhpFileParser $parser`
- `CacheInterface $cache`
- `CacheKeyGenerator $keyGenerator`
- `AnalysisConfiguration $config`

**Метод:**
- `create(): FileParserInterface` — возвращает `CachedFileParser` или `PhpFileParser` в зависимости от `config.cacheEnabled`

---

## CLI приложение

### Application

Наследуется от Symfony Console Application.

**Константы:**
- NAME: `AI Mess Detector`
- VERSION: `0.1.0`

### AnalyzeCommand

**Name:** `analyze`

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
2. Загрузка default конфига (`aimd.yaml`)
3. Создание DI контейнера через `ContainerFactory`
4. Запуск Application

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

## Этапы реализации

### Шаги

1. [ ] PhpFileParser
2. [ ] FileParserFactory
3. [ ] ContainerFactory
4. [ ] CollectorCompilerPass
5. [ ] RuleCompilerPass
6. [ ] FormatterCompilerPass
7. [ ] Application
8. [ ] AnalyzeCommand
9. [ ] bin/aimd
10. [ ] E2E тесты

### Definition of Done

- `bin/aimd analyze src/` работает
- DI контейнер собирает все зависимости
- AutowireIterator работает для collectors и rules
- FileParserFactory возвращает нужную реализацию
- Все CLI опции работают
- Exit codes корректные
