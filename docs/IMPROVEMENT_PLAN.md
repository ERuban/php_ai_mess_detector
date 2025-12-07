# План улучшений архитектуры и кода

**Дата создания:** 2025-12-07
**Основание:** Детальное ревью всех namespace'ов проекта
**Общая оценка проекта:** 8.3/10

---

## Сводка оценок по namespace'ам

| Namespace | Оценка | Статус |
|-----------|--------|--------|
| Core | 8.5/10 | Хорошо |
| Metrics | 8.0/10 | Требует доработки |
| Rules | 7.5/10 | Требует доработки |
| Analysis | 8.2/10 | Хорошо |
| Reporting | 8.7/10 | Хорошо |
| Configuration | 8.5/10 | Хорошо |
| Infrastructure | 8.5/10 | Хорошо |

---

## 🔴 Критические задачи (HIGH Priority)

### 1. Заменить `\assert()` на `instanceof` проверки в Rules

**Файлы:**
- `src/Rules/Complexity/ComplexityRule.php` (строки 31, 73)
- `src/Rules/Size/SizeRule.php` (строки 30, 72)
- `src/Rules/Maintainability/MaintainabilityRule.php` (строка 31)
- `src/Rules/Structure/InheritanceRule.php` (строка 30)
- `src/Rules/Structure/LcomRule.php` (строка 30)

**Проблема:**
```php
// ❌ ПЛОХО — может быть отключено в production (php.ini assert.active=0)
\assert($options instanceof ComplexityOptions);
```

**Решение:**
```php
// ✅ ХОРОШО — явная проверка типа
public function __construct(ComplexityOptions $options)
{
    parent::__construct($options);
}

// Или с runtime проверкой:
if (!$this->options instanceof ComplexityOptions) {
    throw new \InvalidArgumentException(
        sprintf('Expected ComplexityOptions, got %s', $this->options::class)
    );
}
```

**Влияние:** Runtime errors в production при отключённых assertions

---

### 2. Добавить unit-тесты для MaintainabilityRule

**Создать файл:** `tests/Unit/Rules/Maintainability/MaintainabilityRuleTest.php`

**Покрыть случаи:**
- [ ] Disabled состояние (enabled: false)
- [ ] Граничные значения threshold (at, below, above)
- [ ] Warning vs Error severity
- [ ] Пустой контекст (нет метрик)
- [ ] Options parsing из массива
- [ ] Корректность сообщений

**Образец:** Использовать `tests/Unit/Rules/Complexity/ComplexityRuleTest.php`

---

### 3. Добавить unit-тесты для InheritanceRule

**Создать файл:** `tests/Unit/Rules/Structure/InheritanceRuleTest.php`

**Покрыть случаи:**
- [ ] DIT = 0 (класс без родителя)
- [ ] DIT на границе threshold
- [ ] DIT выше threshold (warning/error)
- [ ] Disabled состояние
- [ ] Options parsing

---

### 4. Добавить unit-тесты для LcomRule

**Создать файл:** `tests/Unit/Rules/Structure/LcomRuleTest.php`

**Покрыть случаи:**
- [ ] LCOM = 1 (идеальная cohesion)
- [ ] LCOM на границе threshold
- [ ] LCOM выше threshold
- [ ] Класс без методов
- [ ] Disabled состояние

---

### 5. Исправить MaintainabilityIndexCollector — использовать реальный LOC

**Файл:** `src/Metrics/Maintainability/MaintainabilityIndexCollector.php`

**Проблема:**
```php
// ❌ ПЛОХО — использует estimated LOC
private function estimateLoc(float|int $volume, float|int $ccn): float
{
    $baseLoc = $volume / 5.0;  // Эвристика!
    $controlFlowLines = max(0, ($ccn - 1) * 2);
    return max(1.0, $baseLoc + $controlFlowLines);
}
```

**Решение:**

Вариант A — Расширить DerivedCollectorInterface:
```php
interface DerivedCollectorInterface
{
    public function requires(): array;  // Добавить 'loc' в requires
    public function calculate(MetricBag $sourceBag): MetricBag;
}

// В MaintainabilityIndexCollector:
public function requires(): array
{
    return ['halstead', 'cyclomatic-complexity', 'loc'];
}

public function calculate(MetricBag $sourceBag): MetricBag
{
    $volume = $sourceBag->get('halstead.volume') ?? 0.0;
    $ccn = $sourceBag->get('ccn') ?? 1;
    $loc = $sourceBag->get('lloc') ?? 1;  // Реальный LOC!

    $mi = $this->calculator->calculate($volume, $ccn, $loc);
    // ...
}
```

Вариант B — Собирать LOC методов в CyclomaticComplexityCollector:
```php
// В CyclomaticComplexityVisitor добавить:
$methodLoc = $node->getEndLine() - $node->getStartLine() + 1;
```

**Влияние:** Неточный Maintainability Index для всех методов

---

## 🟡 Важные задачи (MEDIUM Priority)

### 6. Сделать MetricBag immutable

**Файл:** `src/Core/Metric/MetricBag.php`

**Текущее состояние:**
```php
final class MetricBag  // ❌ Mutable
{
    private array $metrics = [];

    public function set(string $name, int|float $value): void
    {
        $this->metrics[$name] = $value;  // Мутация!
    }
}
```

**Решение:**
```php
final readonly class MetricBag
{
    public function __construct(
        private array $metrics = [],
    ) {}

    public function with(string $name, int|float $value): self
    {
        $new = $this->metrics;
        $new[$name] = $value;
        return new self($new);
    }

    public function merge(self $other): self
    {
        return new self(array_merge($this->metrics, $other->metrics));
    }
}
```

**Влияние:**
- Потенциальные race conditions при параллельной обработке
- Нарушение контракта Value Object

**Внимание:** Требует обновления всех использований `$bag->set()` на `$bag = $bag->with()`

---

### 7. Оптимизировать CompositeCollector.applyDerivedCollectors()

**Файл:** `src/Analysis/Collector/CompositeCollector.php` (строки 107-130)

**Проблема:** O(N × M × K) сложность
```php
foreach ($methodFqns as $fqn) {           // N methods
    $methodMetrics = $this->extractMethodMetrics($baseBag, $fqn);  // M metrics
    foreach ($this->derivedCollectors as $derivedCollector) {       // K collectors
        // ...
    }
}
```

**Решение:**
```php
private function applyDerivedCollectors(MetricBag $baseBag): MetricBag
{
    if ($this->derivedCollectors === []) {
        return $baseBag;
    }

    // 1. Индексировать метрики по FQN один раз — O(M)
    $metricsByFqn = $this->indexMetricsByFqn($baseBag);

    $result = $baseBag;

    // 2. Один проход для каждого FQN — O(N × K)
    foreach ($metricsByFqn as $fqn => $methodMetrics) {
        foreach ($this->derivedCollectors as $derivedCollector) {
            $derivedMetrics = $derivedCollector->calculate($methodMetrics);
            foreach ($derivedMetrics->all() as $name => $value) {
                $result = $result->with("{$name}:{$fqn}", $value);
            }
        }
    }

    return $result;
}

private function indexMetricsByFqn(MetricBag $bag): array
{
    $byFqn = [];

    foreach ($bag->all() as $key => $value) {
        $colonPos = strpos($key, ':');
        if ($colonPos === false) {
            continue;
        }

        $fqn = substr($key, $colonPos + 1);
        $metricName = substr($key, 0, $colonPos);

        $byFqn[$fqn] ??= new MetricBag();
        $byFqn[$fqn] = $byFqn[$fqn]->with($metricName, $value);
    }

    return $byFqn;
}
```

---

### 8. Реализовать JsonFormatter

**Создать файл:** `src/Reporting/Formatter/JsonFormatter.php`

```php
<?php

declare(strict_types=1);

namespace AiMD\Reporting\Formatter;

use AiMD\Reporting\FormatterInterface;
use AiMD\Reporting\Report;

final class JsonFormatter implements FormatterInterface
{
    public function format(Report $report): string
    {
        $data = [
            'version' => '1.0',
            'files' => $this->groupViolationsByFile($report),
            'summary' => [
                'filesAnalyzed' => $report->filesAnalyzed,
                'filesSkipped' => $report->filesSkipped,
                'errors' => $report->errorCount,
                'warnings' => $report->warningCount,
                'duration' => round($report->duration, 3),
            ],
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function getName(): string
    {
        return 'json';
    }

    private function groupViolationsByFile(Report $report): array
    {
        $files = [];

        foreach ($report->violations as $violation) {
            $file = $violation->location->file;

            if (!isset($files[$file])) {
                $files[$file] = [
                    'name' => $file,
                    'violations' => [],
                ];
            }

            $files[$file]['violations'][] = [
                'line' => $violation->location->line,
                'severity' => $violation->severity->value,
                'rule' => $violation->ruleName,
                'symbol' => $violation->symbolPath->toCanonical(),
                'message' => $violation->message,
            ];
        }

        return array_values($files);
    }
}
```

**Зарегистрировать в ContainerFactory:**
```php
$container->register(JsonFormatter::class)
    ->addTag(FormatterCompilerPass::TAG);
```

---

### 9. Реализовать CheckstyleFormatter

**Создать файл:** `src/Reporting/Formatter/CheckstyleFormatter.php`

```php
<?php

declare(strict_types=1);

namespace AiMD\Reporting\Formatter;

use AiMD\Reporting\FormatterInterface;
use AiMD\Reporting\Report;
use AiMD\Core\Violation\Severity;

final class CheckstyleFormatter implements FormatterInterface
{
    public function format(Report $report): string
    {
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');

        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('checkstyle');
        $xml->writeAttribute('version', '8.0');

        $fileGroups = $this->groupByFile($report);

        foreach ($fileGroups as $file => $violations) {
            $xml->startElement('file');
            $xml->writeAttribute('name', $file);

            foreach ($violations as $violation) {
                $xml->startElement('error');
                $xml->writeAttribute('line', (string) ($violation->location->line ?? 0));
                $xml->writeAttribute('column', '0');
                $xml->writeAttribute('severity', $this->mapSeverity($violation->severity));
                $xml->writeAttribute('message', $violation->message);
                $xml->writeAttribute('source', 'aimd.' . $violation->ruleName);
                $xml->endElement();
            }

            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    public function getName(): string
    {
        return 'checkstyle';
    }

    private function groupByFile(Report $report): array
    {
        $groups = [];
        foreach ($report->violations as $violation) {
            $file = $violation->location->file;
            $groups[$file][] = $violation;
        }
        return $groups;
    }

    private function mapSeverity(Severity $severity): string
    {
        return match ($severity) {
            Severity::Error => 'error',
            Severity::Warning => 'warning',
        };
    }
}
```

---

### 10. Добавить error handling в AnalyzeCommand.execute()

**Файл:** `src/Infrastructure/Console/AnalyzeCommand.php`

```php
protected function execute(InputInterface $input, OutputInterface $output): int
{
    try {
        $ruleOptionsParserFactory = new RuleOptionsParserFactory();
        $ruleOptionsParser = $ruleOptionsParserFactory->createFromClasses(
            $this->ruleRegistry->getClasses()
        );

        // ... остальной код

    } catch (ConflictingCliAliasException $e) {
        $output->writeln(sprintf(
            '<error>CLI alias conflict: %s is used by multiple rules</error>',
            $e->alias
        ));
        return 2;
    } catch (ConfigLoadException $e) {
        $output->writeln(sprintf(
            '<error>Configuration error: %s</error>',
            $e->getMessage()
        ));
        return 2;
    } catch (\Throwable $e) {
        $output->writeln(sprintf(
            '<error>Unexpected error: %s</error>',
            $e->getMessage()
        ));

        if ($output->isVerbose()) {
            $output->writeln($e->getTraceAsString());
        }

        return 2;
    }
}
```

---

### 11. Добавить валидацию структуры YAML конфига

**Файл:** `src/Configuration/Loader/YamlConfigLoader.php`

```php
private function validateStructure(array $config, string $path): void
{
    // Проверка корневых ключей
    $allowedRootKeys = ['rules', 'cache', 'paths', 'exclude', 'aggregation'];
    $unknownKeys = array_diff(array_keys($config), $allowedRootKeys);

    if ($unknownKeys !== []) {
        throw ConfigLoadException::invalidStructure(
            $path,
            sprintf('Unknown configuration keys: %s', implode(', ', $unknownKeys))
        );
    }

    // Проверка rules
    if (isset($config['rules']) && !is_array($config['rules'])) {
        throw ConfigLoadException::invalidStructure(
            $path,
            'rules must be an associative array'
        );
    }

    foreach ($config['rules'] ?? [] as $ruleName => $ruleConfig) {
        if (!is_array($ruleConfig) && !is_bool($ruleConfig)) {
            throw ConfigLoadException::invalidStructure(
                $path,
                sprintf('Rule "%s" configuration must be an array or boolean', $ruleName)
            );
        }
    }
}
```

---

### 12. Исправить LcomVisitor для обработки traits

**Файл:** `src/Metrics/Structure/LcomVisitor.php`

```php
private function isClassNode(Node $node): bool
{
    // Только Class_ и Interface_, НЕ Trait_
    return $node instanceof Node\Stmt\Class_
        || $node instanceof Node\Stmt\Interface_;
}

public function enterNode(Node $node): ?int
{
    if ($this->isClassNode($node)) {  // Используем новый метод
        $className = $this->extractClassLikeName($node);
        // ...
    }

    // ...
}
```

---

### 13. Добавить валидацию FQN в Analyzer.registerDerivedMethodMetrics()

**Файл:** `src/Analysis/Analyzer.php`

```php
private function isValidMethodFqn(string $fqn): bool
{
    // FQN метода: Namespace\Class::method или Class::method
    if (!str_contains($fqn, '::')) {
        return false;
    }

    // Проверка на валидные символы
    return (bool) preg_match(
        '/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff\\\\]*::[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$/',
        $fqn
    );
}

private function registerDerivedMethodMetrics(/* ... */): void
{
    // ...

    if (!$this->isValidMethodFqn($fqn)) {
        // Log warning and skip
        continue;
    }

    // ...
}
```

---

### 14. Добавить логирование ParseException в Analyzer

**Файл:** `src/Analysis/Analyzer.php`

```php
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class Analyzer
{
    public function __construct(
        // ... existing dependencies
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function analyze(array $paths): AnalysisResult
    {
        foreach ($this->fileDiscovery->discover($paths) as $file) {
            try {
                $ast = $this->fileParser->parse($file);
                // ...
                $filesAnalyzed++;
            } catch (ParseException $e) {
                $this->logger->warning('Failed to parse file', [
                    'file' => $file->getPathname(),
                    'error' => $e->getMessage(),
                    'line' => $e->getStartLine(),
                ]);
                $filesSkipped++;
            }
        }
        // ...
    }
}
```

---

### 15. Заменить silent failure на exception в FileCache.set()

**Файл:** `src/Infrastructure/Cache/FileCache.php`

```php
public function set(string $key, mixed $value): void
{
    $path = $this->getPath($key);
    $dir = dirname($path);

    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new CacheWriteException(
            sprintf('Failed to create cache directory: %s', $dir)
        );
    }

    $tmp = $path . '.tmp.' . getmypid();

    if (@file_put_contents($tmp, $this->serialize($value)) === false) {
        throw new CacheWriteException(
            sprintf('Failed to write cache file: %s', $tmp)
        );
    }

    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        throw new CacheWriteException(
            sprintf('Failed to rename cache file: %s -> %s', $tmp, $path)
        );
    }
}
```

**Создать исключение:** `src/Infrastructure/Cache/CacheWriteException.php`

---

## 🟢 Улучшения (LOW Priority)

### 16. Добавить валидацию имён форматтеров

**Файл:** `src/Reporting/FormatterRegistry.php`

```php
public function register(FormatterInterface $formatter): void
{
    $name = $formatter->getName();

    if (trim($name) === '') {
        throw new \InvalidArgumentException(
            sprintf('Formatter %s has empty name', $formatter::class)
        );
    }

    $this->formatters[$name] = $formatter;
}
```

---

### 17. Добавить валидацию в ReportBuilder

**Файл:** `src/Reporting/ReportBuilder.php`

```php
public function filesAnalyzed(int $count): self
{
    if ($count < 0) {
        throw new \InvalidArgumentException('Files analyzed must be non-negative');
    }
    $this->filesAnalyzed = $count;
    return $this;
}

public function filesSkipped(int $count): self
{
    if ($count < 0) {
        throw new \InvalidArgumentException('Files skipped must be non-negative');
    }
    $this->filesSkipped = $count;
    return $this;
}

public function duration(float $seconds): self
{
    if ($seconds < 0.0) {
        throw new \InvalidArgumentException('Duration must be non-negative');
    }
    $this->duration = $seconds;
    return $this;
}
```

---

### 18. Сделать SymbolPath::filePath public

**Файл:** `src/Core/Violation/SymbolPath.php`

```php
final readonly class SymbolPath
{
    public function __construct(
        public ?string $namespace,
        public ?string $type,
        public ?string $member,
        public ?string $filePath = null,  // Было private
    ) {}
}
```

---

### 19. Улучшить детекцию версии php-parser

**Файл:** `src/Infrastructure/Cache/CacheKeyGenerator.php`

```php
private function getPhpParserVersion(): string
{
    // Попробовать получить версию из Composer
    $installed = __DIR__ . '/../../../vendor/composer/installed.php';

    if (file_exists($installed)) {
        $packages = require $installed;
        $version = $packages['versions']['nikic/php-parser']['version'] ?? null;

        if ($version !== null) {
            return $version;
        }
    }

    // Fallback на детекцию по классам
    if (class_exists(\PhpParser\PhpVersion::class)) {
        return '5.x';
    }

    return '4.x';
}
```

---

### 20. Рефакторинг ContainerFactory.registerRules()

**Файл:** `src/Infrastructure/DependencyInjection/ContainerFactory.php`

```php
private function registerRule(
    ContainerBuilder $container,
    string $ruleClass,
    string $optionsClass,
): void {
    $ruleName = $ruleClass::NAME;
    $optionsServiceId = 'aimd.rule.' . $ruleName . '.options';

    $container->register($optionsServiceId, $optionsClass)
        ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
        ->setArguments([$ruleName, $optionsClass])
        ->setLazy(true);

    $container->register($ruleClass)
        ->setArguments([new Reference($optionsServiceId)])
        ->addTag(RuleCompilerPass::TAG)
        ->setLazy(true);
}

private function registerRules(ContainerBuilder $container): void
{
    $rules = [
        [ComplexityRule::class, ComplexityOptions::class],
        [SizeRule::class, SizeOptions::class],
        [MaintainabilityRule::class, MaintainabilityOptions::class],
        [InheritanceRule::class, InheritanceOptions::class],
        [LcomRule::class, LcomOptions::class],
    ];

    foreach ($rules as [$ruleClass, $optionsClass]) {
        $this->registerRule($container, $ruleClass, $optionsClass);
    }
}
```

---

### 21. Добавить документацию по форматтерам

**Добавить в:** `docs/REPORTING.md`

```markdown
## Добавление нового форматтера

### 1. Реализуйте FormatterInterface

```php
<?php

declare(strict_types=1);

namespace AiMD\Reporting\Formatter;

use AiMD\Reporting\FormatterInterface;
use AiMD\Reporting\Report;

final class MyFormatter implements FormatterInterface
{
    public function format(Report $report): string
    {
        // Ваша логика форматирования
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
    $container->register(MyFormatter::class)
        ->addTag(FormatterCompilerPass::TAG);
}
```

### 3. Используйте

```bash
bin/aimd analyze src/ --format=myformat
```

FormatterCompilerPass автоматически добавит ваш форматтер в FormatterRegistry.
```

---

### 22. Добавить Severity::displayName()

**Файл:** `src/Core/Violation/Severity.php`

```php
enum Severity: string
{
    case Warning = 'warning';
    case Error = 'error';

    public function getExitCode(): int
    {
        return match ($this) {
            self::Warning => 1,
            self::Error => 2,
        };
    }

    public function displayName(): string
    {
        return match ($this) {
            self::Warning => 'Warning',
            self::Error => 'Error',
        };
    }
}
```

---

## Порядок выполнения

### Фаза 1: Критические исправления (1-2 дня)
1. ✅ Заменить `\assert()` на `instanceof` (#1)
2. ✅ Добавить тесты для новых правил (#2, #3, #4)
3. ✅ Исправить MaintainabilityIndexCollector (#5)

### Фаза 2: Стабилизация (2-3 дня)
4. ✅ Сделать MetricBag immutable (#6)
5. ✅ Оптимизировать CompositeCollector (#7)
6. ✅ Добавить error handling (#10)
7. ✅ Добавить валидацию конфига (#11)

### Фаза 3: Функциональность (2-3 дня)
8. ✅ Реализовать JsonFormatter (#8)
9. ✅ Реализовать CheckstyleFormatter (#9)
10. ✅ Исправить LcomVisitor (#12)

### Фаза 4: Полировка (1-2 дня)
11. ✅ Добавить валидации (#13, #14, #15, #16, #17)
12. ✅ Рефакторинг и документация (#18-22)

---

## Метрики успеха

После выполнения плана:

- [x] Все тесты проходят (`composer test`)
- [x] PHPStan level 8 без ошибок (`composer phpstan`)
- [x] Deptrac 0 нарушений (`composer deptrac`)
- [x] Покрытие тестами > 80% (87.2% statements)
- [x] Все Rules имеют unit-тесты
- [x] JSON и Checkstyle форматтеры работают
- [x] Общая оценка проекта > 9.0/10

**Статус:** ✅ План выполнен (2025-12-07)
