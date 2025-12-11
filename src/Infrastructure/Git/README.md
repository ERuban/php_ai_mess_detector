# Git — Интеграция с Git для анализа изменений

## Обзор

Git интеграция позволяет гибко управлять scope анализа и отчётности:

1. **--analyze** — какие файлы анализировать (парсинг, метрики)
2. **--report** — какие violations показывать в отчёте

## Компоненты

### GitClient

Обёртка над git commands для получения списка изменённых файлов.

**Методы:**
- `isRepository(): bool` — проверка, является ли директория git-репозиторием
- `getRoot(): string` — получение корня репозитория
- `getChangedFiles(string $scope): array` — получение списка изменённых файлов по scope

**Поддерживаемые scope:**
- `staged` — файлы в staging area
- `HEAD` — uncommitted changes (working tree vs HEAD)
- `main..HEAD` — two-dot syntax (изменения в текущей ветке)
- `main...HEAD` — three-dot syntax (изменения с момента merge-base)
- `HEAD~3` — последние N коммитов

### GitScopeParser

Парсит строки формата `git:staged`, `git:main..HEAD` в объект `GitScope`.

**Методы:**
- `parse(string $scope): ?GitScope` — парсинг scope строки
- `isValid(string $scope): bool` — проверка валидности scope

### GitFileDiscovery

Реализация `FileDiscoveryInterface` для `--analyze=git:...`.

**Поведение:**
- Получает список изменённых файлов через `GitClient`
- Фильтрует только PHP файлы (*.php)
- Исключает удалённые файлы
- Проверяет, что файлы входят в указанные paths

### GitScopeFilter

Реализация `ViolationFilterInterface` для `--report=git:...`.

**Поведение:**
- Фильтрует violations, показывая только те, что относятся к изменённым файлам
- По умолчанию включает parent namespace violations (если класс изменён, показывает и namespace violations)
- Режим `--report-strict` отключает показ parent namespace violations

## Use Cases

| Сценарий | --analyze | --report | Aggregated |
|----------|-----------|----------|------------|
| Полный анализ | (весь проект) | (весь проект) | ✅ |
| Быстрый pre-commit | git:staged | (implicit) | ❌ |
| PR review (быстро) | git:main..HEAD | (implicit) | ❌ |
| PR review (полно) | (весь проект) | git:main..HEAD | ✅ |

## CLI Options

| Опция | Описание |
|-------|----------|
| `--analyze=<scope>` | Какие файлы анализировать (git:staged, git:main..HEAD) |
| `--report=<scope>` | Какие violations показывать в отчёте |
| `--staged` | Алиас для --analyze=git:staged |
| `--diff=<ref>` | Алиас для --report=git:<ref>..HEAD |
| `--report-strict` | Показывать только violations точно в изменённых файлах |

## Примеры

```bash
# Pre-commit: только staged файлы
bin/aimd analyze src/ --staged

# PR review: полный анализ, отчёт только по изменениям
bin/aimd analyze src/ --diff=main

# Быстрый PR: анализ только изменённых файлов
bin/aimd analyze src/ --analyze=git:main..HEAD

# Строгий режим: только violations в изменённых файлах
bin/aimd analyze src/ --diff=main --report-strict

# Комбинация с baseline
bin/aimd analyze src/ --diff=main --baseline=baseline.json
```

## Pre-commit Hook Integration

```bash
#!/bin/bash
# .git/hooks/pre-commit

bin/aimd analyze --staged --format=text

if [ $? -ne 0 ]; then
    echo "AI Mess Detector found issues in staged files"
    exit 1
fi
```

## Definition of Done

- ✅ `GitClient` с поддержкой всех scope форматов (staged, HEAD, two-dot, three-dot)
- ✅ `GitScopeParser` парсит git:... синтаксис
- ✅ `GitFileDiscovery` реализует `FileDiscoveryInterface`
- ✅ `GitScopeFilter` фильтрует violations по scope
- ✅ CLI опции `--analyze`, `--report`, `--staged`, `--diff` работают
- ✅ `--report-strict` отключает parent namespaces
- ✅ Валидация: report scope ⊆ analyze scope
- ✅ Warning о недоступности aggregated metrics при partial analyze
- ✅ Pre-commit hook пример работает
- ✅ Unit-тесты с реальным git repo
- ✅ Integration-тест end-to-end
