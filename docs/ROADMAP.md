# Roadmap: Coupling Metrics + Improvements

**Создан:** 2025-12-07
**Цель:** Последовательная реализация PLAN-002 и IMPROVEMENT_PLAN

---

## Граф зависимостей

```
IMPROVEMENT #6 (MetricBag immutable)
         │
         ▼
    PLAN-002 Phase 1-3 (Core contracts)
         │
         ▼
    PLAN-002 Phase 4-6 (Implementation)
         │
         ▼
    PLAN-002 Phase 7-8 (Integration + Tests)
         │
         ├────────────────────────┐
         ▼                        ▼
  IMPROVEMENT #1-5          IMPROVEMENT #7-22
  (Critical fixes)          (Enhancements)
```

---

## Phase 0: Prerequisites (из IMPROVEMENT_PLAN) ✅

> **Блокер для PLAN-002** — MetricBag должен быть immutable до начала работы над coupling metrics.

- [x] **#6** Сделать MetricBag immutable
  - Файл: `src/Core/Metric/MetricBag.php`
  - Заменить `set()` на `with()`, вернуть `self`
  - Обновить все использования `$bag->set()` → `$bag = $bag->with()`
  - Тесты: обновить существующие тесты MetricBag
  - DoD: `composer check` проходит

---

## Phase 1: Core Contracts (PLAN-002) ✅

> Новые контракты в слое Core. Зависимости: ничего.

- [x] **1.1** Создать `DependencyType` enum
  - Файл: `src/Core/Dependency/DependencyType.php`
  - 14 типов зависимостей (Extends, Implements, Use, ...)
  - DoD: enum создан, PHPStan проходит

- [x] **1.2** Создать `Dependency` VO
  - Файл: `src/Core/Dependency/Dependency.php`
  - Поля: sourceClass, targetClass, type, location
  - DoD: VO создан с readonly properties

- [x] **1.3** Создать `DependencyGraphInterface`
  - Файл: `src/Core/Dependency/DependencyGraphInterface.php`
  - Методы: getClassDependencies(), getClassDependents(), getNamespaceCe/Ca()
  - DoD: интерфейс определён

- [x] **1.4** Создать `StringSet` utility
  - Файл: `src/Core/Util/StringSet.php`
  - Методы: add(), contains(), count(), toArray()
  - DoD: utility создан с unit-тестами

- [x] **1.5** Создать `MetricRepositoryInterface` в Core
  - Файл: `src/Core/Metric/MetricRepositoryInterface.php`
  - Методы: add(), get(), all(), forSymbolType(), getNamespaces()
  - DoD: интерфейс в Core, InMemoryMetricRepository implements его
  - *Примечание: уже существовал до этой сессии*

- [x] **1.6** Создать `GlobalContextCollectorInterface`
  - Файл: `src/Core/Metric/GlobalContextCollectorInterface.php`
  - Методы: getName(), requires(), calculate(), provides(), getMetricDefinitions()
  - DoD: интерфейс определён

- [x] **1.7** Создать `DependencyCollectorInterface`
  - Файл: `src/Core/Dependency/DependencyCollectorInterface.php`
  - Методы: collectFromFile(), getAllDependencies(), reset()
  - DoD: интерфейс определён

**Checkpoint:** `composer phpstan && composer deptrac` ✅

---

## Phase 2: Dependency Collection (PLAN-002) ✅

> Сбор зависимостей из AST. Зависимости: Phase 1.

- [x] **2.1** Создать `DependencyResolver`
  - Файл: `src/Analysis/Dependency/DependencyResolver.php`
  - Резолвит короткие имена в FQN через use statements
  - DoD: unit-тесты на резолвинг

- [x] **2.2** Создать `DependencyVisitor`
  - Файл: `src/Analysis/Dependency/DependencyVisitor.php`
  - Обрабатывает все 14 типов зависимостей
  - Включая DNFType (PHP 8.2)
  - DoD: unit-тесты на каждый тип

- [x] **2.3** Создать `DependencyCollector`
  - Файл: `src/Analysis/Dependency/DependencyCollector.php`
  - Implements `DependencyCollectorInterface`
  - Хранит Dependency[] в памяти (не в MetricBag!)
  - DoD: integration test с реальным файлом

**Checkpoint:** `composer test -- --filter=Dependency` ✅

---

## Phase 3: Dependency Graph (PLAN-002) ✅

> Построение графа и предвычисление метрик. Зависимости: Phase 2.

- [x] **3.1** Создать `DependencyGraph`
  - Файл: `src/Analysis/Dependency/DependencyGraph.php`
  - Implements `DependencyGraphInterface`
  - Индексы: bySource, byTarget
  - DoD: unit-тесты на запросы

- [x] **3.2** Создать `DependencyGraphBuilder`
  - Файл: `src/Analysis/Dependency/DependencyGraphBuilder.php`
  - Строит граф из Dependency[]
  - Предвычисляет namespace Ce/Ca с StringSet
  - DoD: тест на namespace aggregation

**Checkpoint:** `composer test -- --filter=Dependency` ✅

---

## Phase 4: Global Collectors (PLAN-002) ✅

> Коллекторы метрик связанности. Зависимости: Phase 3.

- [x] **4.1** Создать `CouplingCollector`
  - Файл: `src/Metrics/Coupling/CouplingCollector.php`
  - Метрики: ca, ce, instability (class + namespace)
  - requires(): [] (базовый коллектор)
  - DoD: unit-тесты на формулы

- [x] **4.2** Создать `AbstractnessCollector`
  - Файл: `src/Metrics/Coupling/AbstractnessCollector.php`
  - Метрики: abstractness (namespace)
  - requires(): ['classCount.sum', 'abstractClassCount.sum', 'interfaceCount.sum']
  - DoD: unit-тесты

- [x] **4.3** Создать `DistanceCollector`
  - Файл: `src/Metrics/Coupling/DistanceCollector.php`
  - Метрики: distance (namespace)
  - requires(): ['instability', 'abstractness']
  - DoD: unit-тесты

**Checkpoint:** `composer test -- --filter=Coupling` ✅

---

## Phase 5: Orchestration (PLAN-002) ✅

> Интеграция в pipeline. Зависимости: Phase 4.

- [x] **5.1** Создать `GlobalCollectorSorter`
  - Файл: `src/Analysis/Collector/GlobalCollectorSorter.php`
  - Топологическая сортировка (Kahn's algorithm)
  - Детекция циклов
  - Файл: `src/Analysis/Exception/CyclicDependencyException.php`
  - DoD: тесты на сортировку и циклы

- [x] **5.2** Модифицировать `Analyzer`
  - Добавить Phase 1.5 (build graph) после collection
  - Добавить Phase 2.5 (global collectors) после aggregation
  - Inject DependencyCollector + GlobalContextCollector[]
  - Файл: `src/Core/Dependency/EmptyDependencyGraph.php` (для null case)
  - DoD: integration test end-to-end

- [x] **5.3** Обновить `ContainerFactory`
  - Зарегистрировать DependencyCollector, CouplingCollector, AbstractnessCollector, DistanceCollector
  - Добавить GlobalCollectorCompilerPass для GlobalContextCollector
  - DoD: DI работает

**Checkpoint:** `composer check` ✅

---

## Phase 6: Rules (PLAN-002) ✅

> Правила на основе coupling metrics. Зависимости: Phase 5.

- [x] **6.1** Создать `CouplingRule`
  - Файл: `src/Rules/Coupling/CouplingRule.php`
  - Проверяет instability thresholds (class + namespace levels)
  - Options: ClassCouplingOptions, NamespaceCouplingOptions
  - DoD: unit-тесты

- [x] **6.2** Создать `DistanceRule`
  - Файл: `src/Rules/Coupling/DistanceRule.php`
  - Проверяет distance from main sequence (namespace level)
  - Options: DistanceOptions
  - DoD: unit-тесты

- [x] **6.3** Обновить документацию
  - Добавить coupling metrics в METRICS.md
  - Добавить coupling rules в RULES.md
  - DoD: документация актуальна

- [x] **6.4** Расширить `Violation::$metricValue` до `int|float|null`
  - Файл: `src/Core/Violation/Violation.php`
  - Необходимо для float-метрик (instability, distance)

**Checkpoint:** `composer check` ✅

---

## Phase 7: Integration Tests (PLAN-002) ✅

> E2E тесты всего pipeline. Зависимости: Phase 6.

- [x] **7.1** Создать fixture проект
  - Директория: `tests/Fixtures/CouplingProject/`
  - Классы с разными паттернами зависимостей
  - Известные значения Ca/Ce/I/A/D (EntityInterface, AbstractEntity, User, Order, UserService, OrderService, StandaloneClass)

- [x] **7.2** Написать integration tests
  - Файл: `tests/Integration/CouplingMetricsTest.php`
  - Тесты: сбор → граф → метрики → правила
  - 4 теста: class metrics, namespace metrics, violations, file count
  - DoD: все assertions проходят

- [x] **7.3** Smoke test CLI
  - `bin/aimd analyze tests/Fixtures/CouplingProject/`
  - CLI работает: "7 files analyzed, 0 skipped"
  - DoD: CLI работает

- [x] **7.4** Добавить abstractClassCount в ClassCountCollector
  - Метрика требуется для AbstractnessCollector
  - Обновлён ClassCountVisitor + ClassCountCollector
  - DoD: тесты проходят

**Checkpoint:** `composer check` ✅ — PLAN-002 завершён

---

## Phase 8: Critical Fixes (из IMPROVEMENT_PLAN)

> Критические исправления. Можно делать параллельно с Phase 7.

- [x] **#1** Заменить `\assert()` на instanceof в Rules
  - Файлы: ComplexityRule, SizeRule, MaintainabilityRule, InheritanceRule, LcomRule
  - Заменено на: throw InvalidArgumentException в конструкторе, instanceof check в analyze методах
  - DoD: нет assert() в Rules ✅

- [x] **#2** Добавить unit-тесты для MaintainabilityRule
  - Файл: `tests/Unit/Rules/Maintainability/MaintainabilityRuleTest.php`
  - 21 test case (getName, getDescription, getCategory, requires, options, thresholds, etc.)
  - DoD: тесты проходят ✅

- [x] **#3** Добавить unit-тесты для InheritanceRule
  - Файл: `tests/Unit/Rules/Structure/InheritanceRuleTest.php`
  - 21 test case (getName, getDescription, getCategory, requires, options, thresholds, etc.)
  - DoD: тесты проходят ✅

- [x] **#4** Добавить unit-тесты для LcomRule
  - Файл: `tests/Unit/Rules/Structure/LcomRuleTest.php`
  - 21 test case (getName, getDescription, getCategory, requires, options, thresholds, etc.)
  - DoD: тесты проходят ✅

- [x] **#5** Исправить MaintainabilityIndexCollector — использовать реальный LOC
  - Файл: `src/Metrics/Maintainability/MaintainabilityIndexCollector.php`
  - HalsteadVisitor теперь вычисляет methodLoc (endLine - startLine + 1)
  - MaintainabilityIndexCollector использует реальный methodLoc вместо эвристики
  - DoD: использует реальный LOC ✅

**Checkpoint:** `composer check` ✅ — Phase 8 завершён

---

## Phase 9: Enhancements (из IMPROVEMENT_PLAN) ✅

> Улучшения. Низкий приоритет, можно делать по мере возможности.

### Оптимизации
- [x] **#7** Оптимизировать CompositeCollector.applyDerivedCollectors()
  - Создан индекс метрик по FQN за один проход O(M) вместо O(N × M)
  - Добавлен `MetricBag::fromArray()` для эффективного создания
  - DoD: тесты проходят, производительность улучшена ✅

### Форматтеры
- [x] **#8** Реализовать JsonFormatter
  - Файл: `src/Reporting/Formatter/JsonFormatter.php`
  - PHPMD-совместимый JSON с violations, summary, timestamp
  - DoD: unit-тесты проходят ✅

- [x] **#9** Реализовать CheckstyleFormatter
  - Файл: `src/Reporting/Formatter/CheckstyleFormatter.php`
  - Checkstyle XML формат для CI систем
  - DoD: unit-тесты проходят ✅

### Error Handling
- [x] **#10** Добавить error handling в AnalyzeCommand
  - try-catch для ConfigLoadException, ConflictingCliAliasException, InvalidArgumentException
  - Verbose mode показывает stack trace
  - DoD: ошибки корректно обрабатываются ✅

- [x] **#11** Добавить валидацию структуры YAML конфига
  - Файл: `src/Configuration/Loader/YamlConfigLoader.php`
  - Проверка корневых ключей, rules, cache, namespace, aggregation, list полей
  - Добавлен `ConfigLoadException::invalidStructure()`
  - DoD: unit-тесты проходят ✅

- [x] **#15** Заменить silent failure на exception в FileCache.set()
  - Файл: `src/Infrastructure/Cache/FileCache.php`
  - Создан: `src/Infrastructure/Cache/CacheWriteException.php`
  - CachedFileParser перехватывает CacheWriteException (кеш не ломает парсинг)
  - DoD: unit-тесты проходят ✅

- [ ] **#14** Добавить логирование ParseException в Analyzer
  - Отложено: требует PSR Logger зависимости
  - Информация о skipped файлах уже учитывается в результатах

### Fixes
- [x] **#12** Исправить LcomVisitor для обработки traits
  - Файл: `src/Metrics/Structure/LcomVisitor.php`
  - Traits исключены из расчёта LCOM (не имеет смысла для traits)
  - Обновлён тест: `testTraitIsIgnored` проверяет что traits игнорируются
  - DoD: тесты проходят ✅

- [x] **#13** Добавить валидацию FQN в Analyzer
  - Файл: `src/Analysis/Analyzer.php`
  - Добавлен метод `isValidMethodFqn()` с regex валидацией
  - DoD: тесты проходят ✅

### Polish
- [x] **#16** Валидация имён форматтеров в FormatterRegistry
  - Файл: `src/Reporting/Formatter/FormatterRegistry.php`
  - Выбрасывает InvalidArgumentException для пустых имён
  - DoD: ✅

- [x] **#17** Валидация в ReportBuilder
  - Файл: `src/Reporting/ReportBuilder.php`
  - Валидация отрицательных значений для filesAnalyzed, filesSkipped, duration
  - DoD: ✅

- [x] **#18** Сделать SymbolPath::filePath public
  - Файл: `src/Core/Violation/SymbolPath.php`
  - Изменено с private на public
  - DoD: ✅

- [x] **#19** Улучшить детекцию версии php-parser
  - Файл: `src/Infrastructure/Cache/CacheKeyGenerator.php`
  - Пытается получить точную версию из vendor/composer/installed.php
  - Fallback на детекцию по классам
  - DoD: ✅

- [x] **#21** Документация по форматтерам
  - Файл: `docs/REPORTING.md`
  - Добавлена секция "Добавление нового форматтера"
  - DoD: ✅

- [x] **#22** Добавить Severity::displayName()
  - Файл: `src/Core/Violation/Severity.php`
  - Добавлен метод displayName() для человекочитаемого имени
  - DoD: ✅

- [ ] **#20** Рефакторинг ContainerFactory.registerRules()
  - Отложено: текущая реализация достаточно чистая

**Checkpoint:** `composer check` ✅ — Phase 9 завершена

---

## Метрики успеха

После завершения всех фаз:

- [x] `composer check` проходит (tests + phpstan + deptrac)
- [x] Coupling metrics работают end-to-end
- [x] Все Rules имеют unit-тесты (ComplexityRule, SizeRule, MaintainabilityRule, InheritanceRule, LcomRule, CouplingRule, DistanceRule)
- [x] JSON и Checkstyle форматтеры работают
- [x] Документация актуальна (REPORTING.md обновлён)
- [x] Покрытие тестами > 80% (87.2% statements, 85.7% elements)

---

## Continuation Prompt Template

При старте новой сессии:

```
Продолжаю работу по docs/ROADMAP.md.

Текущая фаза: Phase N
Последняя выполненная задача: X.Y
Следующая задача: X.Z

Контекст:
- [краткое описание состояния]
- [блокеры если есть]
```
