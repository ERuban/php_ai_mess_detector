# Caching — Кеширование AST и метрик

## Обзор

Парсинг PHP в AST — самая дорогая операция. Кеширование позволяет избежать повторного парсинга неизменённых файлов.

## Структура

```
Infrastructure/
├── Ast/
│   ├── PhpFileParser.php           # Базовая реализация
│   ├── CachedFileParser.php        # Decorator с кешированием
│   └── FileParserFactory.php       # Фабрика с учётом конфига
└── Cache/
    ├── CacheInterface.php          # Контракт кеша
    ├── FileCache.php               # Файловая реализация
    └── CacheKeyGenerator.php       # Генерация ключей
```

---

## Уровни кеширования

| Уровень | Что кешируем | Ключ зависит от | Когда инвалидируется |
|---------|--------------|-----------------|---------------------|
| **AST** | Результат парсинга | file + mtime + size + php-parser version | Изменение файла, обновление php-parser |
| **Metrics** | MetricBag файла | AST key + коллекторы | Изменение файла, обновление aimd |

**Приоритет:** AST-кеширование первично (80%+ времени). Кеширование MetricBag — дополнительная оптимизация для incremental runs.

---

## Архитектура

```
FileParserInterface
       ▲
       │ implements
       │
┌──────┴───────┐
│              │
PhpFileParser  CachedFileParser ──► FileParserFactory
               │                         │
               │ wraps (decorator)       │ creates
               ▼                         │
         PhpFileParser ◄─────────────────┘
```

---

## Контракты

### CacheInterface

**Методы:**
- `get(string $key): mixed` — null если не найден
- `set(string $key, mixed $value): void`
- `has(string $key): bool`
- `delete(string $key): void`
- `clear(): void`

### CacheKeyGenerator

Генерирует ключ кеша для файла.

**Методы:**
- `generate(SplFileInfo $file): string`
- `getCacheVersion(): string`

**Компоненты ключа:**

| Компонент | Назначение |
|-----------|------------|
| `realpath` | Абсолютный путь к файлу |
| `mtime` | Время модификации |
| `size` | Размер файла |
| `cacheVersion` | Версия php-parser (для AST) |

**Хеширование:** `xxh128` (быстрый некриптографический хеш)

**Важно:** Для AST-кеша версия aimd **не включается** в ключ — AST не зависит от версии инструмента.

### FileCache

Файловая реализация `CacheInterface`.

**Конструктор:** `__construct(string $directory)`

**Особенности:**
- **Sharding:** первые 2 символа ключа как поддиректория
- **Атомарная запись:** временный файл + rename (POSIX atomic)
- **Сериализация:** igbinary (если доступен) или стандартный serialize

**Атомарная запись (важно для параллелизации):**
```php
public function set(string $key, mixed $value): void
{
    $path = $this->getPath($key);
    $tmp = $path . '.tmp.' . getmypid();

    file_put_contents($tmp, serialize($value));
    rename($tmp, $path); // atomic на POSIX
}
```

Это предотвращает race conditions при параллельной записи из разных workers.

**Структура хранилища:**
```
.aimd-cache/
├── ab/
│   └── cdef1234567890abcdef.cache
├── 12/
│   └── 34567890abcdef1234.cache
└── ...
```

### CachedFileParser (Decorator)

Decorator для `FileParserInterface`.

**Зависимости:**
- `FileParserInterface $inner`
- `CacheInterface $cache`
- `CacheKeyGenerator $keyGenerator`

**Алгоритм parse():**
1. Генерация ключа
2. Cache hit → возврат из кеша
3. Cache miss → парсинг через `$inner`, сохранение

---

## FileParserFactory

Заменяет манипуляции с alias в контейнере.

**Зависимости:**
- `PhpFileParser $parser`
- `CacheInterface $cache`
- `CacheKeyGenerator $keyGenerator`
- `AnalysisConfiguration $config`

**Логика create():**
- `config.cacheEnabled = true` → `CachedFileParser`
- `config.cacheEnabled = false` → `PhpFileParser`

---

## Стратегия инвалидации

### Автоматическая инвалидация

| Событие | Результат |
|---------|-----------|
| Изменение файла | Новый mtime/size → новый ключ → cache miss |
| Обновление php-parser | Новый cacheVersion → все ключи новые |
| Обновление PHP | Новый cacheVersion |

### Ручная инвалидация

- `--clear-cache` — полная очистка директории кеша

### Orphan записи

При удалении/перемещении файла старые записи остаются в кеше, но не используются.

**Стратегии очистки:**
1. `--clear-cache` — удаляет всё
2. GC команда — удаление orphans
3. TTL — автоматическое удаление старых записей

---

## CLI опции

| Опция | Default | Описание |
|-------|---------|----------|
| `--no-cache` | false | Отключить кеширование |
| `--cache-dir` | `.aimd-cache` | Директория кеша |
| `--clear-cache` | false | Очистить кеш перед анализом |

---

## Этапы реализации

### Шаги

1. [ ] CacheInterface
2. [ ] CacheKeyGenerator
3. [ ] FileCache
4. [ ] CachedFileParser
5. [ ] FileParserFactory
6. [ ] CLI опции в AnalyzeCommand
7. [ ] Unit-тесты

### Definition of Done

- Cache miss → парсинг и сохранение
- Cache hit → чтение без парсинга
- Изменение файла → cache miss
- `--clear-cache` очищает кеш
- `--no-cache` отключает кеширование
- FileParserFactory возвращает правильную реализацию

---

## Производительность

### Ожидаемые результаты

| Сценарий | Время относительно cold cache |
|----------|-------------------------------|
| Cold cache | 100% |
| Warm cache | 10-20% |

### Рекомендации

1. **CI/CD:** Кешировать `.aimd-cache` между builds
2. **Git:** Добавить `.aimd-cache/` в `.gitignore`
3. **Большие изменения:** Использовать `--clear-cache` после рефакторинга

---

## Кеширование метрик

При добавлении кеша метрик:

**Ключ кеша:**
```
hash(AST_key + collectors_version)
```

**collectors_version** включает:
- Версию aimd
- Хеш списка активных коллекторов

**Важно:** Violations **не кешируем** — зависят от конфигурации порогов.
