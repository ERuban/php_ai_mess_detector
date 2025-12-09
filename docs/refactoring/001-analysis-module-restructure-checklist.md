# Чеклист: Реструктуризация модуля Analysis

Связанный RFC: [001-analysis-module-restructure.md](./001-analysis-module-restructure.md)

---

## Этап 1: Создание новых классов

### 1.1 FileProcessor

- [ ] Создать `src/Analysis/Collection/FileProcessorInterface.php`
  - Метод `process(SplFileInfo $file, ?DependencyCollectorInterface $dependencyCollector): FileProcessingResult`

- [ ] Создать `src/Analysis/Collection/FileProcessor.php`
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

- [ ] Создать `src/Analysis/Collection/FileProcessingResult.php`
  - Properties: `filePath`, `success`, `fileBag`, `methodMetrics`, `classMetrics`, `error`
  - Static factories: `success()`, `failure()`
  - Основа: `Parallel/FileCollectionResult.php` + поле `error`

- [ ] Написать `tests/Unit/Analysis/Collection/FileProcessorTest.php`
  - Тест успешной обработки файла
  - Тест с dependency collector
  - Тест обработки ParseException
  - Тест извлечения method/class metrics

### 1.2 CollectionOrchestrator

- [ ] Создать `src/Analysis/Collection/CollectionResult.php`
  - Properties: `filesAnalyzed`, `filesSkipped`

- [ ] Создать `src/Analysis/Collection/CollectionOrchestratorInterface.php`
  - Метод `collect(array $files, MetricRepositoryInterface $repository, ?DependencyCollectorInterface $dependencyCollector): CollectionResult`

- [ ] Создать `src/Analysis/Collection/CollectionOrchestrator.php`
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

- [ ] Написать `tests/Unit/Analysis/Collection/CollectionOrchestratorTest.php`
  - Тест sequential execution
  - Тест parallel execution (mock strategy)
  - Тест регистрации метрик в repository
  - Тест обработки derived metrics
  - Тест progress reporting

### 1.3 ExecutionStrategy

- [ ] Создать `src/Analysis/Collection/Strategy/ExecutionStrategyInterface.php`
  - Метод `execute(array $files, callable $processor, bool $canParallelize): array`
  - Метод `isParallelAvailable(): bool`

- [ ] Обновить `SequentialStrategy` для реализации нового интерфейса
  - Adapter над существующей реализацией

- [ ] Обновить `PcntlForkStrategy` для реализации нового интерфейса
  - Использовать `FileProcessor` вместо inline логики
  - Adapter над существующей реализацией

- [ ] Обновить `StrategySelector` для работы с новым интерфейсом

### 1.4 GlobalCollectorRunner

- [ ] Создать `src/Analysis/Aggregation/GlobalCollectorRunner.php`
  - Конструктор: `iterable $collectors`
  - Использовать `GlobalCollectorSorter` для сортировки
  - Метод `run(DependencyGraphInterface $graph, MetricRepositoryInterface $repository): void`

- [ ] Написать `tests/Unit/Analysis/Aggregation/GlobalCollectorRunnerTest.php`

### 1.5 AnalysisPipeline

- [ ] Создать `src/Analysis/Pipeline/AnalysisPipelineInterface.php`
  - Метод `analyze(string|array $paths, ?FileDiscoveryInterface $discovery): AnalysisResult`

- [ ] Создать `src/Analysis/Pipeline/AnalysisPipeline.php`
  - Конструктор: все зависимости (см. RFC)
  - Реализовать `analyze()`:
    - Discovery
    - Collection (через CollectionOrchestrator)
    - Build dependency graph
    - Aggregation
    - Global collectors
    - Rule execution
    - Build result

- [ ] Написать `tests/Unit/Analysis/Pipeline/AnalysisPipelineTest.php`

### 1.6 Валидация этапа 1

- [ ] `composer phpstan` проходит
- [ ] Новые тесты проходят
- [ ] Старый код всё ещё работает (не трогали)

---

## Этап 2: Перемещение существующих классов

### 2.1 Collection/Metric/

- [ ] `Collector/CompositeCollector.php` → `Collection/Metric/CompositeCollector.php`
  - Обновить namespace: `AiMessDetector\Analysis\Collection\Metric`

- [ ] `Collector/GlobalCollectorSorter.php` → `Collection/Metric/GlobalCollectorSorter.php`
  - Обновить namespace: `AiMessDetector\Analysis\Collection\Metric`

- [ ] Обновить все импорты `CompositeCollector` в проекте
- [ ] Обновить все импорты `GlobalCollectorSorter` в проекте

### 2.2 Collection/Dependency/

- [ ] `Dependency/DependencyCollector.php` → `Collection/Dependency/DependencyCollector.php`
- [ ] `Dependency/DependencyVisitor.php` → `Collection/Dependency/DependencyVisitor.php`
- [ ] `Dependency/DependencyResolver.php` → `Collection/Dependency/DependencyResolver.php`
- [ ] `Dependency/DependencyGraph.php` → `Collection/Dependency/DependencyGraph.php`
- [ ] `Dependency/DependencyGraphBuilder.php` → `Collection/Dependency/DependencyGraphBuilder.php`
- [ ] `Dependency/CircularDependencyDetector.php` → `Collection/Dependency/CircularDependencyDetector.php`
- [ ] `Dependency/Cycle.php` → `Collection/Dependency/Cycle.php`
- [ ] `Dependency/Export/*` → `Collection/Dependency/Export/*`

- [ ] Обновить namespace во всех перемещённых файлах: `AiMessDetector\Analysis\Collection\Dependency`
- [ ] Обновить все импорты в проекте

### 2.3 Collection/Strategy/

- [ ] `Parallel/Strategy/ParallelStrategyInterface.php` → `Collection/Strategy/ParallelStrategyInterface.php`
  - Оставить как legacy, создать `ExecutionStrategyInterface` extends it

- [ ] `Parallel/Strategy/SequentialStrategy.php` → `Collection/Strategy/SequentialStrategy.php`
- [ ] `Parallel/Strategy/PcntlForkStrategy.php` → `Collection/Strategy/PcntlForkStrategy.php`
- [ ] `Parallel/Strategy/StrategySelector.php` → `Collection/Strategy/StrategySelector.php`
- [ ] `Parallel/WorkerCountDetector.php` → `Collection/Strategy/WorkerCountDetector.php`
- [ ] `Parallel/IpcChannel.php` → `Collection/Strategy/IpcChannel.php`

- [ ] Обновить namespace: `AiMessDetector\Analysis\Collection\Strategy`
- [ ] Обновить все импорты в проекте

### 2.4 RuleExecution/

- [ ] `RuleExecutor.php` → `RuleExecution/RuleExecutor.php`
- [ ] `RuleExecutorInterface.php` → `RuleExecution/RuleExecutorInterface.php`

- [ ] Обновить namespace: `AiMessDetector\Analysis\RuleExecution`
- [ ] Обновить все импорты в проекте

### 2.5 Pipeline/

- [ ] `AnalysisResult.php` → `Pipeline/AnalysisResult.php`
- [ ] Обновить namespace: `AiMessDetector\Analysis\Pipeline`
- [ ] Обновить все импорты в проекте

### 2.6 Обновление тестов

- [ ] Переместить/обновить `tests/Unit/Analysis/Collector/*` → `tests/Unit/Analysis/Collection/Metric/*`
- [ ] Переместить/обновить `tests/Unit/Analysis/Dependency/*` → `tests/Unit/Analysis/Collection/Dependency/*`
- [ ] Обновить namespace и импорты во всех тестах

### 2.7 Валидация этапа 2

- [ ] `composer phpstan` проходит
- [ ] Все тесты проходят
- [ ] Нет broken imports

---

## Этап 3: Переключение на новую архитектуру

### 3.1 Обновление DI контейнера

- [ ] Обновить `src/Infrastructure/DependencyInjection/ContainerFactory.php`:
  - Зарегистрировать `FileProcessor`
  - Зарегистрировать `CollectionOrchestrator`
  - Зарегистрировать `GlobalCollectorRunner`
  - Зарегистрировать `AnalysisPipeline`
  - Создать алиас `AnalyzerInterface` → `AnalysisPipelineInterface` (временно)

- [ ] Обновить CompilerPass'ы если нужно

### 3.2 Обновление CLI

- [ ] Обновить `src/Infrastructure/Console/Command/AnalyzeCommand.php`:
  - Использовать `AnalysisPipelineInterface` вместо `AnalyzerInterface`
  - Проверить все вызовы `analyze()`

- [ ] Обновить `src/Infrastructure/Console/Command/GraphExportCommand.php`:
  - Проверить использование Dependency классов

### 3.3 Интеграционные тесты

- [ ] Обновить `tests/Integration/Analysis/AnalyzerTest.php`
- [ ] Обновить `tests/Integration/Analysis/FullPipelineTest.php`
- [ ] Запустить все интеграционные тесты

### 3.4 Валидация этапа 3

- [ ] `composer check` проходит полностью
- [ ] CLI команды работают: `bin/aimd analyze src/`
- [ ] Parallel режим работает
- [ ] Sequential режим работает
- [ ] Dependency collection работает

---

## Этап 4: Удаление старого кода

### 4.1 Удаление файлов

- [ ] Удалить `src/Analysis/Analyzer.php`
- [ ] Удалить `src/Analysis/AnalyzerInterface.php`
- [ ] Удалить `src/Analysis/Parallel/ParallelCollector.php`
- [ ] Удалить `src/Analysis/Parallel/FileCollectionResult.php`

### 4.2 Удаление директорий

- [ ] Удалить `src/Analysis/Collector/` (должна быть пустой)
- [ ] Удалить `src/Analysis/Dependency/` (должна быть пустой)
- [ ] Удалить `src/Analysis/Parallel/` (должна быть пустой)

### 4.3 Очистка алиасов

- [ ] Удалить временный алиас `AnalyzerInterface` из ContainerFactory

### 4.4 Удаление старых тестов

- [ ] Удалить `tests/Unit/Analysis/AnalyzerTest.php` (заменён на PipelineTest)
- [ ] Удалить пустые директории тестов

### 4.5 Валидация этапа 4

- [ ] `composer check` проходит
- [ ] Нет orphan файлов/директорий
- [ ] Git status чистый (кроме намеренных изменений)

---

## Этап 5: Документация

### 5.1 Обновление README

- [ ] Обновить `src/Analysis/README.md`:
  - Новая структура директорий
  - Описание фаз и классов
  - Диаграмма зависимостей

### 5.2 Обновление архитектурной документации

- [ ] Обновить `docs/ARCHITECTURE.md`:
  - Секция про Analysis module
  - Pipeline фазы

### 5.3 Обновление CLAUDE.md

- [ ] Обновить `CLAUDE.md`:
  - Структура проекта
  - Описание модуля Analysis

### 5.4 Архивирование RFC

- [ ] Обновить статус RFC на "Completed"
- [ ] Добавить дату завершения

---

## Финальная валидация

- [ ] `composer test` — все тесты проходят
- [ ] `composer phpstan` — нет ошибок
- [ ] `composer deptrac` — архитектурные правила соблюдены
- [ ] `composer cs-fix` — code style
- [ ] `bin/aimd analyze src/` — dogfooding работает
- [ ] Memory cleanup работает (проверить на большом проекте)
- [ ] Parallel режим работает корректно
- [ ] Sequential режим с dependencies работает

---

## Примечания для исполнителя

1. **Порядок важен**: Этапы должны выполняться последовательно
2. **Частые коммиты**: После каждого подэтапа делать коммит
3. **Валидация**: После каждого этапа запускать `composer check`
4. **Rollback**: Если что-то сломалось — откатиться к последнему рабочему коммиту
5. **Параллельность запрещена**: Не пытаться делать несколько подэтапов одновременно
