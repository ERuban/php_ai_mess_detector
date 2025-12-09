# RFC-001: Реструктуризация модуля Analysis

## Статус
**Completed** — реализовано и задеплоено (2025-12-09)

## Мотивация

### Текущие проблемы

1. **`Analyzer` — God Object** с множеством ответственностей:
   - Оркестрация всех фаз анализа
   - Логика sequential collection (дублируется с ParallelCollector)
   - Регистрация method/class/derived metrics
   - Progress reporting и logging
   - Построение dependency graph

2. **Дублирование кода** между `Analyzer::collectMetricsSequentially()` и `ParallelCollector::processBatch()`:
   - Оба парсят файлы
   - Оба собирают метрики через CompositeCollector
   - Оба извлекают method/class metrics
   - Разная логика cleanup памяти (только в ParallelCollector)

3. **Отсутствует явная абстракция "обработка одного файла"**:
   - Логика размазана между классами
   - Memory cleanup (`unset($ast)` + `gc_collect_cycles()`) только в одном месте

4. **Структура директорий не отражает предметную область**:
   - `Parallel/` содержит и стратегии, и orchestration логику
   - Нет явного разделения по фазам анализа

## Предметная область

Статический анализ кода состоит из фаз:

```
Discovery → Collection → Aggregation → RuleExecution → Reporting
    │            │            │              │
    │            │            │              └─► Violations
    │            │            └─► Aggregated metrics (class, namespace, project)
    │            └─► Raw metrics + Dependencies + Dependency Graph
    └─► List of PHP files
```

### Фазы и их ответственности

| Фаза | Вход | Выход | Ответственность |
|------|------|-------|-----------------|
| **Discovery** | Paths | `list<SplFileInfo>` | Найти PHP файлы для анализа |
| **Collection** | Files | Metrics + Dependencies | Парсинг, сбор метрик и зависимостей |
| **Aggregation** | Raw metrics | Aggregated metrics | Агрегация method→class→namespace→project |
| **RuleExecution** | Metrics | Violations | Применение правил анализа |
| **Reporting** | Violations | Output | Форматирование результатов |

## Целевая архитектура

### Структура директорий

```
src/Analysis/
├── Discovery/                          # Фаза 1: Поиск файлов
│   ├── FileDiscoveryInterface.php      # [существует]
│   └── FinderFileDiscovery.php         # [существует]
│
├── Collection/                         # Фаза 2: Сбор данных
│   ├── FileProcessor.php               # [NEW] Обработка одного файла
│   ├── FileProcessorInterface.php      # [NEW]
│   ├── FileProcessingResult.php        # [MOVE from Parallel/FileCollectionResult]
│   ├── CollectionOrchestrator.php      # [NEW] Координация collection
│   ├── CollectionOrchestratorInterface.php # [NEW]
│   ├── CollectionResult.php            # [NEW]
│   │
│   ├── Metric/                         # Сбор метрик из AST
│   │   ├── CompositeCollector.php      # [MOVE from Collector/]
│   │   └── GlobalCollectorSorter.php   # [MOVE from Collector/]
│   │
│   ├── Dependency/                     # Сбор зависимостей
│   │   ├── DependencyCollector.php     # [MOVE from Dependency/]
│   │   ├── DependencyVisitor.php       # [MOVE from Dependency/]
│   │   ├── DependencyResolver.php      # [MOVE from Dependency/]
│   │   ├── DependencyGraph.php         # [MOVE from Dependency/]
│   │   ├── DependencyGraphBuilder.php  # [MOVE from Dependency/]
│   │   ├── CircularDependencyDetector.php # [MOVE from Dependency/]
│   │   ├── Cycle.php                   # [MOVE from Dependency/]
│   │   └── Export/                     # [MOVE from Dependency/Export/]
│   │       ├── GraphExporterInterface.php
│   │       ├── DotExporter.php
│   │       └── DotExporterOptions.php
│   │
│   └── Strategy/                       # Стратегии выполнения
│       ├── ExecutionStrategyInterface.php  # [RENAME from ParallelStrategyInterface]
│       ├── SequentialStrategy.php      # [MOVE from Parallel/Strategy/]
│       ├── PcntlForkStrategy.php       # [MOVE from Parallel/Strategy/]
│       ├── StrategySelector.php        # [MOVE from Parallel/Strategy/]
│       ├── WorkerCountDetector.php     # [MOVE from Parallel/]
│       └── IpcChannel.php              # [MOVE from Parallel/]
│
├── Aggregation/                        # Фаза 3: Агрегация
│   ├── MetricAggregator.php            # [существует]
│   └── GlobalCollectorRunner.php       # [NEW] Запуск global collectors
│
├── RuleExecution/                      # Фаза 4: Применение правил
│   ├── RuleExecutor.php                # [MOVE from Analysis/]
│   └── RuleExecutorInterface.php       # [MOVE from Analysis/]
│
├── Pipeline/                           # Оркестрация всех фаз
│   ├── AnalysisPipeline.php            # [NEW] Главный оркестратор
│   ├── AnalysisPipelineInterface.php   # [NEW]
│   └── AnalysisResult.php              # [MOVE from Analysis/]
│
├── Repository/                         # Хранение метрик
│   └── InMemoryMetricRepository.php    # [существует]
│
├── Namespace_/                         # Определение namespace (вспомогательное)
│   ├── ChainNamespaceDetector.php      # [существует]
│   ├── Psr4NamespaceDetector.php       # [существует]
│   └── TokenizerNamespaceDetector.php  # [существует]
│
├── Exception/                          # Исключения
│   └── CyclicDependencyException.php   # [существует]
│
└── AnalysisContext.php                 # [MOVE from Core/Rule/ — под вопросом]
```

### Удаляемые файлы

```
src/Analysis/
├── Analyzer.php                        # [DELETE] Заменяется на Pipeline/AnalysisPipeline
├── AnalyzerInterface.php               # [DELETE] Заменяется на Pipeline/AnalysisPipelineInterface
├── Collector/                          # [DELETE директорию] Содержимое в Collection/Metric/
├── Dependency/                         # [DELETE директорию] Содержимое в Collection/Dependency/
├── Parallel/                           # [DELETE директорию] Содержимое в Collection/Strategy/
│   └── ParallelCollector.php           # [DELETE] Логика в FileProcessor + CollectionOrchestrator
```

## Детальный дизайн классов

### 1. FileProcessor — обработка одного файла

```php
namespace AiMessDetector\Analysis\Collection;

interface FileProcessorInterface
{
    /**
     * Processes a single file: parse → collect metrics → collect dependencies → cleanup.
     */
    public function process(
        SplFileInfo $file,
        ?DependencyCollectorInterface $dependencyCollector = null,
    ): FileProcessingResult;
}

final class FileProcessor implements FileProcessorInterface
{
    public function __construct(
        private readonly FileParserInterface $parser,
        private readonly CompositeCollector $collector,
    ) {}

    public function process(
        SplFileInfo $file,
        ?DependencyCollectorInterface $dependencyCollector = null,
    ): FileProcessingResult {
        try {
            // 1. Parse AST
            $ast = $this->parser->parse($file);

            // 2. Reset collectors & collect metrics
            $this->collector->reset();
            $fileBag = $this->collector->collect($file, $ast);

            // 3. Collect dependencies (if collector provided)
            $dependencyCollector?->collectFromFile($file, $ast);

            // 4. Extract method/class metrics
            $methodMetrics = $this->extractMethodMetrics();
            $classMetrics = $this->extractClassMetrics();

            // 5. Cleanup AST to free memory
            unset($ast);
            if (gc_enabled()) {
                gc_collect_cycles();
            }

            return FileProcessingResult::success(
                filePath: $file->getPathname(),
                fileBag: $fileBag,
                methodMetrics: $methodMetrics,
                classMetrics: $classMetrics,
            );
        } catch (ParseException $e) {
            return FileProcessingResult::failure(
                filePath: $file->getPathname(),
                error: $e->getMessage(),
            );
        }
    }

    // extractMethodMetrics() и extractClassMetrics() переносятся из ParallelCollector
}
```

### 2. FileProcessingResult — результат обработки файла

```php
namespace AiMessDetector\Analysis\Collection;

final class FileProcessingResult
{
    private function __construct(
        public readonly string $filePath,
        public readonly bool $success,
        public readonly ?MetricBag $fileBag,
        public readonly array $methodMetrics,
        public readonly array $classMetrics,
        public readonly ?string $error,
    ) {}

    public static function success(...): self { ... }
    public static function failure(...): self { ... }
}
```

### 3. CollectionOrchestrator — координация сбора

```php
namespace AiMessDetector\Analysis\Collection;

interface CollectionOrchestratorInterface
{
    /**
     * Collects metrics and dependencies from all files.
     */
    public function collect(
        array $files,
        MetricRepositoryInterface $repository,
        ?DependencyCollectorInterface $dependencyCollector = null,
    ): CollectionResult;
}

final class CollectionOrchestrator implements CollectionOrchestratorInterface
{
    public function __construct(
        private readonly FileProcessorInterface $fileProcessor,
        private readonly ExecutionStrategyInterface $strategy,
        private readonly CompositeCollector $compositeCollector, // для derived metrics
        private readonly ProgressReporter $progress = new NullProgressReporter(),
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function collect(
        array $files,
        MetricRepositoryInterface $repository,
        ?DependencyCollectorInterface $dependencyCollector = null,
    ): CollectionResult {
        $this->progress->start(count($files));

        // Strategy решает: sequential или parallel
        // Если есть dependencyCollector — только sequential (shared state)
        $results = $this->strategy->execute(
            $files,
            fn(SplFileInfo $file) => $this->fileProcessor->process($file, $dependencyCollector),
            canParallelize: $dependencyCollector === null,
        );

        // Register results in repository
        $filesAnalyzed = 0;
        $filesSkipped = 0;

        foreach ($results as $result) {
            $this->progress->setMessage('Registering ' . basename($result->filePath));

            if ($result->success) {
                $this->registerResult($result, $repository);
                $filesAnalyzed++;
            } else {
                $this->logger->warning('Failed to process file', [
                    'file' => $result->filePath,
                    'error' => $result->error,
                ]);
                $filesSkipped++;
            }

            $this->progress->advance();
        }

        $this->progress->finish();

        return new CollectionResult($filesAnalyzed, $filesSkipped);
    }

    private function registerResult(FileProcessingResult $result, MetricRepositoryInterface $repository): void
    {
        // Логика из Analyzer::registerFileResult()
        // + registerDerivedMethodMetrics()
    }
}
```

### 4. ExecutionStrategyInterface — стратегия выполнения

```php
namespace AiMessDetector\Analysis\Collection\Strategy;

interface ExecutionStrategyInterface
{
    /**
     * Executes processor for each file, potentially in parallel.
     *
     * @param list<SplFileInfo> $files
     * @param callable(SplFileInfo): FileProcessingResult $processor
     * @param bool $canParallelize Whether parallel execution is allowed
     * @return list<FileProcessingResult>
     */
    public function execute(array $files, callable $processor, bool $canParallelize = true): array;

    /**
     * Returns whether parallel execution is available.
     */
    public function isParallelAvailable(): bool;
}
```

### 5. AnalysisPipeline — главный оркестратор

```php
namespace AiMessDetector\Analysis\Pipeline;

interface AnalysisPipelineInterface
{
    public function analyze(string|array $paths, ?FileDiscoveryInterface $discovery = null): AnalysisResult;
}

final class AnalysisPipeline implements AnalysisPipelineInterface
{
    public function __construct(
        private readonly FileDiscoveryInterface $defaultDiscovery,
        private readonly CollectionOrchestratorInterface $collectionOrchestrator,
        private readonly ?DependencyCollectorInterface $dependencyCollector,
        private readonly DependencyGraphBuilder $graphBuilder,
        private readonly MetricAggregator $aggregator,
        private readonly GlobalCollectorRunner $globalCollectorRunner,
        private readonly RuleExecutorInterface $ruleExecutor,
        private readonly ConfigurationProviderInterface $configurationProvider,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function analyze(string|array $paths, ?FileDiscoveryInterface $discovery = null): AnalysisResult
    {
        $startTime = microtime(true);
        $discovery ??= $this->defaultDiscovery;
        $repository = new InMemoryMetricRepository();

        // Reset dependency collector
        $this->dependencyCollector?->reset();

        // Phase 1: Discovery
        $files = iterator_to_array($discovery->discover($paths), false);
        $this->logger->info('Discovered files', ['count' => count($files)]);

        // Phase 2: Collection
        $collectionResult = $this->collectionOrchestrator->collect(
            $files,
            $repository,
            $this->dependencyCollector,
        );

        // Phase 2.5: Build dependency graph
        $graph = $this->buildDependencyGraph();

        // Phase 3: Aggregation
        $this->aggregator->aggregate($repository);

        // Phase 3.5: Global collectors (coupling metrics based on graph)
        $this->globalCollectorRunner->run($graph, $repository);

        // Phase 4: Rule execution
        $context = new AnalysisContext($repository, $this->configurationProvider->getRuleOptions());
        $violations = $this->ruleExecutor->execute($context);

        // Build result
        return new AnalysisResult(
            violations: $violations,
            filesAnalyzed: $collectionResult->filesAnalyzed,
            filesSkipped: $collectionResult->filesSkipped,
            duration: microtime(true) - $startTime,
            metrics: $repository,
        );
    }

    private function buildDependencyGraph(): DependencyGraphInterface
    {
        if ($this->dependencyCollector === null) {
            return new EmptyDependencyGraph();
        }
        return $this->graphBuilder->build($this->dependencyCollector->getAllDependencies());
    }
}
```

### 6. GlobalCollectorRunner — запуск global collectors

```php
namespace AiMessDetector\Analysis\Aggregation;

final class GlobalCollectorRunner
{
    /** @var list<GlobalContextCollectorInterface> */
    private readonly array $sortedCollectors;

    public function __construct(iterable $collectors)
    {
        $sorter = new GlobalCollectorSorter();
        $this->sortedCollectors = $sorter->sort($collectors);
    }

    public function run(DependencyGraphInterface $graph, MetricRepositoryInterface $repository): void
    {
        foreach ($this->sortedCollectors as $collector) {
            $collector->calculate($graph, $repository);
        }
    }
}
```

## План миграции

### Этап 1: Создание новых классов (без удаления старых)

1. Создать `src/Analysis/Collection/FileProcessorInterface.php`
2. Создать `src/Analysis/Collection/FileProcessor.php`
3. Создать `src/Analysis/Collection/FileProcessingResult.php`
4. Создать `src/Analysis/Collection/CollectionOrchestratorInterface.php`
5. Создать `src/Analysis/Collection/CollectionOrchestrator.php`
6. Создать `src/Analysis/Collection/CollectionResult.php`
7. Создать `src/Analysis/Collection/Strategy/ExecutionStrategyInterface.php`
8. Создать `src/Analysis/Aggregation/GlobalCollectorRunner.php`
9. Создать `src/Analysis/Pipeline/AnalysisPipelineInterface.php`
10. Создать `src/Analysis/Pipeline/AnalysisPipeline.php`

**Тесты**: Написать unit-тесты для новых классов

### Этап 2: Перемещение существующих классов

1. `Collector/CompositeCollector.php` → `Collection/Metric/CompositeCollector.php`
2. `Collector/GlobalCollectorSorter.php` → `Collection/Metric/GlobalCollectorSorter.php`
3. `Dependency/*` → `Collection/Dependency/*`
4. `Parallel/Strategy/*` → `Collection/Strategy/*`
5. `Parallel/WorkerCountDetector.php` → `Collection/Strategy/WorkerCountDetector.php`
6. `Parallel/IpcChannel.php` → `Collection/Strategy/IpcChannel.php`
7. `RuleExecutor.php` → `RuleExecution/RuleExecutor.php`
8. `RuleExecutorInterface.php` → `RuleExecution/RuleExecutorInterface.php`
9. `AnalysisResult.php` → `Pipeline/AnalysisResult.php`

**Действия**:
- Обновить namespace в каждом файле
- Обновить все импорты во всём проекте
- Обновить DI конфигурацию (ContainerFactory)

### Этап 3: Переключение на новую архитектуру

1. Обновить `ContainerFactory`:
   - Зарегистрировать новые сервисы
   - Настроить `AnalysisPipeline` как основной `AnalysisPipelineInterface`
   - Сохранить `Analyzer` как алиас для обратной совместимости (временно)

2. Обновить `AnalyzeCommand`:
   - Использовать `AnalysisPipelineInterface` вместо `AnalyzerInterface`

3. Обновить интеграционные тесты

### Этап 4: Удаление старого кода

1. Удалить `src/Analysis/Analyzer.php`
2. Удалить `src/Analysis/AnalyzerInterface.php`
3. Удалить `src/Analysis/Parallel/ParallelCollector.php`
4. Удалить `src/Analysis/Parallel/FileCollectionResult.php`
5. Удалить пустые директории:
   - `src/Analysis/Collector/`
   - `src/Analysis/Dependency/`
   - `src/Analysis/Parallel/`

### Этап 5: Обновление документации

1. Обновить `src/Analysis/README.md`
2. Обновить `docs/ARCHITECTURE.md`
3. Обновить `CLAUDE.md` (структура проекта)

## Влияние на тесты

### Тесты, требующие обновления

| Файл | Изменение |
|------|-----------|
| `tests/Unit/Analysis/AnalyzerTest.php` | Переписать для AnalysisPipeline |
| `tests/Unit/Analysis/Collector/*` | Обновить namespace imports |
| `tests/Unit/Analysis/Dependency/*` | Обновить namespace imports |
| `tests/Integration/Analysis/AnalyzerTest.php` | Переписать для AnalysisPipeline |
| `tests/Integration/Analysis/FullPipelineTest.php` | Обновить namespace imports |

### Новые тесты

| Файл | Что тестирует |
|------|---------------|
| `tests/Unit/Analysis/Collection/FileProcessorTest.php` | FileProcessor |
| `tests/Unit/Analysis/Collection/CollectionOrchestratorTest.php` | CollectionOrchestrator |
| `tests/Unit/Analysis/Pipeline/AnalysisPipelineTest.php` | AnalysisPipeline |
| `tests/Unit/Analysis/Aggregation/GlobalCollectorRunnerTest.php` | GlobalCollectorRunner |

## Риски и митигация

| Риск | Вероятность | Митигация |
|------|-------------|-----------|
| Сломаются внешние интеграции | Низкая | `AnalysisPipelineInterface` имеет тот же метод `analyze()` |
| Регрессия в parallel execution | Средняя | Сохранить существующие интеграционные тесты |
| Сложность миграции DI | Средняя | Поэтапная миграция, временные алиасы |

## Definition of Done

- [ ] Все новые классы созданы и покрыты unit-тестами
- [ ] Все существующие классы перемещены с обновлёнными namespace
- [ ] Все импорты обновлены во всём проекте
- [ ] DI контейнер настроен на новую архитектуру
- [ ] Все существующие тесты проходят
- [ ] `composer check` (tests + phpstan + deptrac) проходит
- [ ] Документация обновлена
- [ ] Старый код удалён
- [ ] Memory cleanup работает в обоих режимах (sequential/parallel)

## Приложение: Диаграмма зависимостей

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                           AnalysisPipeline                                  │
│  - FileDiscoveryInterface                                                   │
│  - CollectionOrchestratorInterface                                          │
│  - DependencyCollectorInterface (optional)                                  │
│  - DependencyGraphBuilder                                                   │
│  - MetricAggregator                                                         │
│  - GlobalCollectorRunner                                                    │
│  - RuleExecutorInterface                                                    │
└─────────────────────────────────────────────────────────────────────────────┘
                                      │
                                      ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                        CollectionOrchestrator                               │
│  - FileProcessorInterface                                                   │
│  - ExecutionStrategyInterface                                               │
│  - CompositeCollector (для derived metrics)                                 │
│  - ProgressReporter                                                         │
│  - LoggerInterface                                                          │
└─────────────────────────────────────────────────────────────────────────────┘
                                      │
                    ┌─────────────────┴─────────────────┐
                    ▼                                   ▼
┌───────────────────────────────┐     ┌───────────────────────────────────────┐
│        FileProcessor          │     │      ExecutionStrategyInterface       │
│  - FileParserInterface        │     │  - SequentialStrategy                 │
│  - CompositeCollector         │     │  - PcntlForkStrategy                  │
└───────────────────────────────┘     │  - StrategySelector                   │
                                      └───────────────────────────────────────┘
```
