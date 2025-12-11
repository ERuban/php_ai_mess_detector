# Logging — PSR-3 логирование

## Обзор

Интеграция PSR-3 логгера для отладки, мониторинга и логирования parse errors.

**Log Levels:**

| Level | Использование |
|-------|---------------|
| DEBUG | Детали парсинга каждого файла |
| INFO | Прогресс анализа (N files processed) |
| WARNING | Parse errors, deprecated features |
| ERROR | Critical failures |

## Компоненты

### ConsoleLogger

Реализация PSR-3 `LoggerInterface` с выводом в Symfony Console Output.

**Особенности:**
- Форматирование с timestamp и level
- Цветной вывод для разных уровней (error/warning/info)
- Фильтрация по минимальному уровню
- DEBUG сообщения только с `-v` флагом

**Формат вывода:**
```
[10:15:30] [INFO] Starting analysis
[10:15:31] [WARNING] Failed to parse file {"file":"src/Legacy.php","error":"Syntax error"}
[10:15:45] [INFO] Analysis complete {"violations":23}
```

### FileLogger

Реализация PSR-3 `LoggerInterface` с выводом в файл в формате JSON Lines.

**Особенности:**
- Каждая запись — отдельная строка JSON
- Автоматическое создание директорий
- Запись всех уровней (включая DEBUG)

**Формат вывода:**
```json
{"timestamp":"2025-12-07T10:15:30+00:00","level":"info","message":"Starting analysis","context":{"paths":["src/"]}}
{"timestamp":"2025-12-07T10:15:30+00:00","level":"debug","message":"Parsing file","context":{"file":"src/Foo.php"}}
```

### LoggerFactory

Создаёт appropriate logger на основе CLI опций.

**Логика:**
- Console logger создаётся при `-v` флаге
- File logger создаётся при `--log-file`
- Возвращает composite logger если оба активны
- Возвращает `NullLogger` по умолчанию

## Интеграция

Logger передаётся в:
- `Analyzer` — логирование прогресса и ошибок
- `PhpFileParser` — логирование parse errors

**Parse errors:**
- Логируются с уровнем WARNING
- Анализ продолжается для остальных файлов
- Итоговая статистика показывает количество ошибок

## CLI Options

| Опция | Описание |
|-------|----------|
| `--log-file=<path>` | Путь к лог-файлу (JSON Lines) |
| `--log-level=<level>` | Минимальный уровень логирования (debug/info/warning/error) |
| `-v` | Включить INFO логи в консоль |
| `-vvv` | Включить DEBUG логи в консоль |

## Примеры

```bash
# Verbose console output
bin/aimd analyze src/ -v

# Very verbose (debug level)
bin/aimd analyze src/ -vvv

# Log to file
bin/aimd analyze src/ --log-file=/tmp/aimd.log

# Set log level
bin/aimd analyze src/ --log-level=debug --log-file=/tmp/aimd.log
```

## Definition of Done

- ✅ `ConsoleLogger` реализован с PSR-3 интерфейсом
- ✅ `FileLogger` реализован с JSON Lines форматом
- ✅ `LoggerFactory` создаёт appropriate logger
- ✅ Logger интегрирован в `Analyzer` (прогресс и ошибки)
- ✅ Logger интегрирован в `PhpFileParser` (parse errors)
- ✅ CLI опции `--log-file`, `--log-level` работают
- ✅ `-v` флаг включает console logging
- ✅ Parse errors логируются, но анализ продолжается
- ✅ Unit-тесты для всех логгеров
