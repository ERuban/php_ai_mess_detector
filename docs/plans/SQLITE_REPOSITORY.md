# SQLite Metric Repository

**Этап:** 2 (Производительность)
**ID:** 2.3
**Сложность:** Средняя
**Зависимости:** Нет

---

## Обзор

Для проектов с 10,000+ файлов `InMemoryMetricRepository` потребляет слишком много памяти. SQLite решает эту проблему:

| Проект | Файлов | InMemory | SQLite |
|--------|--------|----------|--------|
| Малый | 100 | 10 MB | Overkill |
| Средний | 1,000 | 100 MB | Optional |
| Большой | 10,000 | 1 GB | Рекомендуется |
| Enterprise | 50,000+ | OOM | Обязательно |

### Преимущества SQLite

1. **Память** — данные на диске, в памяти только активные
2. **Persistence** — state сохраняется между запусками
3. **Query** — SQL для сложных запросов по метрикам
4. **Incremental** — обновление отдельных файлов без full reload

---

## Архитектура

### Файловая структура

```
src/Analysis/Repository/
├── MetricRepositoryInterface.php    # существующий
├── InMemoryMetricRepository.php     # существующий
├── SqliteMetricRepository.php       # НОВЫЙ
└── MetricRepositoryFactory.php      # НОВЫЙ: выбор реализации
```

### Database Schema

```sql
-- Метрики на уровне файла
CREATE TABLE file_metrics (
    id INTEGER PRIMARY KEY,
    path TEXT UNIQUE NOT NULL,
    namespace TEXT,
    metrics BLOB NOT NULL,  -- serialized MetricBag
    collected_at INTEGER NOT NULL,
    content_hash TEXT
);

-- Метрики на уровне класса
CREATE TABLE class_metrics (
    id INTEGER PRIMARY KEY,
    file_id INTEGER NOT NULL REFERENCES file_metrics(id) ON DELETE CASCADE,
    namespace TEXT,
    class_name TEXT NOT NULL,
    symbol_path TEXT UNIQUE NOT NULL,
    metrics BLOB NOT NULL,
    line INTEGER
);

-- Метрики на уровне метода
CREATE TABLE method_metrics (
    id INTEGER PRIMARY KEY,
    class_id INTEGER REFERENCES class_metrics(id) ON DELETE CASCADE,
    file_id INTEGER NOT NULL REFERENCES file_metrics(id) ON DELETE CASCADE,
    namespace TEXT,
    class_name TEXT,
    method_name TEXT NOT NULL,
    symbol_path TEXT UNIQUE NOT NULL,
    metrics BLOB NOT NULL,
    line INTEGER
);

-- Метрики на уровне namespace (агрегированные)
CREATE TABLE namespace_metrics (
    id INTEGER PRIMARY KEY,
    namespace TEXT UNIQUE NOT NULL,
    metrics BLOB NOT NULL,
    aggregated_at INTEGER NOT NULL
);

-- Зависимости между классами
CREATE TABLE dependencies (
    id INTEGER PRIMARY KEY,
    from_class TEXT NOT NULL,
    to_class TEXT NOT NULL,
    type TEXT NOT NULL,  -- 'extends', 'implements', 'uses', 'new', 'static'
    UNIQUE(from_class, to_class, type)
);

-- Индексы для быстрого поиска
CREATE INDEX idx_file_path ON file_metrics(path);
CREATE INDEX idx_file_namespace ON file_metrics(namespace);
CREATE INDEX idx_class_namespace ON class_metrics(namespace);
CREATE INDEX idx_class_symbol ON class_metrics(symbol_path);
CREATE INDEX idx_method_symbol ON method_metrics(symbol_path);
CREATE INDEX idx_method_class ON method_metrics(class_id);
CREATE INDEX idx_deps_from ON dependencies(from_class);
CREATE INDEX idx_deps_to ON dependencies(to_class);
```

---

## SqliteMetricRepository

```php
final class SqliteMetricRepository implements MetricRepositoryInterface
{
    private PDO $pdo;

    public function __construct(string $dbPath = '.aimd-metrics.db')
    {
        $this->pdo = new PDO("sqlite:$dbPath");
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->initSchema();
        $this->optimizeForWrite();
    }

    private function initSchema(): void
    {
        $this->pdo->exec(self::SCHEMA);
    }

    private function optimizeForWrite(): void
    {
        // WAL mode для concurrent reads
        $this->pdo->exec('PRAGMA journal_mode = WAL');
        // Sync only on commit
        $this->pdo->exec('PRAGMA synchronous = NORMAL');
        // 64MB cache
        $this->pdo->exec('PRAGMA cache_size = -65536');
        // Memory-mapped I/O
        $this->pdo->exec('PRAGMA mmap_size = 268435456');
    }

    // === Store Methods ===

    public function storeFileMetrics(
        string $path,
        MetricBag $metrics,
        ?string $namespace = null,
        ?string $contentHash = null
    ): int {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT OR REPLACE INTO file_metrics
                (path, namespace, metrics, collected_at, content_hash)
            VALUES
                (:path, :namespace, :metrics, :time, :hash)
        SQL);

        $stmt->execute([
            'path' => $path,
            'namespace' => $namespace,
            'metrics' => serialize($metrics),
            'time' => time(),
            'hash' => $contentHash,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function storeClassMetrics(
        int $fileId,
        string $symbolPath,
        MetricBag $metrics,
        ?string $namespace = null,
        ?string $className = null,
        ?int $line = null
    ): int {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT OR REPLACE INTO class_metrics
                (file_id, symbol_path, namespace, class_name, metrics, line)
            VALUES
                (:file_id, :symbol, :namespace, :class, :metrics, :line)
        SQL);

        $stmt->execute([
            'file_id' => $fileId,
            'symbol' => $symbolPath,
            'namespace' => $namespace,
            'class' => $className,
            'metrics' => serialize($metrics),
            'line' => $line,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function storeMethodMetrics(
        int $fileId,
        ?int $classId,
        string $symbolPath,
        MetricBag $metrics,
        ?string $namespace = null,
        ?string $className = null,
        string $methodName = '',
        ?int $line = null
    ): void {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT OR REPLACE INTO method_metrics
                (file_id, class_id, symbol_path, namespace, class_name,
                 method_name, metrics, line)
            VALUES
                (:file_id, :class_id, :symbol, :namespace, :class,
                 :method, :metrics, :line)
        SQL);

        $stmt->execute([
            'file_id' => $fileId,
            'class_id' => $classId,
            'symbol' => $symbolPath,
            'namespace' => $namespace,
            'class' => $className,
            'method' => $methodName,
            'metrics' => serialize($metrics),
            'line' => $line,
        ]);
    }

    // === Query Methods ===

    public function getForSymbol(SymbolPath $path): ?MetricBag
    {
        $table = match ($path->type) {
            SymbolType::File => 'file_metrics',
            SymbolType::Class_ => 'class_metrics',
            SymbolType::Method => 'method_metrics',
            SymbolType::Namespace => 'namespace_metrics',
        };

        $column = $path->type === SymbolType::File ? 'path' : 'symbol_path';
        if ($path->type === SymbolType::Namespace) {
            $column = 'namespace';
        }

        $stmt = $this->pdo->prepare(
            "SELECT metrics FROM $table WHERE $column = :path"
        );
        $stmt->execute(['path' => $path->toString()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return unserialize($row['metrics']);
    }

    /**
     * @return Generator<string, MetricBag>
     */
    public function all(SymbolType $type): Generator
    {
        $table = match ($type) {
            SymbolType::File => 'file_metrics',
            SymbolType::Class_ => 'class_metrics',
            SymbolType::Method => 'method_metrics',
            SymbolType::Namespace => 'namespace_metrics',
        };

        $column = $type === SymbolType::File ? 'path' :
            ($type === SymbolType::Namespace ? 'namespace' : 'symbol_path');

        // Use cursor for memory efficiency
        $stmt = $this->pdo->prepare(
            "SELECT $column as path, metrics FROM $table"
        );
        $stmt->execute();

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $row['path'] => unserialize($row['metrics']);
        }
    }

    public function getMethodsForClass(string $classSymbolPath): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT symbol_path, metrics, line
            FROM method_metrics
            WHERE class_id = (
                SELECT id FROM class_metrics WHERE symbol_path = :class
            )
        SQL);

        $stmt->execute(['class' => $classSymbolPath]);

        $methods = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $methods[$row['symbol_path']] = [
                'metrics' => unserialize($row['metrics']),
                'line' => $row['line'],
            ];
        }

        return $methods;
    }

    // === Batch Operations ===

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollback(): void
    {
        $this->pdo->rollBack();
    }

    /**
     * Удаляет метрики для файла и всех его символов.
     */
    public function removeFile(string $path): void
    {
        // CASCADE удалит связанные class_metrics и method_metrics
        $stmt = $this->pdo->prepare(
            'DELETE FROM file_metrics WHERE path = :path'
        );
        $stmt->execute(['path' => $path]);
    }

    // === Statistics ===

    public function getStats(): array
    {
        return [
            'files' => $this->count('file_metrics'),
            'classes' => $this->count('class_metrics'),
            'methods' => $this->count('method_metrics'),
            'namespaces' => $this->count('namespace_metrics'),
            'db_size' => filesize($this->dbPath),
        ];
    }

    private function count(string $table): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM $table"
        )->fetchColumn();
    }
}
```

---

## MetricRepositoryFactory

```php
final class MetricRepositoryFactory
{
    /**
     * Создаёт подходящий repository на основе размера проекта.
     */
    public function create(
        array $files,
        ?string $configuredType = null
    ): MetricRepositoryInterface {
        // Explicit configuration takes priority
        if ($configuredType === 'sqlite') {
            return new SqliteMetricRepository();
        }

        if ($configuredType === 'memory') {
            return new InMemoryMetricRepository();
        }

        // Auto-detect based on file count
        if (count($files) > 1000) {
            return new SqliteMetricRepository();
        }

        return new InMemoryMetricRepository();
    }
}
```

---

## Интеграция в Analyzer

```php
final class Analyzer
{
    public function analyze(array $paths): AnalysisResult
    {
        $files = $this->discovery->discover($paths);

        // Choose repository based on project size
        $repository = $this->repositoryFactory->create(
            $files,
            $this->config->get('repository.type')
        );

        // Use transaction for batch inserts
        if ($repository instanceof SqliteMetricRepository) {
            $repository->beginTransaction();
        }

        try {
            foreach ($files as $file) {
                $this->collectAndStore($file, $repository);
            }

            if ($repository instanceof SqliteMetricRepository) {
                $repository->commit();
            }
        } catch (Throwable $e) {
            if ($repository instanceof SqliteMetricRepository) {
                $repository->rollback();
            }
            throw $e;
        }

        // Continue with aggregation and analysis...
    }
}
```

---

## Конфигурация

```yaml
repository:
  type: auto  # auto, memory, sqlite
  sqlite:
    path: .aimd-metrics.db
    cache_size: 65536  # KB
```

### CLI

```bash
# Явный выбор
bin/aimd analyze src/ --repository=sqlite
bin/aimd analyze src/ --repository=memory

# Кастомный путь
bin/aimd analyze src/ --db-path=/tmp/metrics.db
```

---

## Query Examples

SQLite позволяет делать сложные запросы:

```sql
-- Топ-10 самых сложных методов
SELECT
    symbol_path,
    json_extract(metrics, '$.ccn') as ccn
FROM method_metrics
ORDER BY ccn DESC
LIMIT 10;

-- Классы с высоким coupling
SELECT
    c.symbol_path,
    COUNT(d.to_class) as dependencies
FROM class_metrics c
JOIN dependencies d ON d.from_class = c.symbol_path
GROUP BY c.symbol_path
HAVING dependencies > 10
ORDER BY dependencies DESC;

-- Метрики по namespace
SELECT
    namespace,
    COUNT(*) as classes,
    AVG(json_extract(metrics, '$.loc')) as avg_loc
FROM class_metrics
GROUP BY namespace
ORDER BY classes DESC;

-- Файлы изменённые после даты (для incremental)
SELECT path FROM file_metrics
WHERE collected_at < :since;
```

---

## CLI Query Command

```bash
# Интерактивный SQL режим
bin/aimd query

# Выполнить запрос
bin/aimd query "SELECT * FROM class_metrics LIMIT 5"

# Экспорт в CSV
bin/aimd query "SELECT * FROM method_metrics" --format=csv > metrics.csv
```

---

## Тестовые случаи

```php
class SqliteMetricRepositoryTest extends TestCase
{
    private SqliteMetricRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new SqliteMetricRepository(':memory:');
    }

    public function testStoreAndRetrieveFileMetrics(): void
    {
        $metrics = new MetricBag(['loc' => 100, 'lloc' => 80]);

        $fileId = $this->repo->storeFileMetrics(
            '/src/Foo.php',
            $metrics,
            namespace: 'App'
        );

        $retrieved = $this->repo->getForSymbol(
            SymbolPath::forFile('/src/Foo.php')
        );

        $this->assertEquals($metrics, $retrieved);
    }

    public function testStoreClassAndMethodMetrics(): void
    {
        $fileId = $this->repo->storeFileMetrics('/src/Foo.php', new MetricBag());

        $classId = $this->repo->storeClassMetrics(
            $fileId,
            'App::Foo',
            new MetricBag(['methods' => 5])
        );

        $this->repo->storeMethodMetrics(
            $fileId,
            $classId,
            'App::Foo::bar',
            new MetricBag(['ccn' => 3])
        );

        $methods = $this->repo->getMethodsForClass('App::Foo');
        $this->assertCount(1, $methods);
    }

    public function testGeneratorDoesNotLoadAllInMemory(): void
    {
        // Insert 10000 records
        for ($i = 0; $i < 10000; $i++) {
            $this->repo->storeFileMetrics("/src/File$i.php", new MetricBag());
        }

        $memoryBefore = memory_get_usage();

        foreach ($this->repo->all(SymbolType::File) as $path => $metrics) {
            // Process one at a time
        }

        $memoryAfter = memory_get_usage();

        // Memory should not spike
        $this->assertLessThan(
            10 * 1024 * 1024, // 10MB
            $memoryAfter - $memoryBefore
        );
    }

    public function testTransactionRollback(): void
    {
        $this->repo->beginTransaction();
        $this->repo->storeFileMetrics('/src/Foo.php', new MetricBag());
        $this->repo->rollback();

        $result = $this->repo->getForSymbol(
            SymbolPath::forFile('/src/Foo.php')
        );

        $this->assertNull($result);
    }

    public function testRemoveFileCascades(): void
    {
        $fileId = $this->repo->storeFileMetrics('/src/Foo.php', new MetricBag());
        $classId = $this->repo->storeClassMetrics($fileId, 'App::Foo', new MetricBag());
        $this->repo->storeMethodMetrics($fileId, $classId, 'App::Foo::bar', new MetricBag());

        $this->repo->removeFile('/src/Foo.php');

        $this->assertNull($this->repo->getForSymbol(SymbolPath::forClass('App', 'Foo')));
        $this->assertNull($this->repo->getForSymbol(SymbolPath::forMethod('App', 'Foo', 'bar')));
    }
}

class MetricRepositoryFactoryTest extends TestCase
{
    public function testAutoSelectsMemoryForSmallProjects(): void
    {
        $factory = new MetricRepositoryFactory();
        $repo = $factory->create(range(1, 100)); // 100 files

        $this->assertInstanceOf(InMemoryMetricRepository::class, $repo);
    }

    public function testAutoSelectsSqliteForLargeProjects(): void
    {
        $factory = new MetricRepositoryFactory();
        $repo = $factory->create(range(1, 2000)); // 2000 files

        $this->assertInstanceOf(SqliteMetricRepository::class, $repo);
    }

    public function testRespectsExplicitConfig(): void
    {
        $factory = new MetricRepositoryFactory();
        $repo = $factory->create(range(1, 100), 'sqlite');

        $this->assertInstanceOf(SqliteMetricRepository::class, $repo);
    }
}
```

---

## Definition of Done

- [ ] `SqliteMetricRepository` реализован с полной схемой
- [ ] Generator-based итерация для memory efficiency
- [ ] Batch operations с транзакциями
- [ ] Cascade delete для файлов
- [ ] `MetricRepositoryFactory` для auto-detection
- [ ] CLI опции `--repository`, `--db-path`
- [ ] YAML конфигурация
- [ ] Unit-тесты с in-memory SQLite
- [ ] Integration-тест с реальным DB файлом
- [ ] Memory benchmark показывает улучшение
- [ ] `composer check` проходит
- [ ] Документация обновлена

---

## Будущие улучшения

- [ ] Query CLI command для ad-hoc анализа
- [ ] Index optimization для специфичных queries
- [ ] Export в другие форматы (Parquet, CSV)
- [ ] Remote storage (PostgreSQL, MySQL) для CI
- [ ] Metric history tracking (trends over time)
