# Reporting — Форматирование вывода

## Обзор

Reporting отвечает за форматирование результатов анализа для вывода пользователю. Поддерживает разные форматы через реестр форматтеров.

## Совместимость с PHPMD

**Принцип:** форматы вывода должны быть совместимы с PHPMD для безболезненной замены инструмента.

| Аспект | Совместимость | Комментарий |
|--------|---------------|-------------|
| **Форматы вывода** | ✅ Полная | text, json, xml, checkstyle — идентичны PHPMD |
| **Входные параметры** | ❌ Нет | Наши опции богаче, совместимость ограничит |
| **Конфигурация** | ❌ Нет | Свой формат YAML, другая структура |

### Форматы, совместимые с PHPMD

- **text** — текстовый вывод (идентичный формат)
- **xml** — XML формат PHPMD
- **json** — JSON формат PHPMD
- **checkstyle** — Checkstyle XML

Это позволяет:
1. Заменить PHPMD в CI/CD без изменения пайплайнов
2. Использовать существующие IDE-плагины для PHPMD
3. Интегрироваться с существующими инструментами

## Структура

```
Reporting/
├── Report.php                    # Агрегат отчёта
├── ReportBuilder.php             # Builder для создания отчёта
└── Formatter/
    ├── FormatterInterface.php    # Контракт форматтера
    ├── FormatterRegistryInterface.php  # Контракт реестра
    ├── FormatterRegistry.php     # Реализация реестра
    └── TextFormatter.php         # Текстовый вывод
```

## Контракты

### FormatterInterface

```php
namespace AiMessDetector\Reporting\Formatter;

use AiMessDetector\Reporting\Report;

interface FormatterInterface
{
    /**
     * Форматирует отчёт в строку для вывода.
     */
    public function format(Report $report): string;

    /**
     * Уникальное имя форматтера (используется в --format=NAME).
     */
    public function getName(): string;
}
```

### FormatterRegistryInterface

```php
namespace AiMessDetector\Reporting\Formatter;

interface FormatterRegistryInterface
{
    /**
     * Возвращает форматтер по имени.
     *
     * @throws \InvalidArgumentException Если форматтер не найден
     */
    public function get(string $name): FormatterInterface;

    /**
     * Проверяет наличие форматтера.
     */
    public function has(string $name): bool;

    /**
     * Возвращает список доступных форматтеров.
     *
     * @return string[]
     */
    public function getAvailableNames(): array;
}
```

### FormatterRegistry

Реализация реестра — хранит форматтеры по имени, выбрасывает `InvalidArgumentException` при запросе несуществующего.

### Report (Value Object)

```php
final readonly class Report
{
    public function __construct(
        public array $violations,
        public int $filesAnalyzed,
        public int $filesSkipped,
        public float $duration,
        public int $errorCount,
        public int $warningCount,
    ) {}

    public function isEmpty(): bool;
    public function getTotalViolations(): int;
}
```

### TextFormatter

**Name:** `text`

**Формат вывода:**
- Header с названием
- Violations (если есть) или "No violations found"
- Summary: files analyzed/skipped, errors, warnings, time

## Пример вывода

### Без нарушений

```
AI Mess Detector Report
==================================================

No violations found.

--------------------------------------------------
Files: 42 analyzed, 0 skipped | Errors: 0 | Warnings: 0 | Time: 0.15s
```

### С нарушениями

```
AI Mess Detector Report
==================================================

Violations:

  [ERROR] src/Service/UserService.php:42
    App\Service\UserService::calculateDiscount
    Rule: cyclomatic-complexity
    Cyclomatic complexity of 25 exceeds threshold

  [WARNING] src/Service/UserService.php:120
    App\Service\UserService::processOrder
    Rule: cyclomatic-complexity
    Cyclomatic complexity of 12 exceeds threshold

  [ERROR] src/Service/OrderService.php
    App\Service
    Rule: namespace-size
    Namespace contains 16 classes (threshold: 10)

--------------------------------------------------
Files: 42 analyzed, 1 skipped | Errors: 2 | Warnings: 1 | Time: 0.23s
```

**Примечание:** Для namespace-level нарушений `Location.file` = первый файл namespace (для IDE-клика), символ берётся из `SymbolPath`.

## Этапы реализации

### Шаги

1. [ ] Создать FormatterInterface
2. [ ] Создать FormatterRegistryInterface
3. [ ] Создать FormatterRegistry
4. [ ] Создать Report Value Object
5. [ ] Реализовать TextFormatter
6. [ ] Зарегистрировать в DI контейнере
7. [ ] Интегрировать в AnalyzeCommand

### Definition of Done

- TextFormatter корректно форматирует пустой отчёт
- TextFormatter корректно форматирует отчёт с violations
- FormatterRegistry находит formatter по имени
- Разные severity отображаются по-разному
- Показывается количество skipped файлов

## Реализованные форматы

| Формат | Имя | Описание |
|--------|-----|----------|
| Text | `text` | Человекочитаемый текстовый вывод |
| JSON | `json` | PHPMD-совместимый JSON для CI/CD |
| Checkstyle | `checkstyle` | Checkstyle XML для CI систем |

## Добавление нового форматтера

### 1. Реализуйте FormatterInterface

```php
<?php

declare(strict_types=1);

namespace AiMessDetector\Reporting\Formatter;

use AiMessDetector\Reporting\Report;

final class MyFormatter implements FormatterInterface
{
    public function format(Report $report): string
    {
        // Ваша логика форматирования
        $output = '';

        foreach ($report->violations as $violation) {
            $output .= sprintf(
                "%s: %s at %s:%d\n",
                $violation->severity->displayName(),
                $violation->message,
                $violation->location->file,
                $violation->location->line,
            );
        }

        return $output;
    }

    public function getName(): string
    {
        return 'myformat';  // Имя для CLI: --format=myformat
    }
}
```

### 2. Зарегистрируйте в DI контейнере

```php
// src/Infrastructure/DependencyInjection/ContainerFactory.php
private function registerFormatters(ContainerBuilder $container): void
{
    // ... existing formatters ...

    $container->register(MyFormatter::class)
        ->addTag(FormatterCompilerPass::TAG);
}
```

### 3. Используйте

```bash
bin/aimd analyze src/ --format=myformat
```

FormatterCompilerPass автоматически добавит ваш форматтер в FormatterRegistry.

### Доступные данные в Report

```php
// Violation содержит:
$violation->severity      // Severity enum (Error, Warning)
$violation->message       // Описание нарушения
$violation->ruleName      // Имя правила
$violation->symbolPath    // SymbolPath объект
$violation->location      // Location объект (file, line)
$violation->metricValue   // int|float|null - значение метрики

// Report содержит:
$report->violations       // list<Violation>
$report->filesAnalyzed    // int
$report->filesSkipped     // int
$report->duration         // float (секунды)
$report->errorCount       // int
$report->warningCount     // int
```

## Дополнительные форматы (планируемые)

- **XmlFormatter** — XML формат PHPMD для IDE интеграций
- **GitLabCodeQualityFormatter** — для MR reports в GitLab
