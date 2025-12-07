# Incremental Analysis

**Этап:** 2 (Производительность)
**ID:** 2.2
**Сложность:** Высокая
**Зависимости:** 2.1 Parallel (опционально), SQLite Repository (рекомендуется)

---

## Обзор

Incremental analysis анализирует только файлы, изменённые с последнего запуска. Это критично для:

1. **Локальная разработка** — мгновенная обратная связь при сохранении файла
2. **CI/CD** — анализ только diff в PR
3. **Watch mode** — continuous analysis

### Сценарии

| Сценарий | Что анализируем | Ожидаемое ускорение |
|----------|-----------------|---------------------|
| Один файл изменён | Только этот файл | 100-1000x |
| 10 файлов в PR | 10 файлов + зависимости | 10-50x |
| Новая ветка | Все изменённые от main | 5-20x |

---

## Архитектура

### Файловая структура

```
src/Analysis/Incremental/
├── IncrementalAnalyzer.php       # Координатор
├── ChangeDetector.php            # Определяет изменённые файлы
├── DependencyTracker.php         # Отслеживает зависимости
├── AnalysisState.php             # Состояние предыдущего анализа
├── StateStorage/
│   ├── StateStorageInterface.php
│   ├── FileStateStorage.php      # JSON/serialized file
│   └── SqliteStateStorage.php    # SQLite (для больших проектов)
└── Strategy/
    ├── ChangeDetectionStrategy.php
    ├── MtimeStrategy.php         # По mtime файла
    ├── ContentHashStrategy.php   # По hash содержимого
    └── GitStrategy.php           # По git diff
```

### Change Detection Strategies

#### 1. Mtime Strategy (default)

Быстрый, но ненадёжный (touch, copy операции):

```php
final class MtimeStrategy implements ChangeDetectionStrategy
{
    public function hasChanged(SplFileInfo $file, AnalysisState $state): bool
    {
        $storedMtime = $state->getMtime($file->getPathname());

        if ($storedMtime === null) {
            return true; // New file
        }

        return $file->getMTime() > $storedMtime;
    }
}
```

#### 2. Content Hash Strategy

Надёжный, но требует чтения файла:

```php
final class ContentHashStrategy implements ChangeDetectionStrategy
{
    public function hasChanged(SplFileInfo $file, AnalysisState $state): bool
    {
        $storedHash = $state->getContentHash($file->getPathname());

        if ($storedHash === null) {
            return true;
        }

        // xxHash is faster than md5/sha1
        $currentHash = hash_file('xxh3', $file->getPathname());

        return $currentHash !== $storedHash;
    }
}
```

#### 3. Git Strategy

Использует git для определения изменений:

```php
final class GitStrategy implements ChangeDetectionStrategy
{
    public function getChangedFiles(string $baseBranch = 'main'): array
    {
        // Files changed in working directory
        $uncommitted = $this->exec('git diff --name-only');

        // Files staged
        $staged = $this->exec('git diff --cached --name-only');

        // Files changed since base branch
        $committed = $this->exec(
            "git diff --name-only $baseBranch...HEAD"
        );

        return array_unique([
            ...$uncommitted,
            ...$staged,
            ...$committed,
        ]);
    }
}
```

---

## AnalysisState

Хранит результаты предыдущего анализа:

```php
final class AnalysisState
{
    public function __construct(
        /** @var array<string, FileState> path => state */
        private array $files,
        private DateTimeImmutable $timestamp,
        private string $configHash, // Для инвалидации при изменении конфига
    ) {}

    public function getMtime(string $path): ?int
    {
        return $this->files[$path]?->mtime;
    }

    public function getContentHash(string $path): ?string
    {
        return $this->files[$path]?->contentHash;
    }

    public function getMetrics(string $path): ?MetricBag
    {
        return $this->files[$path]?->metrics;
    }

    public function getDependencies(string $path): array
    {
        return $this->files[$path]?->dependencies ?? [];
    }

    public function isConfigChanged(string $currentConfigHash): bool
    {
        return $this->configHash !== $currentConfigHash;
    }
}

final readonly class FileState
{
    public function __construct(
        public string $path,
        public int $mtime,
        public string $contentHash,
        public MetricBag $metrics,
        public array $dependencies, // Классы, от которых зависит
        public array $violations,   // Violations для этого файла
    ) {}
}
```

---

## DependencyTracker

Ключевая проблема: если файл A зависит от B, и B изменился — нужно пересчитать A.

```php
final class DependencyTracker
{
    /**
     * Находит все файлы, которые нужно проанализировать.
     *
     * @param list<string> $changedFiles
     * @return list<string> Files to analyze (changed + dependents)
     */
    public function getFilesToAnalyze(
        array $changedFiles,
        AnalysisState $state
    ): array {
        $toAnalyze = array_flip($changedFiles);

        // BFS: find all dependents
        $queue = $changedFiles;

        while ($queue) {
            $file = array_shift($queue);

            foreach ($state->getDependents($file) as $dependent) {
                if (!isset($toAnalyze[$dependent])) {
                    $toAnalyze[$dependent] = true;
                    $queue[] = $dependent;
                }
            }
        }

        return array_keys($toAnalyze);
    }
}
```

### Когда нужен full reanalysis

```php
final class IncrementalAnalyzer
{
    public function shouldDoFullAnalysis(AnalysisState $state): bool
    {
        // 1. Конфигурация изменилась
        if ($state->isConfigChanged($this->currentConfigHash)) {
            return true;
        }

        // 2. Слишком много изменений (> 30%)
        $changedRatio = count($this->changedFiles) / count($state->files);
        if ($changedRatio > 0.3) {
            return true;
        }

        // 3. Критические зависимости изменились (composer.json/lock)
        if ($this->hasComposerChanges()) {
            return true;
        }

        return false;
    }
}
```

---

## IncrementalAnalyzer

```php
final class IncrementalAnalyzer
{
    public function __construct(
        private readonly Analyzer $analyzer,
        private readonly ChangeDetector $changeDetector,
        private readonly DependencyTracker $dependencyTracker,
        private readonly StateStorageInterface $stateStorage,
    ) {}

    public function analyze(array $paths): AnalysisResult
    {
        $state = $this->stateStorage->load();

        // Если нет состояния или config changed — full analysis
        if ($state === null || $this->shouldDoFullAnalysis($state)) {
            $result = $this->analyzer->analyze($paths);
            $this->stateStorage->save($this->buildState($result));
            return $result;
        }

        // Определяем изменённые файлы
        $changedFiles = $this->changeDetector->detect($paths, $state);

        if (empty($changedFiles)) {
            // Ничего не изменилось — возвращаем cached violations
            return $this->buildResultFromState($state);
        }

        // Находим файлы для анализа (changed + dependents)
        $filesToAnalyze = $this->dependencyTracker->getFilesToAnalyze(
            $changedFiles,
            $state
        );

        // Анализируем только нужные файлы
        $partialResult = $this->analyzer->analyzeFiles($filesToAnalyze);

        // Merge с предыдущим состоянием
        $mergedResult = $this->mergeResults($state, $partialResult);

        // Сохраняем новое состояние
        $this->stateStorage->save($this->buildState($mergedResult));

        return $mergedResult;
    }

    private function mergeResults(
        AnalysisState $state,
        AnalysisResult $partial
    ): AnalysisResult {
        // Берём violations из state для неизменённых файлов
        // И violations из partial для проанализированных
        // ...
    }
}
```

---

## State Storage

### FileStateStorage

```php
final class FileStateStorage implements StateStorageInterface
{
    public function __construct(
        private readonly string $path = '.aimd-state.json',
    ) {}

    public function load(): ?AnalysisState
    {
        if (!file_exists($this->path)) {
            return null;
        }

        $data = json_decode(
            file_get_contents($this->path),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        return AnalysisState::fromArray($data);
    }

    public function save(AnalysisState $state): void
    {
        $data = $state->toArray();

        // Atomic write
        $tmp = $this->path . '.tmp.' . getmypid();
        file_put_contents($tmp, json_encode($data), LOCK_EX);
        rename($tmp, $this->path);
    }
}
```

### SqliteStateStorage

Для проектов с 1000+ файлов JSON становится медленным:

```php
final class SqliteStateStorage implements StateStorageInterface
{
    private const SCHEMA = <<<'SQL'
        CREATE TABLE IF NOT EXISTS file_state (
            path TEXT PRIMARY KEY,
            mtime INTEGER NOT NULL,
            content_hash TEXT NOT NULL,
            metrics BLOB NOT NULL,
            dependencies TEXT NOT NULL,
            violations BLOB NOT NULL
        );

        CREATE TABLE IF NOT EXISTS meta (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_mtime ON file_state(mtime);
    SQL;

    public function load(): ?AnalysisState
    {
        // Lazy load — read only what's needed
    }

    public function getFileState(string $path): ?FileState
    {
        // Single file lookup — O(1)
    }

    public function updateFileState(string $path, FileState $state): void
    {
        // Update single file — O(1)
    }
}
```

---

## CLI Integration

```bash
# Инкрементальный анализ (default если есть state)
bin/aimd analyze src/

# Принудительный full analysis
bin/aimd analyze src/ --no-incremental
bin/aimd analyze src/ --full

# Git-based: анализ только diff от main
bin/aimd analyze src/ --diff=main

# Очистить state
bin/aimd analyze src/ --clear-state
```

---

## Конфигурация

```yaml
incremental:
  enabled: true
  strategy: mtime  # mtime, content-hash, git
  state_file: .aimd-state.json
  # Или SQLite для больших проектов:
  # state_storage: sqlite
  # state_file: .aimd-state.db
```

---

## Edge Cases

### 1. Файл удалён

```php
// В ChangeDetector
public function detectDeleted(array $currentFiles, AnalysisState $state): array
{
    $currentPaths = array_flip(array_map(
        fn($f) => $f->getPathname(),
        $currentFiles
    ));

    $deleted = [];
    foreach ($state->files as $path => $_) {
        if (!isset($currentPaths[$path])) {
            $deleted[] = $path;
        }
    }

    return $deleted;
}
```

### 2. Файл переименован

Git strategy может обнаружить rename:
```bash
git diff --name-status -M  # -M detects renames
```

Для mtime/hash — считаем как delete + add.

### 3. Namespace изменился

Влияет на зависимости. DependencyTracker должен пересчитать dependents.

### 4. Circular dependency добавлена

Global rules (circular deps) требуют full dependency graph. Решение:
- Partial reanalysis для per-file rules
- Full graph rebuild для global rules (быстро, O(N))

---

## Тестовые случаи

```php
class ChangeDetectorTest extends TestCase
{
    public function testDetectsNewFile(): void;
    public function testDetectsModifiedFile(): void;
    public function testDetectsDeletedFile(): void;
    public function testIgnoresUnchangedFile(): void;
    public function testMtimeStrategy(): void;
    public function testContentHashStrategy(): void;
}

class DependencyTrackerTest extends TestCase
{
    public function testFindsDependentsOfChangedFile(): void;
    public function testHandlesTransitiveDependencies(): void;
    public function testNoDuplicatesInResult(): void;
    public function testHandlesCircularDependencies(): void;
}

class IncrementalAnalyzerTest extends TestCase
{
    public function testDoesFullAnalysisWithoutState(): void;
    public function testDoesFullAnalysisOnConfigChange(): void;
    public function testDoesPartialAnalysisOnFileChange(): void;
    public function testMergesResultsCorrectly(): void;
    public function testHandlesDeletedFiles(): void;
    public function testReturnsEmptyOnNoChanges(): void;
}

class StateStorageTest extends TestCase
{
    public function testSaveAndLoad(): void;
    public function testAtomicWrite(): void;
    public function testHandlesMissingFile(): void;
    public function testHandlesCorruptedFile(): void;
}
```

---

## Performance Expectations

| Сценарий | Full Analysis | Incremental |
|----------|---------------|-------------|
| 1000 файлов, 1 изменён | 30s | 0.3s |
| 1000 файлов, 10 изменено | 30s | 2s |
| 1000 файлов, 100 изменено | 30s | 8s |

---

## Definition of Done

- [ ] `ChangeDetector` с mtime и content-hash стратегиями
- [ ] `DependencyTracker` для определения affected файлов
- [ ] `IncrementalAnalyzer` координирует partial analysis
- [ ] `FileStateStorage` для JSON state
- [ ] `SqliteStateStorage` для больших проектов
- [ ] Merge результатов корректен
- [ ] CLI опции `--no-incremental`, `--diff`, `--clear-state`
- [ ] YAML конфигурация
- [ ] Unit-тесты для всех компонентов
- [ ] Integration-тест end-to-end
- [ ] Benchmark показывает ожидаемое ускорение
- [ ] `composer check` проходит
- [ ] Документация обновлена

---

## Будущие улучшения

- [ ] Git strategy с rename detection
- [ ] Watch mode (file system events)
- [ ] Distributed state для CI (S3, Redis)
- [ ] State format versioning и migration
- [ ] Partial graph updates для global rules
