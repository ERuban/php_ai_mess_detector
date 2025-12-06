# Чеклист реализации AI Mess Detector

Координация работы между сессиями Claude Code.

---

## Этап 1: Core (sequential, main)

**Ветка:** `main`
**Блокирует:** все остальные этапы

### Задачи

- [x] Severity enum
- [x] RuleCategory enum
- [x] SymbolType enum
- [x] Location VO
- [x] SymbolPath VO + тесты `toCanonical()`
- [x] Violation VO + тесты `getFingerprint()`
- [x] MetricBag VO + тесты `merge()`
- [x] AggregatedMetrics VO
- [x] MethodInfo, ClassInfo, ClassType
- [x] MetricCollectorInterface
- [x] MetricRepositoryInterface + SymbolInfo
- [x] RuleInterface, RuleOptionsInterface, AnalysisContext
- [x] FileParserInterface
- [x] NamespaceDetectorInterface
- [x] ViolationFilterInterface
- [x] ParseException

### DoD

```bash
composer phpstan  # level 8, 0 errors
composer test     # Core tests pass
```

### Коммит

```bash
git add -A && git commit -m "feat(core): implement core contracts and value objects"
```

---

## Этап 2: Параллельная реализация (5 веток)

**Старт:** после merge этапа 1 в `main`
**Блокирует:** этап 3

### 2.1 Infrastructure/Ast

**Ветка:** `feature/ast`

```bash
git checkout main && git pull && git checkout -b feature/ast
```

#### Задачи

- [x] PhpFileParser
- [x] Unit-тесты PhpFileParser

#### DoD

```bash
composer phpstan && composer test -- --filter=Ast
```

#### Коммит

```bash
git add -A && git commit -m "feat(ast): implement PhpFileParser"
```

---

### 2.2 Metrics

**Ветка:** `feature/metrics`

```bash
git checkout main && git pull && git checkout -b feature/metrics
```

#### Задачи

- [x] AbstractCollector
- [x] CyclomaticComplexityVisitor
- [x] CyclomaticComplexityCollector + тесты
- [x] ClassCountCollector + тесты
- [x] LocCollector + тесты

#### DoD

```bash
composer phpstan && composer test -- --filter=Metrics
```

#### Коммит

```bash
git add -A && git commit -m "feat(metrics): implement metric collectors"
```

---

### 2.3 Rules

**Ветка:** `feature/rules`

```bash
git checkout main && git pull && git checkout -b feature/rules
```

#### Задачи

- [x] AbstractRule
- [x] ComplexityRule (hierarchical: method + class levels)
- [x] ComplexityOptions, MethodComplexityOptions, ClassComplexityOptions
- [x] NamespaceSizeOptions
- [x] NamespaceSizeRule + тесты

#### DoD

```bash
composer phpstan && composer test -- --filter=Rules
```

#### Коммит

```bash
git add -A && git commit -m "feat(rules): implement analysis rules"
```

---

### 2.4 Reporting

**Ветка:** `feature/reporting`

```bash
git checkout main && git pull && git checkout -b feature/reporting
```

#### Задачи

- [x] FormatterInterface
- [x] FormatterRegistryInterface
- [x] FormatterRegistry
- [x] TextFormatter + тесты
- [x] Report, ReportBuilder

#### DoD

```bash
composer phpstan && composer test -- --filter=Reporting
```

#### Коммит

```bash
git add -A && git commit -m "feat(reporting): implement formatters"
```

---

### 2.5 Configuration

**Ветка:** `feature/configuration`

```bash
git checkout main && git pull && git checkout -b feature/configuration
```

#### Задачи

- [x] AnalysisConfiguration
- [x] ConfigLoaderInterface
- [x] YamlConfigLoader + тесты
- [x] RuleOptionsFactory

#### DoD

```bash
composer phpstan && composer test -- --filter=Configuration
```

#### Коммит

```bash
git add -A && git commit -m "feat(configuration): implement config loading"
```

---

## Этап 3: Merge параллельных веток

**Порядок merge** (любой, конфликтов в src/ не будет):

```bash
git checkout main
git merge feature/ast --no-ff -m "merge: ast"
git merge feature/metrics --no-ff -m "merge: metrics"
git merge feature/rules --no-ff -m "merge: rules"
git merge feature/reporting --no-ff -m "merge: reporting"
git merge feature/configuration --no-ff -m "merge: configuration"
```

### DoD после merge

```bash
composer check  # tests + phpstan + deptrac
```

---

## Этап 4: Analysis (sequential, main)

**Ветка:** `main`
**Старт:** после этапа 3

### Задачи

- [x] FileDiscoveryInterface
- [x] FinderFileDiscovery + тесты
- [x] Psr4NamespaceDetector + тесты
- [x] TokenizerNamespaceDetector + тесты
- [x] ChainNamespaceDetector
- [x] CompositeCollector + тесты
- [x] InMemoryMetricRepository + тесты
- [x] MetricAggregator + тесты
- [x] AnalysisContext (обновлён)
- [x] AnalysisResult
- [x] Analyzer + integration тесты

### DoD

```bash
composer check  # ✅ passed
```

### Коммит

```bash
git add -A && git commit -m "feat(analysis): implement analysis orchestration"
```

---

## Этап 5: Infrastructure/Console (sequential, main)

**Ветка:** `main`
**Старт:** после этапа 4

### Задачи

- [x] CacheInterface, FileCache, CacheKeyGenerator
- [x] CachedFileParser
- [x] FileParserFactory
- [x] ContainerFactory
- [x] CollectorCompilerPass
- [x] RuleCompilerPass
- [x] FormatterCompilerPass
- [x] Application
- [x] CliOptionsParser
- [x] AnalyzeCommand
- [x] bin/aimd
- [x] E2E тесты (integration tests cover CLI usage)

### DoD

```bash
composer check  # ✅ passed
./bin/aimd analyze src/  # ✅ работает
```

### Финальный коммит

```bash
git add -A && git commit -m "feat(console): implement CLI application"
```

---

## Быстрый старт сессии

### Новая сессия для параллельной ветки

```
Реализуй [домен] согласно /docs/[DOCUMENT].md

Ветка: feature/[name]
Чеклист: IMPLEMENTATION_CHECKLIST.md, этап 2.[N]

После завершения:
1. composer phpstan && composer test -- --filter=[Domain]
2. Коммит
3. Отметь выполненные задачи в чеклисте
```

### Продолжение работы в main

```
Продолжи реализацию согласно IMPLEMENTATION_CHECKLIST.md

Текущий этап: [N]
Последний коммит: [описание]
```

---

## Статус

| Этап | Статус | Ветка | Исполнитель |
|------|--------|-------|-------------|
| 1. Core | ✅ done | main | Claude |
| 2.1 Ast | ✅ done | feature/ast | Claude |
| 2.2 Metrics | ✅ done | feature/metrics | Claude |
| 2.3 Rules | ✅ done | feature/rules | Claude |
| 2.4 Reporting | ✅ done | feature/reporting | Claude |
| 2.5 Configuration | ✅ done | feature/configuration | Claude |
| 3. Merge | ✅ done | main | Claude |
| 4. Analysis | ✅ done | main | Claude |
| 5. Console | ✅ done | main | Claude |

**Легенда:** ⏳ pending | 🔄 in progress | ✅ done | ❌ blocked

---

## Этап 6: Hierarchical Rules Architecture ✅

**Дата:** 2025-12-06
**План:** `docs/plans/HIERARCHICAL_RULES_PLAN.md`

### Выполнено

- [x] `RuleLevel` enum (Method, Class_, Namespace_)
- [x] `HierarchicalRuleInterface`, `HierarchicalRuleOptionsInterface`
- [x] `LevelOptionsInterface` для опций уровня
- [x] `Violation` с `?RuleLevel $level`
- [x] `AnalysisConfiguration::isRuleLevelEnabled()` с точечной нотацией
- [x] `MetricAggregator` — агрегация `methodCount` для class-level
- [x] `RuleExecutor` — поддержка hierarchical rules
- [x] `ComplexityRule` (method + class levels)
- [x] CLI точечная нотация (`--disable-rule=complexity.class`)
- [x] `aimd.yaml.dist` — дефолтный конфиг
- [x] Документация обновлена

### Осталось (опционально)

- [x] E2E тест: `bin/aimd analyze src/ --disable-rule=complexity.class`
- [x] Fix: dot notation expansion в `RuleOptionsFactory` для CLI опций
- [x] Миграция `NamespaceSizeRule` → `SizeRule` (hierarchical, class + namespace levels)
