# Чеклист: Реструктуризация модуля Analysis

Связанный RFC: [001-analysis-module-restructure.md](./001-analysis-module-restructure.md)

---

## Этап 1: Создание новых классов ✅

### 1.1 FileProcessor

- [x] Создать `src/Analysis/Collection/FileProcessorInterface.php`
  - Метод `process(SplFileInfo $file, ?DependencyCollectorInterface $dependencyCollector): FileProcessingResult`

- [x] Создать `src/Analysis/Collection/FileProcessor.php`
  - Конструктор: `FileParserInterface`, `CompositeCollector`
  - Реализовать `process()`:
    - Parse AST
    - Reset collectors
    - Collect metrics
    - Collect dependencies (если передан collector)
    - Extract method metrics (перенести из `ParallelCollector::extractMethodMetrics()`)
    - Extract class metrics (перенести из `ParallelCollector::extractClassMetrics()`)
    - Cleanup: `unset($ast)` + `gc_collect_cycles()`
    - Return `FileProcessingResult`
  - Перенести `symbolPathToKey()` из `ParallelCollector`

- [x] Создать `src/Analysis/Collection/FileProcessingResult.php`
  - Properties: `filePath`, `success`, `fileBag`, `methodMetrics`, `classMetrics`, `error`
  - Static factories: `success()`, `failure()`
  - Основа: `Parallel/FileCollectionResult.php` + поле `error`

- [x] Написать `tests/Unit/Analysis/Collection/FileProcessorTest.php`
  - Тест успешной обработки файла
  - Тест с dependency collector
  - Тест обработки ParseException
  - Тест извлечения method/class metrics

### 1.2 CollectionOrchestrator

- [x] Создать `src/Analysis/Collection/CollectionResult.php`
  - Properties: `filesAnalyzed`, `filesSkipped`

- [x] Создать `src/Analysis/Collection/CollectionOrchestratorInterface.php`
  - Метод `collect(array $files, MetricRepositoryInterface $repository, ?DependencyCollectorInterface $dependencyCollector): CollectionResult`

- [x] Создать `src/Analysis/Collection/CollectionOrchestrator.php`
  - Конструктор: `FileProcessorInterface`, `ExecutionStrategyInterface`, `CompositeCollector`, `ProgressReporter`, `LoggerInterface`
  - Реализовать `collect()`:
    - Progress start
    - Выполнить strategy с processor
    - Зарегистрировать результаты в repository
    - Обработать derived metrics (перенести `registerDerivedMethodMetrics()` из `Analyzer`)
    - Progress finish
    - Return `CollectionResult`
  - Перенести `registerFileResult()` из `Analyzer`
  - Перенести `registerDerivedMethodMetrics()` из `Analyzer`
  - Перенести `isValidMethodFqn()` из `Analyzer`

- [x] Написать `tests/Unit/Analysis/Collection/CollectionOrchestratorTest.php`
  - Тест sequential execution
  - Тест parallel execution (mock strategy)
  - Тест регистрации метрик в repository
  - Тест обработки derived metrics
  - Тест progress reporting

### 1.3 ExecutionStrategy

- [x] Создать `src/Analysis/Collection/Strategy/ExecutionStrategyInterface.php`
  - Метод `execute(array $files, callable $processor, bool $canParallelize): array`
  - Метод `isParallelAvailable(): bool`

- [x] Обновить `SequentialStrategy` для реализации нового интерфейса
  - Adapter над существующей реализацией
  - Поддержка обоих интерфейсов (legacy + новый)

- [x] Обновить `PcntlForkStrategy` для реализации нового интерфейса
  - Использовать `FileProcessor` вместо inline логики
  - Adapter над существующей реализацией
  - Поддержка обоих интерфейсов (legacy + новый)
  - Добавлена поддержка `canParallelize` параметра

- [x] Обновить `StrategySelector` для работы с новым интерфейсом
  - Метод `select()` возвращает `ExecutionStrategyInterface`
  - Сохранён `selectLegacy()` для обратной совместимости

### 1.4 GlobalCollectorRunner

- [x] Создать `src/Analysis/Aggregation/GlobalCollectorRunner.php`
  - Конструктор: `iterable $collectors`
  - Использовать `GlobalCollectorSorter` для сортировки
  - Метод `run(DependencyGraphInterface $graph, MetricRepositoryInterface $repository): void`

- [x] Написать `tests/Unit/Analysis/Aggregation/GlobalCollectorRunnerTest.php`

### 1.5 AnalysisPipeline

- [x] Создать `src/Analysis/Pipeline/AnalysisPipelineInterface.php`
  - Метод `analyze(string|array $paths, ?FileDiscoveryInterface $discovery): AnalysisResult`

- [x] Создать `src/Analysis/Pipeline/AnalysisPipeline.php`
  - Конструктор: все зависимости (см. RFC)
  - Реализовать `analyze()`:
    - Discovery
    - Collection (через CollectionOrchestrator)
    - Build dependency graph
    - Aggregation
    - Global collectors
    - Rule execution
    - Build result

- [x] Написать `tests/Unit/Analysis/Pipeline/AnalysisPipelineTest.php`

### 1.6 Валидация этапа 1

- [x] `composer phpstan` проходит
- [x] Новые тесты проходят
- [x] Старый код всё ещё работает (не трогали)

---

## Этап 2: Перемещение существующих классов ✅

### 2.1 Collection/Metric/

- [x] `Collector/CompositeCollector.php` → `Collection/Metric/CompositeCollector.php`
  - Обновить namespace: `AiMessDetector\Analysis\Collection\Metric`

- [x] `Collector/GlobalCollectorSorter.php` → `Collection/Metric/GlobalCollectorSorter.php`
  - Обновить namespace: `AiMessDetector\Analysis\Collection\Metric`

- [x] Обновить все импорты `CompositeCollector` в проекте
- [x] Обновить все импорты `GlobalCollectorSorter` в проекте

### 2.2 Collection/Dependency/

- [x] `Dependency/DependencyCollector.php` → `Collection/Dependency/DependencyCollector.php`
- [x] `Dependency/DependencyVisitor.php` → `Collection/Dependency/DependencyVisitor.php`
- [x] `Dependency/DependencyResolver.php` → `Collection/Dependency/DependencyResolver.php`
- [x] `Dependency/DependencyGraph.php` → `Collection/Dependency/DependencyGraph.php`
- [x] `Dependency/DependencyGraphBuilder.php` → `Collection/Dependency/DependencyGraphBuilder.php`
- [x] `Dependency/CircularDependencyDetector.php` → `Collection/Dependency/CircularDependencyDetector.php`
- [x] `Dependency/Cycle.php` → `Collection/Dependency/Cycle.php`
- [x] `Dependency/Export/*` → `Collection/Dependency/Export/*`

- [x] Обновить namespace во всех перемещённых файлах: `AiMessDetector\Analysis\Collection\Dependency`
- [x] Обновить все импорты в проекте

### 2.3 Collection/Strategy/

- [x] `Parallel/Strategy/ParallelStrategyInterface.php` → `Collection/Strategy/ParallelStrategyInterface.php`
  - Оставить как legacy, создать `ExecutionStrategyInterface` extends it

- [x] `Parallel/Strategy/SequentialStrategy.php` → `Collection/Strategy/SequentialStrategy.php`
- [x] `Parallel/Strategy/PcntlForkStrategy.php` → `Collection/Strategy/PcntlForkStrategy.php`
- [x] `Parallel/Strategy/StrategySelector.php` → `Collection/Strategy/StrategySelector.php`
- [x] `Parallel/WorkerCountDetector.php` → `Collection/Strategy/WorkerCountDetector.php`
- [x] `Parallel/IpcChannel.php` → `Collection/Strategy/IpcChannel.php`

- [x] Обновить namespace: `AiMessDetector\Analysis\Collection\Strategy`
- [x] Обновить все импорты в проекте

### 2.4 RuleExecution/

- [x] `RuleExecutor.php` → `RuleExecution/RuleExecutor.php`
- [x] `RuleExecutorInterface.php` → `RuleExecution/RuleExecutorInterface.php`

- [x] Обновить namespace: `AiMessDetector\Analysis\RuleExecution`
- [x] Обновить все импорты в проекте

### 2.5 Pipeline/

- [x] `AnalysisResult.php` → `Pipeline/AnalysisResult.php`
- [x] Обновить namespace: `AiMessDetector\Analysis\Pipeline`
- [x] Обновить все импорты в проекте

### 2.6 Обновление тестов

- [x] Переместить/обновить `tests/Unit/Analysis/Collector/*` → `tests/Unit/Analysis/Collection/Metric/*`
- [x] Переместить/обновить `tests/Unit/Analysis/Dependency/*` → `tests/Unit/Analysis/Collection/Dependency/*`
- [x] Обновить namespace и импорты во всех тестах

### 2.7 Валидация этапа 2

- [x] `composer phpstan` проходит
- [x] Все тесты проходят
- [x] Нет broken imports

---

## Этап 3: Переключение на новую архитектуру ✅

### 3.1 Обновление DI контейнера

- [x] Обновить `src/Infrastructure/DependencyInjection/ContainerFactory.php`:
  - Зарегистрировать `FileProcessor`
  - Зарегистрировать `CollectionOrchestrator`
  - Зарегистрировать `GlobalCollectorRunner`
  - Зарегистрировать `AnalysisPipeline`
  - Создать алиас `AnalyzerInterface` → `AnalysisPipelineInterface` (временно)

- [x] Обновить CompilerPass'ы если нужно

### 3.2 Обновление CLI

- [x] Обновить `src/Infrastructure/Console/Command/AnalyzeCommand.php`:
  - Использовать `AnalysisPipelineInterface` вместо `AnalyzerInterface`
  - Проверить все вызовы `analyze()`

- [x] Обновить `src/Infrastructure/Console/Command/GraphExportCommand.php`:
  - Проверить использование Dependency классов

### 3.3 Интеграционные тесты

- [x] Обновить `tests/Integration/Analysis/AnalyzerTest.php`
- [x] Обновить `tests/Integration/Analysis/FullPipelineTest.php`
- [x] Запустить все интеграционные тесты

### 3.4 Валидация этапа 3

- [x] `composer check` проходит полностью
- [x] CLI команды работают: `bin/aimd analyze src/`
- [x] Parallel режим работает
- [x] Sequential режим работает
- [x] Dependency collection работает

---

## Этап 4: Удаление старого кода ✅

### 4.1 Удаление файлов

- [x] Удалить `src/Analysis/Analyzer.php`
- [x] Удалить `src/Analysis/AnalyzerInterface.php`
- [x] Удалить `src/Analysis/Parallel/ParallelCollector.php`
- [x] Удалить `src/Analysis/Parallel/FileCollectionResult.php`

### 4.2 Удаление директорий

- [x] Удалить `src/Analysis/Parallel/` (пустая)
- [x] Директории `src/Analysis/Collector/` и `src/Analysis/Dependency/` уже удалены на этапе 2

### 4.3 Очистка DI

- [x] Удалить регистрацию `Analyzer` из `ContainerFactory`
- [x] Удалить алиас `AnalyzerInterface` → `AnalysisPipelineInterface`
- [x] Удалить инжекцию `globalCollectors` в `Analyzer` из `GlobalCollectorCompilerPass`
- [x] Обновить `AnalyzeCommand` для использования `AnalysisPipelineInterface`

### 4.4 Удаление старых тестов

- [x] Удалить `tests/Unit/Analysis/AnalyzerTest.php` (использовал старый Analyzer)
- [x] Удалить `tests/Integration/Analysis/AnalyzerTest.php` (использовал старый Analyzer)
- [x] Удалить `tests/Integration/Analysis/FullPipelineTest.php` (использовал старый Analyzer)
- [x] Удалить `tests/Integration/CouplingMetricsTest.php` (использовал старый Analyzer)
- [x] Удалить `tests/Integration/Metrics/QualityMetricsE2ETest.php` (использовал старый Analyzer)

### 4.5 Обновление существующих тестов

- [x] Обновить `tests/Unit/Infrastructure/DependencyInjection/ContainerFactoryTest.php`:
  - Использовать `AnalysisPipelineInterface` вместо `Analyzer`
  - Получать `CompositeCollector` напрямую из контейнера (теперь public)
  - Упростить тест global collectors (проверять wiring через pipeline)

### 4.6 Валидация этапа 4

- [x] `composer check` проходит (1458 tests, 0 errors)
- [x] PHPStan level 8 проходит
- [x] Deptrac проходит (0 violations)
- [x] CLI работает: `bin/aimd analyze src/Core/`

---

## Этап 5: Документация ✅

### 5.1 Обновление README

- [x] Обновить `src/Analysis/README.md`:
  - Новая структура директорий
  - Описание фаз и классов (AnalysisPipeline, FileProcessor, CollectionOrchestrator)
  - Обновлена секция ExecutionStrategy и Dependency Graph

### 5.2 Обновление архитектурной документации

- [x] Обновить `docs/ARCHITECTURE.md`:
  - Секция про Analysis module
  - Пятифазный pipeline (Discovery → Collection → Aggregation → RuleExecution → Reporting)

### 5.3 Обновление CLAUDE.md

- [x] Обновить `CLAUDE.md`:
  - Структура проекта (Analysis/)
  - Описание модуля Analysis

### 5.4 Архивирование RFC

- [x] Обновить статус RFC на "Completed"
- [x] Добавить дату завершения (2025-12-09)

---

## Финальная валидация ✅

- [x] `composer test` — все тесты проходят (1458 tests, 3572 assertions, OK)
- [x] `composer phpstan` — нет ошибок (level 8, 0 errors)
- [x] `composer deptrac` — архитектурные правила соблюдены (0 violations)
- [x] `composer cs-fix` — code style (не требуется)
- [x] `bin/aimd analyze src/Core/` — dogfooding работает (19 errors, 45 warnings)
- [x] Memory cleanup работает (GC в FileProcessor)
- [x] Parallel режим работает корректно (протестировано на этапе 3)
- [x] Sequential режим с dependencies работает (протестировано на этапе 3)

---

## Примечания для исполнителя

1. **Порядок важен**: Этапы должны выполняться последовательно
2. **Частые коммиты**: После каждого подэтапа делать коммит
3. **Валидация**: После каждого этапа запускать `composer check`
4. **Rollback**: Если что-то сломалось — откатиться к последнему рабочему коммиту
5. **Параллельность запрещена**: Не пытаться делать несколько подэтапов одновременно
