# Console — CLI приложение

## Обзор

CLI приложение на базе Symfony Console с поддержкой:
- Множественные команды анализа
- Гибкая конфигурация через опции
- Progress reporting для больших проектов
- Git integration для анализа изменений
- Baseline management
- Graph export

## Команды

### AnalyzeCommand

**Name:** `analyze`

**Зависимости (через конструктор):**
- `RuleRegistryInterface` — для CLI option discovery
- `ConfigLoaderInterface` — загрузка конфиг-файлов
- `AnalyzerInterface` — запуск анализа
- `FormatterRegistryInterface` — форматирование вывода
- `CacheFactory` — для --clear-cache
- `ConfigurationProviderInterface` — установка runtime-конфига
- `RuleOptionsFactory` — установка CLI опций

**Arguments:**
- `paths` (required, array) — пути для анализа

**Exit codes:**

| Code | Описание |
|------|----------|
| 0 | Нет нарушений |
| 1 | Есть warnings (но нет errors) |
| 2 | Есть errors |

### BaselineCleanupCommand

Очистка baseline от stale entries (violations, которые уже исправлены).

**Name:** `baseline:cleanup`

**Arguments:**
- `baseline-file` (required) — путь к baseline файлу

### GraphExportCommand

Экспорт графа зависимостей в DOT формат (Graphviz).

**Name:** `graph:export`

**Options:**
- `--output` — путь к выходному файлу (default: stdout)
- `--namespace` — фильтр по namespace prefix

**Формат вывода:**
- DOT format (Graphviz)
- Циклические зависимости выделены красным цветом
- Кластеризация по namespace

### Hook Commands

**HookInstallCommand** — установка pre-commit hook
**HookStatusCommand** — проверка статуса hook
**HookUninstallCommand** — удаление pre-commit hook

## CLI Options (основные)

### Конфигурация и форматирование

| Опция | Короткая | Default | Описание |
|-------|----------|---------|----------|
| `--config` | `-c` | — | Путь к конфиг-файлу |
| `--format` | `-f` | `text` | Формат вывода (text/json/checkstyle/sarif/gitlab) |

### Кеширование

| Опция | Default | Описание |
|-------|---------|----------|
| `--no-cache` | false | Отключить кеширование |
| `--cache-dir` | `.aimd-cache` | Директория кеша |
| `--clear-cache` | false | Очистить кеш перед анализом |
| `--storage` | `auto` | Тип хранилища (auto/sqlite/memory) |

### Git Integration

| Опция | Default | Описание |
|-------|---------|----------|
| `--analyze` | — | Scope файлов для анализа (git:staged, git:main..HEAD) |
| `--report` | — | Scope violations для отчёта |
| `--staged` | false | Алиас для --analyze=git:staged |
| `--diff` | — | Алиас для --report=git:<ref>..HEAD |
| `--report-strict` | false | Показывать только violations в изменённых файлах |

### Логирование и прогресс

| Опция | Default | Описание |
|-------|---------|----------|
| `--log-file` | — | Путь к лог-файлу (JSON Lines) |
| `--log-level` | `info` | Минимальный уровень логирования |
| `--no-progress` | false | Отключить progress bar |

### Baseline

| Опция | Описание |
|-------|----------|
| `--baseline` | Использовать baseline файл |
| `--generate-baseline` | Сгенерировать baseline из текущих violations |
| `--show-resolved` | Показать количество исправленных violations |
| `--baseline-ignore-stale` | Игнорировать stale entries (не fail) |
| `--show-suppressed` | Показать suppressed violations (@aimd-ignore) |
| `--no-suppression` | Игнорировать suppression tags |

### Правила

| Опция | Описание |
|-------|----------|
| `--cc-warning` | Порог цикломатической сложности для warning |
| `--cc-error` | Порог цикломатической сложности для error |
| `--disable-rule` | Отключить правило |
| `--only-rule` | Запустить только указанное правило |
| `--rule-opt` | Опция правила `RULE:OPTION=VALUE` |

Полный список опций доступен через `bin/aimd analyze --help`.

## Progress Reporter

Отображение прогресса анализа для больших проектов.

### ConsoleProgressBar

Реализация с использованием Symfony ProgressBar.

**Особенности:**
- Показывается только для проектов > 10 файлов
- Автоматически отключается для non-TTY (CI, pipes)
- Отключается в quiet mode (`-q`)
- Показывает текущий файл, прогресс, ETA, memory usage

**Формат вывода:**
```
Analyzing src/...
 142/500 [========>-------------------]  28% < 1 min  16 MB
 Analyzing UserService.php
```

**Автоматическое отключение:**
- Non-TTY output (CI, pipes)
- Quiet mode (`-q`)
- Verbose mode (`-v`, `-vv`, `-vvv`) — показывается детальное логирование вместо progress bar

## Примеры использования

```bash
# Полный анализ проекта
bin/aimd analyze src/

# С конфиг-файлом
bin/aimd analyze src/ --config=aimd.yaml

# Разные форматы вывода
bin/aimd analyze src/ --format=json
bin/aimd analyze src/ --format=checkstyle

# Pre-commit: только staged файлы
bin/aimd analyze src/ --staged

# PR review: полный анализ, отчёт только по изменениям
bin/aimd analyze src/ --diff=main

# С baseline
bin/aimd analyze src/ --baseline=baseline.json

# Генерация baseline
bin/aimd analyze src/ --generate-baseline=baseline.json

# Экспорт графа зависимостей
bin/aimd graph:export src/ --output=graph.dot

# Git hooks
bin/aimd hook:install
bin/aimd hook:status
bin/aimd hook:uninstall
```

## Definition of Done

- ✅ `AnalyzeCommand` работает с всеми опциями
- ✅ Exit codes корректные (0/1/2)
- ✅ Progress bar работает для больших проектов
- ✅ Git integration через опции --staged, --diff
- ✅ Baseline management через опции
- ✅ GraphExportCommand экспортирует граф
- ✅ Hook commands управляют pre-commit hook
- ✅ Форматирование вывода через FormatterRegistry
- ✅ Unit-тесты для команд
- ✅ Integration-тесты end-to-end
