# Configuration — Система конфигурации

## Обзор

Configuration отвечает за управление настройками анализа. Поддерживает:
- **Configuration Pipeline** — расширяемый пайплайн с приоритетными stage'ами
- Zero-config experience — автоопределение путей из `composer.json`
- Типизированные опции для каждого правила
- Слияние конфигов: defaults → composer.json → config file → CLI options
- Расширяемую загрузку (YAML, PHP)

## Структура

```
Configuration/
├── AnalysisConfiguration.php      # Общий конфиг анализа
├── PathsConfiguration.php         # VO для путей и excludes
├── ConfigurationHolder.php        # Runtime configuration holder
├── RuleOptionsFactory.php         # Фабрика для создания опций правил
├── RuleOptionsParser.php          # Парсер CLI опций для правил
│
├── Pipeline/                      # Configuration Pipeline (RFC-002)
│   ├── ConfigurationPipelineInterface.php  # Контракт pipeline
│   ├── ConfigurationPipeline.php           # Реализация
│   ├── ConfigurationContext.php            # Контекст (input + workDir)
│   ├── ConfigurationLayer.php              # Слой конфигурации
│   ├── ResolvedConfiguration.php           # Финальная конфигурация
│   └── Stage/
│       ├── ConfigurationStageInterface.php # Контракт stage
│       ├── DefaultsStage.php               # Priority 0: defaults
│       ├── ComposerDiscoveryStage.php      # Priority 10: composer.json
│       ├── ConfigFileStage.php             # Priority 20: aimd.yaml
│       └── CliStage.php                    # Priority 30: CLI options
│
├── Discovery/
│   └── ComposerReader.php         # Извлечение PSR-4 путей
│
├── Loader/
│   ├── ConfigLoaderInterface.php  # Контракт загрузчика
│   └── YamlConfigLoader.php       # YAML загрузчик
│
└── Exception/
    └── ConfigLoadException.php    # Исключение загрузки
```

---

## Configuration Pipeline (RFC-002)

Pipeline обеспечивает **zero-config experience** — `bin/aimd analyze` работает без аргументов,
автоматически определяя пути из `composer.json`.

### Архитектура

```
┌─────────────────────────────────────────────────────────────┐
│                 ConfigurationPipeline                        │
├─────────────────────────────────────────────────────────────┤
│  ┌───────────┐  ┌─────────────┐  ┌────────────┐  ┌───────┐ │
│  │ Defaults  │→ │  Composer   │→ │ ConfigFile │→ │  CLI  │ │
│  │ (pri: 0)  │  │  (pri: 10)  │  │ (pri: 20)  │  │(pri:30)│ │
│  └───────────┘  └─────────────┘  └────────────┘  └───────┘ │
│                                                             │
│  ConfigurationContext → [Layers] → ResolvedConfiguration   │
└─────────────────────────────────────────────────────────────┘
```

### Stages

| Stage | Priority | Источник | Описание |
|-------|----------|----------|----------|
| `DefaultsStage` | 0 | hardcoded | Defaults: `paths=['.']`, `excludes=['vendor','node_modules','.git']` |
| `ComposerDiscoveryStage` | 10 | composer.json | Извлекает PSR-4 autoload paths |
| `ConfigFileStage` | 20 | aimd.yaml | Загружает конфиг-файл |
| `CliStage` | 30 | CLI | Парсит `--exclude`, `--format`, `--cache-*`, paths argument |

### Слияние слоёв

Stage'ы возвращают `ConfigurationLayer` с sparse values. Pipeline мержит слои
от низшего приоритета к высшему — более высокий приоритет переопределяет значения.

```php
// Пример: CLI override config file
// ConfigFileStage (20): ['format' => 'json']
// CliStage (30):        ['format' => 'sarif']
// Result:               ['format' => 'sarif'] (CLI wins)
```

### Использование

```php
// В AnalyzeCommand
$context = new ConfigurationContext($input, getcwd());
$resolved = $this->pipeline->resolve($context);

// ResolvedConfiguration содержит:
$resolved->paths;       // PathsConfiguration
$resolved->analysis;    // AnalysisConfiguration
$resolved->ruleOptions; // array<string, mixed>
```

### Расширение Pipeline

Добавление нового stage:

1. Создай класс в `src/Configuration/Pipeline/Stage/`
2. Реализуй `ConfigurationStageInterface`
3. Укажи уникальный `priority()` и `name()`
4. Stage автоматически зарегистрируется через DI autoconfiguration

```php
final readonly class EnvironmentStage implements ConfigurationStageInterface
{
    public function priority(): int { return 5; } // between Defaults and Composer

    public function name(): string { return 'environment'; }

    public function apply(ConfigurationContext $context): ?ConfigurationLayer
    {
        $paths = getenv('AIMD_PATHS');
        if (!$paths) {
            return null; // skip this stage
        }
        return new ConfigurationLayer('env', ['paths' => explode(',', $paths)]);
    }
}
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

1. [x] RuleOptionsInterface
2. [x] AnalysisConfiguration
3. [x] ConfigLoaderInterface
4. [x] YamlConfigLoader
5. [x] RuleOptionsFactory
6. [x] CliOptionsParser
7. [x] Интеграция в DI контейнер
8. [x] Интеграция в AnalyzeCommand
9. [x] Unit-тесты
10. [x] Configuration Pipeline (RFC-002)
    - [x] PathsConfiguration VO
    - [x] ConfigurationContext, ConfigurationLayer, ResolvedConfiguration
    - [x] ConfigurationStageInterface, ConfigurationPipelineInterface
    - [x] DefaultsStage (priority: 0)
    - [x] ComposerDiscoveryStage (priority: 10)
    - [x] ConfigFileStage (priority: 20)
    - [x] CliStage (priority: 30)
    - [x] ConfigurationPipeline
    - [x] ConfigurationStageCompilerPass
    - [x] Integration tests

### Definition of Done

- [x] RuleOptionsFactory корректно мержит defaults + config + CLI
- [x] YamlConfigLoader загружает и нормализует конфиг
- [x] Короткие алиасы работают
- [x] `--rule-opt` работает
- [x] `--disable-rule` отключает правило
- [x] `--config` загружает указанный файл
- [x] **Zero-config**: `bin/aimd analyze` работает без аргументов
- [x] **Auto-discovery**: paths из composer.json PSR-4 autoload
- [x] **Extensible**: новые stages автоматически регистрируются через DI
