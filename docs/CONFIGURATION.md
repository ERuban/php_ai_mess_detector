# Configuration — Система конфигурации

## Обзор

Configuration отвечает за управление настройками анализа. Поддерживает:
- Типизированные опции для каждого правила
- Слияние конфигов: defaults → config file → CLI options
- Расширяемую загрузку (YAML, PHP)
- Настройки агрегации

## Структура

```
Configuration/
├── AnalysisConfiguration.php      # Общий конфиг анализа
├── RuleOptionsInterface.php       # Контракт опций правила
├── RuleOptionsFactory.php         # Фабрика для создания опций
└── Loader/
    ├── ConfigLoaderInterface.php  # Контракт загрузчика
    └── YamlConfigLoader.php       # YAML загрузчик
```

---

## Приоритет настроек

```
CLI опции          # Наивысший приоритет
     ↓
Конфиг-файл        # aimd.yaml
     ↓
Defaults           # Значения по умолчанию в *Options классах
```

---

## Контракты

### AnalysisConfiguration

Общие настройки анализа (не связанные с правилами).

**Поля:**
- `cacheDir: string` — директория кеша (default: `.aimd-cache`)
- `cacheEnabled: bool` — включено ли кеширование (default: true)
- `format: string` — формат вывода (default: `text`)
- `namespaceStrategy: string` — стратегия определения namespace (`psr4`, `tokenizer`, `chain`)
- `composerJsonPath: ?string` — путь к composer.json для PSR-4

### RuleOptionsInterface

Контракт опций правила.

**Методы:**
- `isEnabled(): bool`
- `getSeverity(int|float $value): ?Severity` — null если значение в норме

**Static:**
- `fromArray(array $config): self` — создаёт экземпляр из массива конфигурации

### ConfigLoaderInterface

**Методы:**
- `load(string $path): array` — загружает конфигурацию
- `supports(string $path): bool` — поддерживается ли формат

### YamlConfigLoader

Реализация для `.yaml`/`.yml` файлов.

**Поведение:**
- Парсит через Symfony Yaml
- Нормализует snake_case → camelCase

### RuleOptionsFactory

Создаёт опции правила с учётом приоритетов.

**Методы:**
- `create(string $ruleName, string $optionsClass): RuleOptionsInterface`
- `setConfigFileOptions(array $options): void`
- `addCliOption(string $ruleName, string $option, mixed $value): void`

**Алгоритм create():**
1. Получение defaults из конструктора через Reflection
2. Merge с config file options
3. Merge с CLI options
4. Создание instance через named arguments

---

## Формат конфиг-файла

### aimd.yaml

```yaml
# Настройки правил
rules:
  cyclomatic-complexity:
    enabled: true
    warning_threshold: 10
    error_threshold: 20

  namespace-size:
    enabled: true
    warning_threshold: 10
    error_threshold: 15
    count_interfaces: true
    count_traits: true
    count_enums: true

# Кеширование
cache:
  enabled: true
  dir: .aimd-cache

# Формат вывода
format: text

# Определение namespace
namespace:
  strategy: psr4
  composer_json: composer.json

# Агрегация
aggregation:
  prefixes:
    - App\Domain
    - App\Infrastructure
  auto_depth: 2
```

### Минимальный конфиг

```yaml
rules:
  cyclomatic-complexity:
    warning_threshold: 15
```

### Несколько конфиг-файлов

Из директории `config/` мержатся все файлы:
```
config/
├── aimd.yaml           # Базовый
├── aimd.local.yaml     # Локальные override (в .gitignore)
└── aimd.ci.yaml        # CI-специфичные
```

Порядок: базовый < local < ci (по алфавиту или явному приоритету).

---

## CLI опции

### Короткие алиасы

| Опция | Правило | Поле |
|-------|---------|------|
| `--cc-warning=N` | cyclomatic-complexity | warningThreshold |
| `--cc-error=N` | cyclomatic-complexity | errorThreshold |
| `--ns-warning=N` | namespace-size | warningThreshold |
| `--ns-error=N` | namespace-size | errorThreshold |

### Унифицированный формат

```bash
--rule-opt=RULE:OPTION=VALUE
```

Примеры:
```bash
--rule-opt=cyclomatic-complexity:count-nullsafe=false
--rule-opt=namespace-size:count-interfaces=false
```

### Управление правилами

| Опция | Описание |
|-------|----------|
| `--disable-rule=RULE` | Отключить правило |
| `--only-rule=RULE` | Запустить только указанное |
| `--config=PATH` | Путь к конфиг-файлу |

---

## CliOptionsParser

Парсинг CLI опций для правил.

**Методы:**
- `parseRuleOptions(array $ruleOpts): array` — парсит `--rule-opt`
- `parseShortOptions(?int $ccWarning, ...): array` — парсит короткие алиасы

**Нормализация:**
- kebab-case → camelCase для имён опций
- `true`/`false` → bool
- Числа → int

---

## Расширения

### PhpConfigLoader

Загрузка из `aimd.php` с автокомплитом в IDE:

```php
return [
    'rules' => [
        'cyclomatic-complexity' => [
            'warningThreshold' => 10,
        ],
    ],
];
```

### ConfigResolver

Автоматический поиск конфиг-файла в текущей и родительских директориях.

### Иерархические настройки

Структура настройки:
- Полное имя: `category.subcategory.name` (например, `caching.enabled`)
- CLI ключ: автогенерация `--caching-enabled` или явный алиас

---

## Этапы реализации

### Шаги

1. [ ] RuleOptionsInterface
2. [ ] AnalysisConfiguration
3. [ ] ConfigLoaderInterface
4. [ ] YamlConfigLoader
5. [ ] RuleOptionsFactory
6. [ ] CliOptionsParser
7. [ ] Интеграция в DI контейнер
8. [ ] Интеграция в AnalyzeCommand
9. [ ] Unit-тесты

### Definition of Done

- RuleOptionsFactory корректно мержит defaults + config + CLI
- YamlConfigLoader загружает и нормализует конфиг
- Короткие алиасы работают
- `--rule-opt` работает
- `--disable-rule` отключает правило
- `--config` загружает указанный файл
