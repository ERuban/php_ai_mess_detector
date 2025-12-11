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

**Преимущества:** безболезненная замена PHPMD в CI/CD, использование существующих IDE-плагинов, интеграция с готовыми инструментами.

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

## Пример вывода (TextFormatter)

```
AI Mess Detector Report
==================================================

  [ERROR] src/Service/UserService.php:42
    App\Service\UserService::calculateDiscount
    Rule: cyclomatic-complexity
    Cyclomatic complexity of 25 exceeds threshold

--------------------------------------------------
Files: 42 analyzed, 1 skipped | Errors: 2 | Warnings: 1 | Time: 0.23s
```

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

PHPMD-совместимый JSON для CI/CD. Структура: violations + summary. Пример:

```json
{
  "violations": [{
    "file": "src/Service/UserService.php",
    "line": 42,
    "severity": "error",
    "message": "...",
    "rule": "cyclomatic-complexity"
  }],
  "summary": { "filesAnalyzed": 42, "errors": 2, "warnings": 1 }
}
```

---

## CheckstyleFormatter

**Name:** `checkstyle`

Checkstyle XML для Jenkins/SonarQube. Пример:

```xml
<checkstyle version="10.0">
  <file name="src/Service/UserService.php">
    <error line="42" severity="error" message="..." source="cyclomatic-complexity"/>
  </file>
</checkstyle>
```

---

## XmlFormatter

**Name:** `xml`

PHPMD-совместимый XML. Группировка по файлам, priority mapping:

| AIMD Severity | PMD Priority |
|---------------|--------------|
| Error | 1 |
| Warning | 2 |
| Info | 3 |

---

## SarifFormatter

**Name:** `sarif`

SARIF 2.1.0 для GitHub Security, VS Code, Azure DevOps, JetBrains IDEs.

### Level Mapping

| AIMD Severity | SARIF Level |
|---------------|-------------|
| Error | `error` |
| Warning | `warning` |
| Info | `note` |

### GitHub Actions Integration

```yaml
- name: Run AI Mess Detector
  run: bin/aimd analyze src/ --format=sarif > results.sarif

- name: Upload SARIF results
  uses: github/codeql-action/upload-sarif@v2
  with:
    sarif_file: results.sarif
```

Результаты появятся в **Security** → **Code scanning alerts**.

---

## GitLabCodeQualityFormatter

**Name:** `gitlab`

Code Climate JSON для GitLab MR. Использует fingerprinting для отслеживания исправлений.

### Severity Mapping

| AIMD Severity | GitLab Severity |
|---------------|-----------------|
| Error | `critical` |
| Warning | `major` |
| Info | `minor` |

### GitLab CI Integration

```yaml
code_quality:
  stage: test
  script:
    - bin/aimd analyze src/ --format=gitlab > gl-code-quality-report.json
  artifacts:
    reports:
      codequality: gl-code-quality-report.json
```

Результаты появятся в **Code Quality** tab с inline comments в MR.

---

## Добавление нового форматтера

### Шаги

1. Создай класс `*Formatter.php` в `src/Reporting/Formatter/`
2. Реализуй `FormatterInterface` (методы: `format()`, `getName()`)
3. Используй: `bin/aimd analyze src/ --format=myformat`

**Автоматическая регистрация:** класс будет зарегистрирован через `FormatterCompilerPass` — не нужно менять `ContainerFactory`.

### Доступные данные в Report

```php
$violation->severity      // Severity enum (Error, Warning, Info)
$violation->message       // Описание нарушения
$violation->ruleName      // Имя правила
$violation->symbolPath    // SymbolPath объект
$violation->location      // Location объект (file, line)
$violation->metricValue   // int|float|null

$report->violations       // list<Violation>
$report->filesAnalyzed    // int
$report->errorCount       // int
$report->warningCount     // int
$report->duration         // float (секунды)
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
