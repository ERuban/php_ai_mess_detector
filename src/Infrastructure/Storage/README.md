# Storage — Хранилище метрик

## Обзор

Единая архитектура хранения метрик на базе SQLite, решающая две задачи:

1. **Metrics Cache** — избежание повторного анализа неизменённых файлов
2. **Memory Efficiency** — экономия памяти для больших проектов (10K+ файлов)

**Сценарии ускорения:**

| Сценарий | Без кеша | С кешом | Ускорение |
|----------|----------|---------|-----------|
| 1000 файлов, 0 изменено | 30s | 0.5s | 60x |
| 1000 файлов, 1 изменён | 30s | 0.8s | 37x |
| 10000 файлов, InMemory | OOM | 10s | — |

## Архитектурное решение

**Разделение хранилищ:**

| Данные | Хранилище | Причина |
|--------|-----------|---------|
| AST | File-based | Большие объекты, быстрая PHP сериализация |
| Метрики | SQLite | Много мелких записей, нужны запросы |
| Зависимости | SQLite | Граф, нужны JOIN'ы |
| Aggregated | SQLite | Нужны GROUP BY |

```
.aimd-cache/
├── ast/
│   ├── a1b2c3.php      # Сериализованные AST
│   └── d4e5f6.php
└── metrics.db          # SQLite база
```

## Компоненты

### StorageInterface

Абстракция над хранилищем метрик.

**Основные операции:**
- `getFile(string $path): ?FileRecord` — получение информации о файле
- `storeFile(FileRecord $record): int` — сохранение файла
- `hasFileChanged(string $path, string $contentHash): bool` — проверка изменений
- `getMetrics(SymbolPath $path): ?array` — получение метрик по symbol path
- `storeMetrics(SymbolPath $path, array $metrics): void` — сохранение метрик
- `allMetrics(SymbolType $type): iterable` — получение всех метрик типа (Generator)

**Транзакции:**
- `beginTransaction(): void`
- `commit(): void`
- `rollback(): void`

### SqliteStorage

Реализация `StorageInterface` на базе SQLite.

**Database Schema:**

```sql
-- Информация о файлах
CREATE TABLE files (
    id INTEGER PRIMARY KEY,
    path TEXT UNIQUE NOT NULL,
    content_hash TEXT NOT NULL,
    mtime INTEGER NOT NULL,
    size INTEGER NOT NULL,
    namespace TEXT,
    collected_at INTEGER NOT NULL
);

-- Метрики на уровне файла/класса/метода
CREATE TABLE file_metrics (...);
CREATE TABLE class_metrics (...);
CREATE TABLE method_metrics (...);

-- Агрегированные метрики
CREATE TABLE aggregated_metrics (...);
```

**Оптимизации:**
- WAL mode для concurrent reads
- 64MB cache size
- Memory-mapped I/O (256MB)
- Prepared statements для всех запросов

### InMemoryStorage

Реализация `StorageInterface` в памяти для малых проектов (<1000 файлов).

**Использование:**
- Простая реализация на PHP массивах
- Используется по умолчанию для малых проектов
- Нет персистентности

### StorageFactory

Автоматический выбор хранилища на основе размера проекта.

**Логика:**
- Explicit config (`storage: sqlite` или `storage: memory`)
- Auto-detect: SQLite для проектов > 1000 файлов
- InMemory для малых проектов по умолчанию

### ChangeDetector

Определение изменений файлов для cache invalidation.

**Методы:**
- `getContentHash(SplFileInfo $file): string` — hash содержимого (xxh3)
- `quickCheck(SplFileInfo $file, int $cachedMtime, int $cachedSize): bool` — быстрая проверка по mtime+size

**Cache Invalidation Rules:**
- File changed (content_hash) → Invalidate file + children
- File deleted → CASCADE removes all metrics
- Config changed → НЕ инвалидирует metrics cache (метрики не зависят от config)
- AIMD version changed → Full cache clear

## CLI Options

| Опция | Описание |
|-------|----------|
| `--storage=<type>` | Тип хранилища (auto/sqlite/memory) |
| `--cache-dir=<path>` | Директория кеша (default: .aimd-cache) |
| `--no-cache` | Отключить кеш |

## Примеры

```bash
# Анализ с auto-detect storage
bin/aimd analyze src/

# Явно указать SQLite
bin/aimd analyze src/ --storage=sqlite

# Очистить кеш
bin/aimd cache:clear
bin/aimd cache:clear --only=metrics
bin/aimd cache:clear --only=ast

# Статистика кеша
bin/aimd cache:stats

# Vacuum (сжатие SQLite)
bin/aimd cache:vacuum
```

## Definition of Done

- ✅ `StorageInterface` определён
- ✅ `SqliteStorage` реализован с полной схемой
- ✅ `InMemoryStorage` для малых проектов
- ✅ `StorageFactory` с auto-detection (> 1000 файлов → SQLite)
- ✅ WAL mode и оптимизации SQLite (64MB cache, mmap)
- ✅ Generator-based итерация для memory efficiency
- ✅ CASCADE delete при удалении файла
- ✅ `ChangeDetector` с content hash (xxh3)
- ✅ CLI опции `--storage`, `--cache-dir`, `--no-cache`
- ✅ Unit-тесты для SqliteStorage
- ✅ Integration-тест показывает ускорение
- ✅ Memory benchmark для больших проектов
