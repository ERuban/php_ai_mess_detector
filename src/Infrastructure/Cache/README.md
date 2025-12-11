# Cache — Кеширование AST

## Обзор

Парсинг PHP в AST — самая дорогая операция. Кеширование позволяет избежать повторного парсинга неизменённых файлов.

**Производительность:**

| Сценарий | Время относительно cold cache |
|----------|-------------------------------|
| Cold cache | 100% |
| Warm cache | 10-20% |

## Уровни кеширования

| Уровень | Что кешируем | Ключ зависит от | Когда инвалидируется |
|---------|--------------|-----------------|---------------------|
| **AST** | Результат парсинга | file + mtime + size + php-parser version | Изменение файла, обновление php-parser |
| **Metrics** | MetricBag файла | AST key + коллекторы | Изменение файла, обновление aimd |

**Приоритет:** AST-кеширование первично (80%+ времени). Кеширование MetricBag — дополнительная оптимизация для incremental runs.

## Компоненты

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

**Важно:** Для AST-кеша версия aimd НЕ включается в ключ — AST не зависит от версии инструмента.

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

### CacheFactory

Lazy-создание кеша на основе runtime-конфигурации.

**Метод:**
- `create(): CacheInterface` — создаёт FileCache с путём из ConfigurationProvider

**Особенности:**
- Кеш создаётся при первом обращении
- Использует cacheDir из текущей конфигурации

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

## Интеграция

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

### FileParserFactory

Фабрика с учётом runtime-конфигурации.

**Зависимости:**
- `PhpFileParser $parser`
- `CacheInterface $cache`
- `CacheKeyGenerator $keyGenerator`
- `ConfigurationProviderInterface $configurationProvider`

**Метод:**
- `create(): FileParserInterface` — возвращает `CachedFileParser` или `PhpFileParser` в зависимости от `config.cacheEnabled`

## Рекомендации

1. **CI/CD:** Кешировать `.aimd-cache` между builds
2. **Git:** Добавить `.aimd-cache/` в `.gitignore`
3. **Большие изменения:** Использовать `--clear-cache` после рефакторинга

## CLI Options

| Опция | Описание |
|-------|----------|
| `--no-cache` | Отключить кеширование |
| `--cache-dir` | Директория кеша (default: .aimd-cache) |
| `--clear-cache` | Очистить кеш перед анализом |

## Примеры

```bash
# Отключить кеш
bin/aimd analyze src/ --no-cache

# Очистить кеш перед анализом
bin/aimd analyze src/ --clear-cache

# Кастомная директория кеша
bin/aimd analyze src/ --cache-dir=/tmp/aimd-cache
```

## Definition of Done

- ✅ Cache miss → парсинг и сохранение
- ✅ Cache hit → чтение без парсинга
- ✅ Изменение файла → cache miss
- ✅ `--clear-cache` очищает кеш
- ✅ `--no-cache` отключает кеширование
- ✅ FileParserFactory возвращает правильную реализацию
- ✅ Атомарная запись через rename
- ✅ Unit-тесты для FileCache
- ✅ Integration-тест показывает ускорение
