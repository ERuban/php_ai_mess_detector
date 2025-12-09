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

| Формат | Имя | Описание | Интеграция |
|--------|-----|----------|-----------|
| Text | `text` | Человекочитаемый текстовый вывод | CLI |
| JSON | `json` | PHPMD-совместимый JSON для CI/CD | Generic CI/CD |
| Checkstyle | `checkstyle` | Checkstyle XML для CI систем | Jenkins, SonarQube |
| XML (PHPMD) | `xml` | PHPMD-совместимый XML | IDE plugins |
| SARIF | `sarif` | SARIF 2.1.0 для статического анализа | GitHub, VS Code, JetBrains |
| GitLab | `gitlab` | Code Climate JSON для GitLab MR | GitLab CI |

## JsonFormatter

**Name:** `json`

Генерирует JSON в формате PHPMD для совместимости с CI/CD системами.

**Структура вывода:**

```json
{
  "violations": [
    {
      "file": "src/Service/UserService.php",
      "line": 42,
      "column": 1,
      "severity": "error",
      "message": "Cyclomatic complexity of 25 exceeds threshold",
      "rule": "cyclomatic-complexity",
      "ruleset": "Complexity",
      "externalInfoUrl": null
    }
  ],
  "summary": {
    "filesAnalyzed": 42,
    "filesSkipped": 1,
    "errors": 2,
    "warnings": 1,
    "duration": 0.23
  }
}
```

**Примечание:** Строго совместим с PHPMD JSON для безболезненной интеграции.

---

## CheckstyleFormatter

**Name:** `checkstyle`

Генерирует XML в формате Checkstyle для интеграции с Jenkins, SonarQube и другими CI системами.

**Структура вывода:**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<checkstyle version="10.0">
  <file name="src/Service/UserService.php">
    <error
      line="42"
      column="1"
      severity="error"
      message="Cyclomatic complexity of 25 exceeds threshold"
      source="cyclomatic-complexity"/>
  </file>
</checkstyle>
```

**Exit Code:** 0 (no violations), 1 (has violations)

---

## XmlFormatter

**Name:** `xml`

Генерирует PHPMD-совместимый XML для legacy IDE интеграций и инструментов.

**Структура вывода:**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<pmd version="aimd-1.0.0" timestamp="2025-12-09T10:00:00+00:00">
  <file name="src/Service/UserService.php">
    <violation
      beginline="42"
      endline="42"
      rule="cyclomatic-complexity"
      ruleset="Complexity"
      priority="1">
      Cyclomatic complexity of 25 exceeds threshold (threshold: 10)
    </violation>
    <violation
      beginline="120"
      endline="120"
      rule="cyclomatic-complexity"
      ruleset="Complexity"
      priority="2">
      Cyclomatic complexity of 12 exceeds threshold (threshold: 10)
    </violation>
  </file>
</pmd>
```

### Priority Mapping

| AIMD Severity | PMD Priority | Описание |
|---------------|--------------|----------|
| Error | 1 | Критическое нарушение |
| Warning | 2 | Требует внимания |
| Info | 3 | Информационное |

**Примечание:** Нарушения группируются по файлам для удобства обработки.

---

## SarifFormatter

**Name:** `sarif`

Генерирует SARIF (Static Analysis Results Interchange Format) 2.1.0 для интеграции с GitHub Security, VS Code, Azure DevOps и JetBrains IDEs.

### Интеграции

- **GitHub Security** — автоматический upload в Security tab
- **VS Code** — SARIF Viewer extension
- **Azure DevOps** — Advanced Security
- **JetBrains IDEs** — SARIF plugin

### Структура вывода

```json
{
  "$schema": "https://raw.githubusercontent.com/oasis-tcs/sarif-spec/master/Schemata/sarif-schema-2.1.0.json",
  "version": "2.1.0",
  "runs": [
    {
      "tool": {
        "driver": {
          "name": "AI Mess Detector",
          "version": "1.0.0",
          "informationUri": "https://github.com/FractalizeR/php_ai_mess_detector",
          "rules": [
            {
              "id": "cyclomatic-complexity",
              "name": "Cyclomatic Complexity",
              "shortDescription": {
                "text": "Method complexity exceeds threshold"
              },
              "defaultConfiguration": {
                "level": "warning"
              }
            },
            {
              "id": "namespace-size",
              "name": "Namespace Size",
              "shortDescription": {
                "text": "Namespace contains too many classes"
              },
              "defaultConfiguration": {
                "level": "warning"
              }
            }
          ]
        }
      },
      "results": [
        {
          "ruleId": "cyclomatic-complexity",
          "level": "error",
          "message": {
            "text": "Cyclomatic complexity of 25 exceeds threshold (10)"
          },
          "locations": [
            {
              "physicalLocation": {
                "artifactLocation": {
                  "uri": "src/Service/UserService.php",
                  "uriBaseId": "%SRCROOT%"
                },
                "region": {
                  "startLine": 42,
                  "startColumn": 1
                }
              }
            }
          ]
        }
      ]
    }
  ]
}
```

### Level Mapping

| AIMD Severity | SARIF Level | Описание |
|---------------|-------------|----------|
| Error | `error` | Критическое нарушение |
| Warning | `warning` | Требует внимания |
| Info | `note` | Информационное |

### GitHub Actions Integration

```yaml
# .github/workflows/analysis.yml
- name: Checkout code
  uses: actions/checkout@v4

- name: Setup PHP
  uses: shivammathur/setup-php@v2
  with:
    php-version: '8.4'

- name: Install dependencies
  run: composer install

- name: Run AI Mess Detector
  run: bin/aimd analyze src/ --format=sarif > results.sarif

- name: Upload SARIF results
  uses: github/codeql-action/upload-sarif@v2
  with:
    sarif_file: results.sarif
    category: 'AI Mess Detector'
```

После этого результаты появятся в вкладке **Security** → **Code scanning alerts**.

---

## GitLabCodeQualityFormatter

**Name:** `gitlab`

Генерирует Code Climate JSON для GitLab Merge Request Code Quality reports.

### Интеграция

GitLab автоматически показывает результаты в MR, если файл включён в `codequality` artifact.

### Структура вывода

```json
[
  {
    "description": "Cyclomatic complexity of 25 exceeds threshold (10)",
    "check_name": "cyclomatic-complexity",
    "fingerprint": "abc123def456789abc123def456789ab",
    "severity": "critical",
    "location": {
      "path": "src/Service/UserService.php",
      "lines": {
        "begin": 42
      }
    }
  },
  {
    "description": "Namespace 'App\Service' contains 16 classes (threshold: 10)",
    "check_name": "namespace-size",
    "fingerprint": "def456789abc123def456789abc123de",
    "severity": "major",
    "location": {
      "path": "src/Service/OrderService.php",
      "lines": {
        "begin": 1
      }
    }
  }
]
```

### Severity Mapping

| AIMD Severity | GitLab Severity | Отображение |
|---------------|-----------------|------------|
| Error | `critical` | Красный |
| Warning | `major` | Оранжевый |
| Info | `minor` | Жёлтый |

### Fingerprint

Финдерпринт генерируется как стабильный хеш:

```php
md5(implode('|', [
    $violation->rule,
    $violation->symbolPath->toString(),
    $violation->location?->line ?? 0,
]))
```

Это позволяет GitLab отслеживать, когда нарушение исправлено или появилось заново.

### GitLab CI Integration

```yaml
# .gitlab-ci.yml
code_quality:
  stage: test
  image: php:8.4-cli
  script:
    - composer install
    - bin/aimd analyze src/ --format=gitlab > gl-code-quality-report.json
  artifacts:
    reports:
      codequality: gl-code-quality-report.json
  allow_failure: true
```

В MR results автоматически появятся в виде:
- **Code Quality** tab с inline comments
- Diff view с маркерами нарушений

### Пример отчёта в MR

```
Code Quality

⚠ 3 issues detected

src/Service/UserService.php
  🔴 cyclomatic-complexity (line 42)
     Cyclomatic complexity of 25 exceeds threshold (10)

  🟡 cyclomatic-complexity (line 120)
     Cyclomatic complexity of 12 exceeds threshold (10)

src/Service
  🔴 namespace-size (line 1)
     Namespace contains 16 classes (threshold: 10)
```

---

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

## Сравнение форматтеров

| Характеристика | Text | JSON | Checkstyle | XML | SARIF | GitLab |
|---|---|---|---|---|---|---|
| **Читаемость** | ✅ Высокая | ❌ Нет | ❌ Нет | ⚠ Средняя | ❌ Нет | ❌ Нет |
| **CI/CD интеграция** | ❌ Нет | ✅ Generic | ✅ Jenkins/SonarQube | ⚠ IDE | ✅ GitHub/Azure | ✅ GitLab |
| **IDE поддержка** | ❌ Нет | ❌ Нет | ⚠ Ограниченно | ✅ PHPMD плагины | ✅ VS Code/JB | ❌ Нет |
| **PHPMD совместимость** | ✅ Полная | ✅ Полная | ✅ Полная | ✅ Полная | ❌ Нет | ❌ Нет |
| **Fingerprinting** | ❌ Нет | ❌ Нет | ❌ Нет | ❌ Нет | ❌ Нет | ✅ Есть |
| **Вывод** | STDOUT | STDOUT | STDOUT | STDOUT | STDOUT | STDOUT |

### Рекомендации по выбору

- **CLI использование** → `text`
- **Generic CI/CD** (GitLab CI, CircleCI, Travis) → `json`
- **Jenkins / SonarQube** → `checkstyle`
- **Legacy IDE** → `xml`
- **GitHub** → `sarif`
- **GitLab** → `gitlab`
- **VS Code** → `sarif`
- **JetBrains IDE** → `sarif`

## Планируемые форматы

Возможные расширения:

- **HTML** — интерактивный веб-отчёт
- **Markdown** — для документации и PR comments
- **JUnit XML** — для интеграции с test frameworks
