# Analysis — Оркестрация анализа

## Обзор

Analysis — оркестратор статического анализа. Реализует четырёхфазный pipeline:
1. **Collection** — сбор метрик (параллелизуемая)
2. **Aggregation** — агрегация по namespace/module
3. **Analysis** — генерация violations
4. **Reporting** — формирование отчёта

## Структура

```
Analysis/
├── Analyzer.php                         # Главный оркестратор
├── AnalysisResult.php                   # Результат анализа
│
├── Discovery/                           # Поиск файлов
│   ├── FileDiscoveryInterface.php
│   └── FinderFileDiscovery.php
│
├── Namespace_/                          # Определение namespace
│   ├── Psr4NamespaceDetector.php
│   ├── TokenizerNamespaceDetector.php
│   └── ChainNamespaceDetector.php
│
├── Collector/                           # Сбор метрик
│   └── CompositeCollector.php
│
├── Aggregator/                          # Агрегация метрик
│   └── MetricAggregator.php
│
└── Repository/                          # Хранение метрик
    └── InMemoryMetricRepository.php
```

---

## Analyzer

Главный оркестратор — координирует все фазы анализа.

**Зависимости:**
- `FileDiscoveryInterface` — поиск файлов
- `FileParserInterface` — парсинг AST
- `NamespaceDetectorInterface` — определение namespace
- `iterable<MetricCollectorInterface>` — коллекторы метрик
- `iterable<RuleInterface>` — правила анализа
- `MetricAggregator` — агрегация

**Публичный API:**
- `analyze(string|array $paths): AnalysisResult`

### Алгоритм analyze()

**Phase 1: Collection**
1. Discovery файлов через `FileDiscoveryInterface`
2. Для каждого файла:
   - Парсинг AST (с кешированием)
   - Определение namespace
   - Обход AST через `CompositeCollector`
   - Сбор `MetricBag` для файла/классов/методов
3. Сохранение метрик в `MetricRepository`

**Phase 2: Aggregation**
1. Группировка метрик по namespace
2. Расчёт агрегированных метрик (avg, sum, max, count)
3. Построение иерархии модулей (если настроено)
4. Агрегация на уровне проекта

**Phase 3: Analysis**
1. Создание `AnalysisContext` с `MetricRepository`
2. Для каждого правила:
   - Проверка `isEnabled()`
   - Вызов `analyze(context)`
   - Сбор violations

**Phase 4: Reporting**
1. Формирование `AnalysisResult`
2. Передача форматтеру (вне Analyzer)

---

## AnalysisContext

Контекст для правил — предоставляет доступ к метрикам.

> **Расположение:** `Core/Rule/AnalysisContext.php`

**Поля:**
- `metrics: MetricRepositoryInterface` — репозиторий метрик
- `ruleOptions: array<string, RuleOptionsInterface>` — опции правил по имени

Правила используют `metrics` для получения данных и генерации violations.

---

## AnalysisResult

Результат анализа.

**Поля:**
- `violations: array<Violation>`
- `filesAnalyzed: int`
- `filesSkipped: int` — файлы с ошибками парсинга
- `duration: float`
- `metrics: MetricRepositoryInterface` — для отчётов по метрикам

**Методы:**
- `hasErrors(): bool`
- `hasWarnings(): bool`
- `getExitCode(): int` — 0/1/2
- `merge(self $other): self` — для параллелизации

---

## Discovery

### FileDiscoveryInterface

**Методы:**
- `discover(string|array $paths): iterable<SplFileInfo>`

### FinderFileDiscovery

Реализация через Symfony Finder:
- Ищет `*.php` в указанных путях
- Сортирует по имени для предсказуемости
- Возвращает Generator для экономии памяти

---

## Определение Namespace

### Psr4NamespaceDetector

Основная стратегия — по структуре каталогов из `composer.json`.

**Конструктор:** `__construct(string $composerJsonPath)`

**Алгоритм:**
1. Загрузка маппинга из `autoload` + `autoload-dev`
2. Сортировка по длине пути (специфичные первыми)
3. Поиск подходящего prefix по realpath файла
4. Вычисление namespace из относительного пути

### TokenizerNamespaceDetector

Fallback — парсинг токенов файла.

**Алгоритм:**
1. Чтение первых 4KB файла
2. Токенизация через `token_get_all()`
3. Поиск `T_NAMESPACE`, сбор до `;` или `{`

### ChainNamespaceDetector

Chain of Responsibility — пробует детекторы по порядку.

**Конструктор:** `__construct(array $detectors)`

**Поведение:**
- Возвращает первый непустой результат
- Игнорирует исключения отдельных детекторов
- Сохраняется для расширяемости (config-based, cached)

---

## Collector

### CompositeCollector

Объединяет visitors всех коллекторов для единого прохода AST.

**Зависимости:**
- `iterable<MetricCollectorInterface>` — коллекторы

**Методы:**
- `collect(SplFileInfo $file, array $ast, string $namespace): MetricBag`
- `reset(): void`

**Алгоритм collect():**
1. Создание NodeTraverser
2. Добавление visitors всех коллекторов
3. Обход AST
4. Сбор MetricBag от каждого коллектора
5. Merge всех MetricBag в один

---

## Aggregator

### MetricAggregator

Агрегирует метрики по уровням иерархии на основе `MetricDefinition` от коллекторов.
**Не содержит хардкода имён метрик** — полностью generic.

**Зависимости:**
- `iterable<MetricCollectorInterface>` — для получения MetricDefinitions

**Методы:**
- `aggregate(InMemoryMetricRepository $repository): void`

**Алгоритм (Self-Aggregating Metrics):**

1. Сбор всех `MetricDefinition` от коллекторов
2. **Phase 1: Method → Class**
   - Группировка методов по классам
   - Для каждого класса: применение стратегий из `aggregations[Class_]`
   - Результат: `ccn.sum`, `ccn.avg`, `ccn.max` в MetricBag класса
3. **Phase 2: File/Class → Namespace**
   - Для метрик с `collectedAt=File`: читаем из File-символов
   - Для метрик с `collectedAt=Method`: читаем агрегированные значения из Class-символов
   - Применение стратегий из `aggregations[Namespace_]`
   - Результат: `loc.sum`, `classCount.sum`, `ccn.avg` в MetricBag namespace
4. **Phase 3: Namespace → Project**
   - Аналогично Phase 2, но по всем namespace
   - Результат: project-level MetricBag

**Naming convention:**
```
{metric}.{strategy}

Примеры:
- ccn.sum — сумма CCN всех методов
- ccn.avg — среднее CCN
- loc.sum — суммарный LOC
- classCount.sum — количество классов
```

**Граничные случаи:**
- Пустой namespace (0 классов) — пропускается
- Класс без методов — ccn.* не записывается
- Деление на ноль в Average — возвращает 0

---

## Repository

### InMemoryMetricRepository

Реализация `MetricRepositoryInterface` — хранит метрики в памяти.

**Методы записи:**
- `add(SymbolPath $symbol, MetricBag $metrics, string $file, int $line): void`
  - При повторном добавлении для того же символа выполняется merge MetricBag

**Методы чтения:** см. `MetricRepositoryInterface` в CORE.md

**Дополнительные методы:**
- `getNamespaces(): array<string>` — список всех namespace
- `forNamespace(string $namespace): iterable<SymbolInfo>` — символы в namespace

**Примечание:** Все уровни (Method, Class, File, Namespace, Project) хранят `MetricBag`.

**Ограничения:** Для больших проектов (>100K LOC) может потребоваться много памяти.

### SqliteMetricRepository [PLANNED]

> **Статус:** Не реализован. Раздел описывает планируемую функциональность.

Альтернативная реализация для больших проектов — хранит метрики в SQLite.

**Преимущества:**
- Минимальное потребление памяти
- Поддержка проектов любого размера

**Компромисс:** Дополнительный I/O overhead (~10-20% медленнее на средних проектах).

### MetricRepositoryFactory [PLANNED]

> **Статус:** Не реализован. Раздел описывает планируемую функциональность.

Автоматический выбор реализации на основе размера проекта.

**Методы:**
- `create(int $estimatedFiles): MetricRepositoryInterface`

**Алгоритм:**
```php
public function create(int $estimatedFiles): MetricRepositoryInterface
{
    // Эвристика: ~10KB метрик на файл, лимит 70% от memory_limit
    $memoryLimit = $this->parseMemoryLimit(ini_get('memory_limit'));
    $threshold = (int) ($memoryLimit * 0.7 / 10_000);

    return $estimatedFiles > $threshold
        ? new SqliteMetricRepository($this->cacheDir)
        : new InMemoryMetricRepository();
}
```

**Место вызова:** После `FileDiscovery::discover()`, до Phase 1.

---

## Этапы реализации

### Шаги

1. [ ] FileDiscoveryInterface + FinderFileDiscovery
2. [ ] Psr4NamespaceDetector
3. [ ] TokenizerNamespaceDetector
4. [ ] ChainNamespaceDetector
5. [ ] CompositeCollector
6. [ ] InMemoryMetricRepository
7. [ ] MetricAggregator
8. [ ] AnalysisContext
9. [ ] AnalysisResult
10. [ ] Analyzer
11. [ ] Unit-тесты
12. [ ] Integration-тесты

### Definition of Done

- Analyzer выполняет все 4 фазы
- Метрики доступны через MetricRepository
- Агрегация работает для namespace и project
- Unit-тесты для каждого компонента
- PHPStan level 9 без ошибок

---

## Граничные случаи

- Файл без namespace → global namespace (пустая строка)
- Файлы с ошибками парсинга → логировать, увеличить `filesSkipped`
- Пустая директория → `filesAnalyzed = 0`, пустой результат
- Один файл в namespace → агрегация всё равно выполняется
- Namespace без методов → `avgCyclomaticComplexity = 0`
