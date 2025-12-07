# New Formatters — GitLab, SARIF, XML

**Этап:** 4 (Интеграции и DX)
**ID:** 4.1, 4.2, 4.3
**Сложность:** Низкая-Средняя
**Зависимости:** Нет

---

## Обзор

Дополнительные форматтеры для интеграции с различными CI/CD системами и IDE.

| Форматтер | Назначение | Сложность |
|-----------|------------|-----------|
| **GitLabCodeQualityFormatter** | GitLab Merge Request Code Quality | Средняя |
| **SarifFormatter** | GitHub Security, VS Code, IDE | Средняя |
| **XmlFormatter** | PHPMD-compatible, legacy IDE | Низкая |

---

## 1. GitLab Code Quality Formatter

### Спецификация формата

GitLab Code Quality использует формат [Code Climate](https://docs.gitlab.com/ee/ci/testing/code_quality.html#code-quality-report-format):

```json
[
  {
    "description": "Cyclomatic complexity 15 exceeds threshold 10",
    "check_name": "complexity",
    "fingerprint": "abc123def456",
    "severity": "major",
    "location": {
      "path": "src/Service/UserService.php",
      "lines": {
        "begin": 45
      }
    }
  }
]
```

### Severity Mapping

| AIMD Severity | GitLab Severity |
|---------------|-----------------|
| Error | critical |
| Warning | major |
| Info | minor |

### Реализация

```php
final class GitLabCodeQualityFormatter implements FormatterInterface
{
    public function getName(): string
    {
        return 'gitlab';
    }

    public function format(AnalysisResult $result, OutputInterface $output): int
    {
        $issues = [];

        foreach ($result->violations as $violation) {
            $issues[] = [
                'description' => $violation->message,
                'check_name' => $violation->rule,
                'fingerprint' => $this->generateFingerprint($violation),
                'severity' => $this->mapSeverity($violation->severity),
                'location' => [
                    'path' => $this->getRelativePath($violation),
                    'lines' => [
                        'begin' => $violation->location?->line ?? 1,
                    ],
                ],
            ];
        }

        $output->writeln(json_encode(
            $issues,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ));

        return $this->getExitCode($result);
    }

    private function generateFingerprint(Violation $violation): string
    {
        return md5(implode('|', [
            $violation->rule,
            $violation->symbolPath->toString(),
            $violation->location?->line ?? 0,
        ]));
    }

    private function mapSeverity(Severity $severity): string
    {
        return match ($severity) {
            Severity::Error => 'critical',
            Severity::Warning => 'major',
            Severity::Info => 'minor',
        };
    }
}
```

### GitLab CI Integration

```yaml
# .gitlab-ci.yml
code_quality:
  stage: test
  script:
    - bin/aimd analyze src/ --format=gitlab > gl-code-quality-report.json
  artifacts:
    reports:
      codequality: gl-code-quality-report.json
```

---

## 2. SARIF Formatter

### Спецификация формата

SARIF (Static Analysis Results Interchange Format) — стандарт OASIS для результатов статического анализа.

Поддерживается:
- GitHub Security tab
- VS Code SARIF Viewer
- Azure DevOps
- JetBrains IDEs (через плагин)

### Структура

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
          "informationUri": "https://github.com/...",
          "rules": [
            {
              "id": "complexity",
              "name": "Cyclomatic Complexity",
              "shortDescription": {
                "text": "Method complexity exceeds threshold"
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
          "ruleId": "complexity",
          "level": "warning",
          "message": {
            "text": "Cyclomatic complexity 15 exceeds threshold 10"
          },
          "locations": [
            {
              "physicalLocation": {
                "artifactLocation": {
                  "uri": "src/Service/UserService.php",
                  "uriBaseId": "%SRCROOT%"
                },
                "region": {
                  "startLine": 45,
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

### Реализация

```php
final class SarifFormatter implements FormatterInterface
{
    private const SCHEMA = 'https://raw.githubusercontent.com/oasis-tcs/sarif-spec/master/Schemata/sarif-schema-2.1.0.json';

    public function getName(): string
    {
        return 'sarif';
    }

    public function format(AnalysisResult $result, OutputInterface $output): int
    {
        $rules = $this->collectRules($result->violations);

        $sarif = [
            '$schema' => self::SCHEMA,
            'version' => '2.1.0',
            'runs' => [
                [
                    'tool' => [
                        'driver' => [
                            'name' => 'AI Mess Detector',
                            'version' => $this->getVersion(),
                            'informationUri' => 'https://github.com/FractalizeR/php_ai_mess_detector',
                            'rules' => $rules,
                        ],
                    ],
                    'results' => $this->formatResults($result->violations),
                ],
            ],
        ];

        $output->writeln(json_encode(
            $sarif,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ));

        return $this->getExitCode($result);
    }

    private function collectRules(array $violations): array
    {
        $ruleIds = array_unique(array_map(
            fn(Violation $v) => $v->rule,
            $violations
        ));

        $rules = [];
        foreach ($ruleIds as $ruleId) {
            $rules[] = [
                'id' => $ruleId,
                'name' => $this->formatRuleName($ruleId),
                'shortDescription' => [
                    'text' => $this->getRuleDescription($ruleId),
                ],
                'defaultConfiguration' => [
                    'level' => 'warning',
                ],
            ];
        }

        return $rules;
    }

    private function formatResults(array $violations): array
    {
        return array_map(fn(Violation $v) => [
            'ruleId' => $v->rule,
            'level' => $this->mapLevel($v->severity),
            'message' => ['text' => $v->message],
            'locations' => [
                [
                    'physicalLocation' => [
                        'artifactLocation' => [
                            'uri' => $this->getRelativePath($v),
                            'uriBaseId' => '%SRCROOT%',
                        ],
                        'region' => [
                            'startLine' => $v->location?->line ?? 1,
                            'startColumn' => $v->location?->column ?? 1,
                        ],
                    ],
                ],
            ],
        ], $violations);
    }

    private function mapLevel(Severity $severity): string
    {
        return match ($severity) {
            Severity::Error => 'error',
            Severity::Warning => 'warning',
            Severity::Info => 'note',
        };
    }
}
```

### GitHub Actions Integration

```yaml
# .github/workflows/analysis.yml
- name: Run AI Mess Detector
  run: bin/aimd analyze src/ --format=sarif > results.sarif

- name: Upload SARIF
  uses: github/codeql-action/upload-sarif@v2
  with:
    sarif_file: results.sarif
```

---

## 3. XML Formatter (PHPMD-compatible)

### Спецификация формата

PHPMD-совместимый XML для legacy IDE интеграций:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<pmd version="aimd-1.0.0" timestamp="2025-12-07T10:00:00+00:00">
  <file name="src/Service/UserService.php">
    <violation
      beginline="45"
      endline="45"
      rule="complexity"
      ruleset="Complexity"
      priority="2">
      Cyclomatic complexity 15 exceeds threshold 10
    </violation>
  </file>
</pmd>
```

### Priority Mapping

| AIMD Severity | PMD Priority |
|---------------|--------------|
| Error | 1 |
| Warning | 2 |
| Info | 3 |

### Реализация

```php
final class XmlFormatter implements FormatterInterface
{
    public function getName(): string
    {
        return 'xml';
    }

    public function format(AnalysisResult $result, OutputInterface $output): int
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $pmd = $dom->createElement('pmd');
        $pmd->setAttribute('version', 'aimd-' . $this->getVersion());
        $pmd->setAttribute('timestamp', date('c'));
        $dom->appendChild($pmd);

        // Group violations by file
        $byFile = [];
        foreach ($result->violations as $violation) {
            $file = $this->getRelativePath($violation);
            $byFile[$file][] = $violation;
        }

        foreach ($byFile as $file => $violations) {
            $fileNode = $dom->createElement('file');
            $fileNode->setAttribute('name', $file);

            foreach ($violations as $violation) {
                $violationNode = $dom->createElement(
                    'violation',
                    htmlspecialchars($violation->message)
                );
                $violationNode->setAttribute(
                    'beginline',
                    (string) ($violation->location?->line ?? 1)
                );
                $violationNode->setAttribute(
                    'endline',
                    (string) ($violation->location?->line ?? 1)
                );
                $violationNode->setAttribute('rule', $violation->rule);
                $violationNode->setAttribute(
                    'ruleset',
                    $violation->category->value ?? 'General'
                );
                $violationNode->setAttribute(
                    'priority',
                    (string) $this->mapPriority($violation->severity)
                );

                $fileNode->appendChild($violationNode);
            }

            $pmd->appendChild($fileNode);
        }

        $output->writeln($dom->saveXML());

        return $this->getExitCode($result);
    }

    private function mapPriority(Severity $severity): int
    {
        return match ($severity) {
            Severity::Error => 1,
            Severity::Warning => 2,
            Severity::Info => 3,
        };
    }
}
```

---

## Регистрация форматтеров

### FormatterRegistry

```php
final class FormatterRegistry
{
    /** @var array<string, FormatterInterface> */
    private array $formatters = [];

    public function register(FormatterInterface $formatter): void
    {
        $this->formatters[$formatter->getName()] = $formatter;
    }

    public function get(string $name): FormatterInterface
    {
        if (!isset($this->formatters[$name])) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unknown formatter "%s". Available: %s',
                    $name,
                    implode(', ', array_keys($this->formatters))
                )
            );
        }

        return $this->formatters[$name];
    }

    public function getAvailable(): array
    {
        return array_keys($this->formatters);
    }
}
```

### DI Configuration

```yaml
# services.yaml
services:
  App\Reporting\Formatter\GitLabCodeQualityFormatter:
    tags: ['aimd.formatter']

  App\Reporting\Formatter\SarifFormatter:
    tags: ['aimd.formatter']

  App\Reporting\Formatter\XmlFormatter:
    tags: ['aimd.formatter']
```

---

## CLI

```bash
# GitLab
bin/aimd analyze src/ --format=gitlab

# SARIF
bin/aimd analyze src/ --format=sarif

# XML
bin/aimd analyze src/ --format=xml

# List available
bin/aimd analyze --list-formats
```

---

## Тестовые случаи

```php
class GitLabCodeQualityFormatterTest extends TestCase
{
    public function testGeneratesValidJson(): void
    {
        $formatter = new GitLabCodeQualityFormatter();
        $result = new AnalysisResult([
            new Violation(/* ... */),
        ]);

        $output = new BufferedOutput();
        $formatter->format($result, $output);

        $json = json_decode($output->fetch(), true);

        $this->assertIsArray($json);
        $this->assertArrayHasKey('description', $json[0]);
        $this->assertArrayHasKey('fingerprint', $json[0]);
        $this->assertArrayHasKey('severity', $json[0]);
        $this->assertArrayHasKey('location', $json[0]);
    }

    public function testMapsSeverityCorrectly(): void;
    public function testGeneratesStableFingerprint(): void;
}

class SarifFormatterTest extends TestCase
{
    public function testGeneratesValidSarif(): void
    {
        $formatter = new SarifFormatter();
        // ...

        $sarif = json_decode($output->fetch(), true);

        $this->assertSame('2.1.0', $sarif['version']);
        $this->assertArrayHasKey('runs', $sarif);
        $this->assertArrayHasKey('tool', $sarif['runs'][0]);
        $this->assertArrayHasKey('results', $sarif['runs'][0]);
    }

    public function testCollectsUniqueRules(): void;
    public function testMapsLevelsCorrectly(): void;
}

class XmlFormatterTest extends TestCase
{
    public function testGeneratesValidXml(): void
    {
        $formatter = new XmlFormatter();
        // ...

        $dom = new DOMDocument();
        $dom->loadXML($output->fetch());

        $this->assertSame('pmd', $dom->documentElement->tagName);
    }

    public function testGroupsViolationsByFile(): void;
    public function testMapsPriorityCorrectly(): void;
    public function testEscapesSpecialCharacters(): void;
}
```

---

## Definition of Done

### GitLab Formatter (4.1)
- [ ] Генерирует валидный Code Climate JSON
- [ ] Fingerprint стабилен
- [ ] Severity mapping корректен
- [ ] Unit-тесты
- [ ] Integration-тест с GitLab CI

### SARIF Formatter (4.2)
- [ ] Генерирует валидный SARIF 2.1.0
- [ ] Rules section заполнен
- [ ] Locations корректны
- [ ] Unit-тесты
- [ ] Integration-тест с GitHub Actions

### XML Formatter (4.3)
- [ ] Генерирует валидный PHPMD-совместимый XML
- [ ] Priority mapping корректен
- [ ] Unit-тесты

### Common
- [ ] FormatterRegistry обновлён
- [ ] CLI `--format` поддерживает новые форматы
- [ ] `composer check` проходит
- [ ] Документация обновлена
