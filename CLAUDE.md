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
│   └── Exception/
│
├── Metrics/                # Коллекторы метрик (METRICS.md)
│   ├── Complexity/         # CyclomaticComplexityCollector
│   ├── Size/               # LocCollector, ClassCountCollector
│   └── Halstead/           # [PLANNED]
│
├── Rules/                  # Правила анализа (RULES.md)
│   ├── Complexity/         # ComplexityRule (hierarchical)
│   ├── Size/               # SizeRule (hierarchical)
│   └── Module/             # [PLANNED]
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
│   └── Repository/         # InMemoryMetricRepository
│
├── Reporting/              # Вывод (REPORTING.md)
│   └── Formatter/          # Text, JSON, Checkstyle
│
├── Configuration/          # Конфигурация (CONFIGURATION.md)
│   └── Loader/             # YamlConfigLoader
│
└── Infrastructure/         # CLI, DI, кеш (INFRASTRUCTURE.md, CACHING.md)
    ├── Ast/                # PhpFileParser, CachedFileParser
    ├── Cache/              # FileCache
    ├── DependencyInjection/
    └── Console/            # AnalyzeCommand, BaselineCleanupCommand
```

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
2. ClassCountCollector
3. LocCollector

**DoD:** Коллекторы возвращают корректные MetricBag

### Этап 4: Analysis
1. FileDiscovery
2. NamespaceDetectors (PSR-4, Tokenizer, Chain)
3. CompositeCollector
4. InMemoryMetricRepository
5. MetricAggregator
6. Analyzer

**DoD:** 4-фазный pipeline работает end-to-end

> **[PLANNED]:** SqliteMetricRepository, MetricRepositoryFactory — для больших проектов

### Этап 5: Rules
1. ComplexityRule (hierarchical: method + class)
2. NamespaceSizeRule

**DoD:** Правила генерируют корректные Violation

### Этап 6: Reporting
1. TextFormatter
2. FormatterRegistry

**DoD:** Вывод читаемый, exit codes корректные

### Этап 7: Configuration
1. YamlConfigLoader
2. RuleOptionsFactory
3. CliOptionsParser

**DoD:** Конфиг мержится: defaults → file → CLI

### Этап 8: Infrastructure/Console
1. ContainerFactory + CompilerPasses
2. AnalyzeCommand
3. bin/aimd

**DoD:** `bin/aimd analyze src/` работает

---

## Технологический стек

| Инструмент | Версия | Назначение |
|------------|--------|-----------|
| PHP | ^8.4 | Runtime |
| nikic/php-parser | ^5.0 | Парсинг AST |
| symfony/console | ^8.0 | CLI |
| symfony/dependency-injection | ^8.0 | DI контейнер |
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

- [ARCHITECTURE.md](docs/ARCHITECTURE.md) — общая архитектура
- [CORE.md](docs/CORE.md) — контракты и примитивы
- [METRICS.md](docs/METRICS.md) — коллекторы метрик
- [RULES.md](docs/RULES.md) — правила анализа
- [ANALYSIS.md](docs/ANALYSIS.md) — оркестрация
- [REPORTING.md](docs/REPORTING.md) — форматирование
- [CONFIGURATION.md](docs/CONFIGURATION.md) — конфигурация
- [INFRASTRUCTURE.md](docs/INFRASTRUCTURE.md) — CLI, DI
- [CACHING.md](docs/CACHING.md) — кеширование
- [plans/1.2_BASELINE.md](docs/plans/1.2_BASELINE.md) — baseline support
