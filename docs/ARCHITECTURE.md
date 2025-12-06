# AI Mess Detector — Архитектура

---

## Обязательно прочитай

**Перед началом работы:**
1. [CLAUDE.md](../CLAUDE.md) — правила работы для AI-агентов
2. Этот файл (ARCHITECTURE.md) — понимание архитектуры
3. Документ для конкретного компонента (см. "Связанные документы" в конце)

---

## Обзор

CLI-инструмент для статического анализа PHP кода, замена PHPMD. Оптимизирован для использования AI-агентами (Claude, Cursor, Copilot) в процессе разработки — помогает контролировать сложность и архитектуру генерируемого кода.

**Базовая функциональность:**
- Cyclomatic Complexity для методов/функций
- Подсчёт классов в namespace
- LOC/LLOC/CLOC метрики
- Halstead metrics [PLANNED]
- Модульная сложность [PLANNED]

## Зависимости

**Runtime:**

| Пакет | Версия | Назначение |
|-------|--------|------------|
| `php` | ^8.4 | Runtime |
| `nikic/php-parser` | ^5.0 | Парсинг PHP → AST |
| `symfony/console` | ^8.0 | CLI интерфейс |
| `symfony/finder` | ^8.0 | Поиск PHP файлов |
| `symfony/dependency-injection` | ^8.0 | DI контейнер |
| `symfony/config` | ^8.0 | Загрузка конфигурации |
| `symfony/yaml` | ^8.0 | Парсинг YAML |

**Dev:**

| Пакет | Версия | Назначение |
|-------|--------|------------|
| `phpunit/phpunit` | ^12.0 | Тестирование |
| `phpstan/phpstan` | ^2.0 | Статический анализ (level 8) |
| `friendsofphp/php-cs-fixer` | ^3.0 | Code style |
| `qossmic/deptrac` | ^2.0 | Архитектурные слои |

## Структура Namespaces

```
AiMessDetector/
│
├── Core/                                    # Ядро: контракты и примитивы
│   ├── Metric/
│   │   ├── MetricBag.php                    # Контейнер метрик сущности
│   │   ├── MetricCollectorInterface.php     # Контракт коллектора
│   │   ├── MetricRepositoryInterface.php    # Доступ к метрикам
│   │   └── AggregatedMetrics.php            # Агрегированные метрики
│   ├── Rule/
│   │   ├── RuleInterface.php                # Контракт правила (stateless)
│   │   ├── HierarchicalRuleInterface.php    # Многоуровневые правила
│   │   ├── RuleCategory.php
│   │   ├── RuleLevel.php                    # Enum: Method, Class_, Namespace_
│   │   ├── LevelOptionsInterface.php        # Опции уровня
│   │   ├── HierarchicalRuleOptionsInterface.php
│   │   └── AnalysisContext.php              # Контекст для правил
│   ├── Symbol/
│   │   ├── SymbolType.php                   # Enum типов символов
│   │   ├── SymbolInfo.php                   # Базовый info-класс
│   │   ├── MethodInfo.php                   # Info для методов
│   │   ├── ClassInfo.php                    # Info для классов
│   │   └── ClassType.php                    # Enum типов классов
│   ├── Ast/
│   │   └── FileParserInterface.php
│   ├── Namespace_/
│   │   └── NamespaceDetectorInterface.php
│   ├── Violation/
│   │   ├── Violation.php
│   │   ├── Severity.php
│   │   ├── SymbolPath.php                   # Стабильный идентификатор для baseline
│   │   ├── Location.php                     # Физическое расположение (file + line)
│   │   └── Filter/
│   │       └── ViolationFilterInterface.php # Заготовка для baseline
│   └── Exception/
│       └── ParseException.php
│
├── Metrics/                                 # Домен: коллекторы метрик
│   ├── AbstractCollector.php                # Базовый класс
│   ├── Complexity/
│   │   ├── CyclomaticComplexityCollector.php
│   │   └── CyclomaticComplexityVisitor.php
│   ├── Size/
│   │   ├── LocCollector.php                 # LOC, LLOC, CLOC
│   │   ├── LocVisitor.php
│   │   ├── ClassCountCollector.php          # Подсчёт классов
│   │   └── ClassCountVisitor.php
│   └── Halstead/                            # [PLANNED]
│       └── HalsteadCollector.php            # [PLANNED]
│
├── Rules/                                   # Домен: реализации правил
│   ├── AbstractRule.php                     # Базовый класс
│   ├── Complexity/
│   │   ├── ComplexityRule.php               # Hierarchical: method + class
│   │   ├── ComplexityOptions.php
│   │   ├── MethodComplexityOptions.php
│   │   └── ClassComplexityOptions.php
│   ├── Size/
│   │   └── NamespaceSizeRule.php
│   └── Module/                              # [PLANNED]
│       └── ModuleComplexityRule.php         # [PLANNED]
│
├── Analysis/                                # Домен: оркестрация анализа
│   ├── Analyzer.php                         # Главный оркестратор (4 фазы)
│   ├── AnalysisResult.php
│   │
│   ├── Discovery/
│   │   ├── FileDiscoveryInterface.php
│   │   └── FinderFileDiscovery.php
│   │
│   ├── Namespace_/
│   │   ├── Psr4NamespaceDetector.php
│   │   ├── TokenizerNamespaceDetector.php
│   │   └── ChainNamespaceDetector.php
│   │
│   ├── Collector/
│   │   └── CompositeCollector.php           # Объединяет collectors
│   │
│   ├── Aggregator/
│   │   └── MetricAggregator.php             # Агрегация по namespace/module
│   │
│   └── Repository/
│       └── InMemoryMetricRepository.php     # Хранение метрик
│
├── Reporting/                               # Домен: отчётность
│   ├── Report.php
│   ├── ReportBuilder.php
│   └── Formatter/
│       ├── FormatterInterface.php
│       ├── FormatterRegistryInterface.php
│       ├── FormatterRegistry.php
│       └── TextFormatter.php
│
├── Configuration/                           # Домен: конфигурация
│   ├── AnalysisConfiguration.php
│   ├── RuleOptionsInterface.php
│   ├── RuleOptionsFactory.php
│   └── Loader/
│       ├── ConfigLoaderInterface.php
│       └── YamlConfigLoader.php
│
└── Infrastructure/                          # Инфраструктура
    ├── Ast/
    │   ├── PhpFileParser.php
    │   ├── CachedFileParser.php
    │   └── FileParserFactory.php            # Фабрика с учётом конфига
    ├── Cache/
    │   ├── CacheInterface.php
    │   ├── FileCache.php
    │   └── CacheKeyGenerator.php
    ├── DependencyInjection/
    │   ├── ContainerFactory.php
    │   └── CompilerPass/
    │       ├── CollectorCompilerPass.php    # Сбор коллекторов
    │       ├── RuleCompilerPass.php         # Сбор правил
    │       └── FormatterCompilerPass.php
    └── Console/
        ├── Application.php
        └── Command/
            └── AnalyzeCommand.php
```

## Диаграмма зависимостей

```
┌─────────────────────────────────────────────────────────────────┐
│                      Infrastructure                              │
│           (Console, DI, Parser, Cache)                          │
└─────────────────────┬───────────────────────────────────────────┘
                      │ uses
                      ▼
┌─────────────────────────────────────────────────────────────────┐
│                        Analysis                                  │
│    (Analyzer, Aggregator, MetricRepository)                     │
└─────────────────────┬───────────────────────────────────────────┘
                      │
        ┌─────────────┼─────────────┬─────────────┐
        ▼             ▼             ▼             ▼
┌─────────────┐ ┌───────────┐ ┌───────────┐ ┌─────────────┐
│   Metrics   │ │   Rules   │ │ Reporting │ │Configuration│
│ (Collectors)│ │(Analyzers)│ │           │ │             │
└──────┬──────┘ └─────┬─────┘ └─────┬─────┘ └──────┬──────┘
       │              │             │              │
       └──────────────┴─────────────┴──────────────┘
                      │
                      ▼
              ┌──────────────┐
              │     Core     │
              │ (Interfaces, │
              │  MetricBag,  │
              │   Violation) │
              └──────────────┘
```

## Ключевые архитектурные решения

### 1. Четырёхфазный pipeline анализа

```
┌─────────────────────────────────────────────────────────────────────────┐
│  Phase 1: Collection (параллелизуемая)                                  │
│  ─────────────────────────────────────────────────────────────────────  │
│  Input:  files[]                                                        │
│  Output: MetricBag[] (per file/class/method)                           │
│                                                                         │
│  • Парсинг AST (самая тяжёлая операция)                                │
│  • Обход AST через CompositeCollector                                  │
│  • Сбор "сырых" метрик без интерпретации                               │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  Phase 2: Aggregation (sequential)                                      │
│  ─────────────────────────────────────────────────────────────────────  │
│  Input:  MetricBag[]                                                    │
│  Output: AggregatedMetrics[] (per namespace/module/project)            │
│                                                                         │
│  • Группировка по namespace                                            │
│  • Расчёт: avg, sum, max, count                                        │
│  • Построение иерархии модулей (если настроено)                        │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  Phase 3: Analysis (sequential)                                         │
│  ─────────────────────────────────────────────────────────────────────  │
│  Input:  MetricRepository (MetricBag[] + AggregatedMetrics[])          │
│  Output: Violation[]                                                    │
│                                                                         │
│  • Все правила получают полный контекст                                │
│  • Правила stateless — только читают метрики                           │
│  • Violations генерируются единообразно                                │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  Phase 4: Reporting                                                     │
│  ─────────────────────────────────────────────────────────────────────  │
│  Input:  Violation[] + MetricBag[] + AggregatedMetrics[]               │
│  Output: Formatted report                                               │
│                                                                         │
│  • Форматирование violations                                           │
│  • Опционально: отчёт по метрикам                                      │
└─────────────────────────────────────────────────────────────────────────┘
```

### 2. Разделение сбора метрик и анализа

**Collectors** собирают метрики — stateful во время обхода одного файла:
```
AST → Collector.visit() → MetricBag
```

**Rules** анализируют метрики — полностью stateless:
```
MetricRepository → Rule.analyze() → Violation[]
```

**Преимущества:**
- Метрики считаются один раз, используются многими правилами
- Легко комбинировать метрики (MI = f(Halstead, LOC, Comments))
- Метрики доступны для отчётов независимо от violations
- Упрощается параллелизация (collectors независимы)

### 3. Единый проход AST

CompositeCollector объединяет visitors всех коллекторов:

```
AST ──► NodeTraverser ──► CompositeCollector ──► [Visitor₁, Visitor₂, ...]
                                                      │          │
                                              Collector₁.collect  Collector₂.collect
```

### 4. Стратегии определения namespace

| Стратегия | Описание | Скорость |
|-----------|----------|----------|
| PSR-4 | По структуре каталогов из composer.json | Мгновенно |
| Tokenizer | Парсинг первых токенов файла | Быстро |
| Chain | PSR-4 → Tokenizer fallback | Оптимально |

ChainNamespaceDetector сохраняется для расширяемости (config-based, cached и др.).

### 5. Dependency Injection

Symfony DI с `#[AutowireIterator]` (Symfony 6.1+):
```php
public function __construct(
    #[AutowireIterator('aimd.collector')]
    private iterable $collectors,

    #[AutowireIterator('aimd.rule')]
    private iterable $rules,
)
```

Теги:
- `aimd.collector` — коллекторы метрик
- `aimd.rule` — правила анализа
- `aimd.formatter` — форматтеры вывода

CompilerPass остаётся для сложной логики (настройка опций правил).

### 6. Расширяемость через интерфейсы

| Компонент | Интерфейс | Расширение |
|-----------|-----------|------------|
| Коллекторы | `MetricCollectorInterface` | Новые метрики (Halstead, Coupling) |
| Правила | `RuleInterface` | Новые проверки кода |
| Форматтеры | `FormatterInterface` | JSON, Checkstyle, etc. |
| Discovery | `FileDiscoveryInterface` | Git, stdin, filters |
| Namespace | `NamespaceDetectorInterface` | Кастомные маппинги |
| Конфигурация | `ConfigLoaderInterface` | PHP, JSON loaders |
| Фильтры | `ViolationFilterInterface` | Baseline, suppression |

## Подготовка к параллелизации

Архитектура оптимизирована для будущей параллельной обработки.

### Почему параллелизация нужна только для Phase 1

| Фаза | Операции | Сложность | % времени |
|------|----------|-----------|-----------|
| **Collection** | Парсинг AST, обход visitors | O(n × AST_size) | **85-95%** |
| Aggregation | Группировка, avg/sum/max | O(classes) | ~2-5% |
| Analysis | Итерация + сравнения | O(methods) | ~1-3% |
| Reporting | Форматирование строк | O(violations) | <1% |

**Парсинг AST — узкое место:**
- Чтение файла с диска (I/O)
- Лексический анализ (токенизация)
- Синтаксический анализ (построение дерева)
- Аллокация тысяч объектов Node

**Phases 2-4 — тривиальные операции (однопоточные):**
- Aggregation: арифметика над готовыми числами (миллисекунды даже для 10K классов)
- Analysis: итерация по HashMap + сравнение int с threshold
- Reporting: конкатенация строк

**Почему агрегация однопоточная:** Параллельная агрегация требует fork overhead (25-80ms), что съедает выигрыш для типичных PHP-проектов (<2M LOC, <200ms агрегации). Параллелизация оправдана только для кодовых баз >5M LOC, которые редко встречаются в PHP.

### Pipeline параллелизации

```
┌─────────────────────────────────────────────────────────────────────────┐
│  Sequential: Discovery + Cache Check + Chunking                         │
├─────────────────────────────────────────────────────────────────────────┤
│  files[] = discover(paths)                                              │
│  cacheStatus[] = checkCache(files)     // file_exists — микросекунды   │
│  chunks[] = balanceByWeight(files)     // uncached = тяжёлые           │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  Parallel: Collection (Phase 1) — единственная параллельная фаза       │
├─────────────────────────────────────────────────────────────────────────┤
│  Worker 1              Worker 2              Worker N                   │
│  ┌─────────────┐       ┌─────────────┐       ┌─────────────┐           │
│  │ parse/cache │       │ parse/cache │       │ parse/cache │           │
│  │ collect()   │       │ collect()   │       │ collect()   │           │
│  └─────────────┘       └─────────────┘       └─────────────┘           │
│        │                     │                     │                    │
│        ▼                     ▼                     ▼                    │
│  MetricBag[]           MetricBag[]           MetricBag[]               │
└─────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│  Sequential: Phases 2-4 — быстрые, параллелизация не требуется         │
├─────────────────────────────────────────────────────────────────────────┤
│  repository.addAll(workerMetrics[])    // простое сложение массивов    │
│  aggregator.aggregate(repository)      // O(n) арифметика              │
│  violations = rules.analyze(context)   // O(n) сравнения               │
│  output = formatter.format(result)     // O(violations) строки         │
└─────────────────────────────────────────────────────────────────────────┘
```

### Что обеспечивает параллелизацию Collection

- **Collectors stateless per-file** — каждый файл обрабатывается независимо
- **MetricBag serializable** — можно передавать между процессами
- **Балансировка по cache status** — uncached файлы (тяжёлые) распределяются равномерно
- **Нет shared state** — воркеры не конкурируют за ресурсы

## Пороговые значения по умолчанию

### Complexity Rule

**Method-level (cyclomatic complexity):**

| Уровень | Значение | Описание |
|---------|----------|----------|
| OK | < 10 | Простой код |
| Warning | 10–20 | Требует внимания |
| Error | > 20 | Слишком сложный |

**Class-level (max method CCN):**

| Уровень | Значение | Описание |
|---------|----------|----------|
| OK | < 30 | Нормальный класс |
| Warning | 30–50 | Есть сложные методы |
| Error | > 50 | Требуется рефакторинг |

### Namespace Size

| Уровень | Значение | Описание |
|---------|----------|----------|
| OK | ≤ 10 | Нормально |
| Warning | 11–15 | Namespace растёт |
| Error | > 15 | Требуется декомпозиция |

## Планируемые расширения

### Иерархическая агрегация

```yaml
aggregation:
  prefixes:
    - App\Domain           # Весь домен
    - App\Infrastructure   # Вся инфраструктура
  auto_depth: 2            # Автоматически по глубине
```

### Baseline

```php
interface ViolationFilterInterface {
    public function shouldInclude(Violation $violation): bool;
}
// BaselineFilter — исключает known violations из baseline файла
```

### Suppression

```php
// @aimd-ignore cyclomatic-complexity
// @aimd-ignore-next-line
```

### Дополнительные форматы вывода

- JSON — для CI/CD и IDE интеграций
- Checkstyle XML — для совместимости
- GitLab Code Quality — для MR reports

## Связанные документы

- [Core](CORE.md) — контракты и примитивы
- [Metrics](METRICS.md) — коллекторы метрик
- [Rules](RULES.md) — реализации правил
- [Analysis](ANALYSIS.md) — оркестрация анализа
- [Reporting](REPORTING.md) — форматирование вывода
- [Configuration](CONFIGURATION.md) — система конфигурации
- [Infrastructure](INFRASTRUCTURE.md) — CLI, DI и парсер
- [Caching](CACHING.md) — кеширование AST и метрик
