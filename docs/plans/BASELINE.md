# Baseline Support

**Этап:** 1 (Killer Features)
**ID:** 1.2
**Сложность:** Средняя
**Зависимости:** Нет

---

## Обзор

Baseline — механизм, позволяющий игнорировать существующие нарушения при анализе legacy проектов. Без него внедрение статического анализатора в проект с тысячами нарушений невозможно — команда увидит 500+ ошибок и откажется от инструмента.

### Use Cases

1. **Внедрение в legacy проект**
   - Генерируем baseline с текущими нарушениями
   - CI проверяет только НОВЫЕ нарушения
   - Постепенно сокращаем baseline (debt payoff)

2. **Временное исключение**
   - Известная проблема, которую нельзя исправить сейчас
   - Добавляем в baseline, создаём ticket на исправление

3. **Upgrade rules**
   - Ужесточаем threshold
   - Генерируем baseline для существующего кода
   - Новый код сразу соответствует новым требованиям

---

## Архитектура

### Файловая структура

```
src/Core/Violation/
├── Violation.php              # существующий
├── ViolationHash.php          # НОВЫЙ: value object для хеша
└── Filter/
    ├── ViolationFilterInterface.php  # существующий
    └── BaselineFilter.php            # НОВЫЙ

src/Baseline/
├── Baseline.php                      # Value object
├── BaselineGenerator.php             # Генерация из violations
├── BaselineLoader.php                # Загрузка из файла
├── BaselineWriter.php                # Запись в файл
└── ViolationHasher.php               # Стратегия хеширования
```

### Формат baseline файла

```json
{
    "version": 1,
    "generated": "2025-12-07T10:00:00+00:00",
    "count": 42,
    "violations": {
        "src/Service/UserService.php": [
            {
                "rule": "complexity",
                "hash": "a1b2c3d4",
                "line": 45,
                "symbol": "App\\Service\\UserService::calculateDiscount"
            },
            {
                "rule": "coupling",
                "hash": "e5f6g7h8",
                "line": 12,
                "symbol": "App\\Service\\UserService"
            }
        ],
        "src/Repository/OrderRepository.php": [
            {
                "rule": "size",
                "hash": "i9j0k1l2",
                "line": 1,
                "symbol": "App\\Repository"
            }
        ]
    }
}
```

### ViolationHasher

Хеш violation должен быть устойчив к:
- Добавлению строк выше (line drift)
- Переименованию без изменения структуры
- Minor refactoring

```php
final class ViolationHasher
{
    /**
     * Генерирует хеш для violation.
     *
     * Стратегия: hash(rule + symbol + message_template)
     * НЕ включаем: line, actual value (чтобы пережить minor changes)
     */
    public function hash(Violation $violation): string
    {
        $data = implode('|', [
            $violation->rule,
            $violation->symbolPath->toString(),
            $this->normalizeMessage($violation->message),
        ]);

        return substr(hash('xxh3', $data), 0, 8);
    }

    /**
     * Убираем числовые значения из сообщения для стабильности.
     * "Complexity 15 exceeds 10" => "Complexity exceeds"
     */
    private function normalizeMessage(string $message): string
    {
        return preg_replace('/\d+/', '', $message);
    }
}
```

### BaselineFilter

```php
final class BaselineFilter implements ViolationFilterInterface
{
    public function __construct(
        private readonly Baseline $baseline,
        private readonly ViolationHasher $hasher,
    ) {}

    public function filter(Violation $violation): bool
    {
        $hash = $this->hasher->hash($violation);
        $file = $violation->symbolPath->getFilePath();

        return !$this->baseline->contains($file, $hash);
    }

    /**
     * Возвращает violations, которые были в baseline, но больше не появляются.
     * Полезно для отслеживания прогресса debt payoff.
     */
    public function getResolvedFromBaseline(array $violations): array
    {
        $currentHashes = [];
        foreach ($violations as $v) {
            $file = $v->symbolPath->getFilePath();
            $currentHashes[$file][] = $this->hasher->hash($v);
        }

        return $this->baseline->diff($currentHashes);
    }
}
```

### Baseline Value Object

```php
final readonly class Baseline
{
    /**
     * @param array<string, list<BaselineEntry>> $entries file => entries
     */
    public function __construct(
        public int $version,
        public DateTimeImmutable $generated,
        public array $entries,
    ) {}

    public function contains(string $file, string $hash): bool
    {
        if (!isset($this->entries[$file])) {
            return false;
        }

        foreach ($this->entries[$file] as $entry) {
            if ($entry->hash === $hash) {
                return true;
            }
        }

        return false;
    }

    public function count(): int
    {
        return array_sum(array_map(count(...), $this->entries));
    }
}

final readonly class BaselineEntry
{
    public function __construct(
        public string $rule,
        public string $hash,
        public int $line,
        public string $symbol,
    ) {}
}
```

---

## CLI Interface

### Генерация baseline

```bash
# Анализируем и сохраняем все violations в baseline
bin/aimd analyze src/ --generate-baseline=baseline.json

# С указанием формата
bin/aimd analyze src/ --generate-baseline=baseline.json --baseline-format=json

# Только определённые правила
bin/aimd analyze src/ --generate-baseline=baseline.json --only-rule=complexity
```

### Использование baseline

```bash
# Игнорировать violations из baseline
bin/aimd analyze src/ --baseline=baseline.json

# Показать статистику по resolved violations
bin/aimd analyze src/ --baseline=baseline.json --show-resolved

# Строгий режим: fail если baseline устарел (содержит несуществующие файлы)
bin/aimd analyze src/ --baseline=baseline.json --baseline-strict
```

### Обновление baseline

```bash
# Удалить resolved violations из baseline
bin/aimd baseline:cleanup baseline.json

# Добавить новые violations в существующий baseline
bin/aimd analyze src/ --update-baseline=baseline.json
```

---

## Интеграция в Analyzer

### Модификация AnalyzeCommand

```php
// В AnalyzeCommand::execute()

$violations = $analyzer->analyze($paths);

// Применяем baseline фильтр
if ($baselinePath = $input->getOption('baseline')) {
    $baseline = $this->baselineLoader->load($baselinePath);
    $filter = new BaselineFilter($baseline, $this->hasher);

    $resolved = $filter->getResolvedFromBaseline($violations);
    $violations = array_filter($violations, $filter->filter(...));

    if ($input->getOption('show-resolved') && count($resolved) > 0) {
        $output->writeln(sprintf(
            '<info>%d violations from baseline have been resolved!</info>',
            count($resolved)
        ));
    }
}

// Генерируем новый baseline
if ($generatePath = $input->getOption('generate-baseline')) {
    $this->baselineWriter->write(
        $this->baselineGenerator->generate($violations),
        $generatePath
    );

    $output->writeln(sprintf(
        '<info>Baseline with %d violations written to %s</info>',
        count($violations),
        $generatePath
    ));
}
```

---

## Конфигурация

### YAML

```yaml
baseline:
  path: baseline.json
  strict: false          # fail on stale entries
  show_resolved: true    # show count of resolved
```

### CLI приоритет

CLI опции переопределяют YAML:

```bash
# YAML: baseline.path = "baseline.json"
# CLI переопределяет:
bin/aimd analyze src/ --baseline=other-baseline.json
```

---

## Edge Cases

### 1. Line Drift

Violation на строке 45, добавили 10 строк выше → теперь строка 55.

**Решение:** Хеш НЕ включает номер строки. Мы храним line только для информации.

### 2. Переименование файла

`src/OldName.php` → `src/NewName.php`

**Решение:** Baseline содержит записи по старому имени, они не матчатся. Violation появится как новый.

**Опция:** `--baseline-migrate` может попытаться найти соответствия по git history.

### 3. Изменение severity

Было Warning, стало Error (изменили threshold).

**Решение:** Хеш включает rule, но НЕ включает severity. Violation всё ещё игнорируется.

### 4. Stale entries

Файл удалён, но запись в baseline осталась.

**Решение:**
- `--baseline-strict`: fail если есть stale entries
- `baseline:cleanup`: удаляет stale entries

### 5. Merge conflicts

Два разработчика добавили разные violations в baseline.

**Решение:** JSON формат группирует по файлам. Git merge обычно справляется. При конфликте — запустить `--generate-baseline` заново.

---

## Тестовые случаи

```php
class BaselineFilterTest extends TestCase
{
    public function testFiltersKnownViolation(): void
    {
        $baseline = new Baseline(1, new DateTimeImmutable(), [
            'src/Foo.php' => [
                new BaselineEntry('complexity', 'a1b2c3d4', 45, 'App\\Foo::bar'),
            ],
        ]);

        $filter = new BaselineFilter($baseline, new ViolationHasher());

        $violation = new Violation(
            rule: 'complexity',
            message: 'Complexity 15 exceeds 10',
            symbolPath: SymbolPath::forMethod('App', 'Foo', 'bar'),
            // ...
        );

        $this->assertFalse($filter->filter($violation)); // filtered out
    }

    public function testPassesNewViolation(): void
    {
        $baseline = new Baseline(1, new DateTimeImmutable(), []);
        $filter = new BaselineFilter($baseline, new ViolationHasher());

        $violation = new Violation(/* ... */);

        $this->assertTrue($filter->filter($violation)); // passes through
    }

    public function testHashStableAcrossLineChanges(): void
    {
        $hasher = new ViolationHasher();

        $v1 = new Violation(/* line: 45 */);
        $v2 = new Violation(/* line: 55, same everything else */);

        $this->assertSame($hasher->hash($v1), $hasher->hash($v2));
    }

    public function testHashStableAcrossValueChanges(): void
    {
        $hasher = new ViolationHasher();

        $v1 = new Violation(message: 'Complexity 15 exceeds 10', /* ... */);
        $v2 = new Violation(message: 'Complexity 20 exceeds 10', /* ... */);

        $this->assertSame($hasher->hash($v1), $hasher->hash($v2));
    }

    public function testDetectsResolvedViolations(): void
    {
        // Baseline has 3 violations
        // Current run has 2 (1 was fixed)
        // getResolvedFromBaseline() returns 1
    }
}

class BaselineLoaderTest extends TestCase
{
    public function testLoadsValidBaseline(): void;
    public function testThrowsOnInvalidVersion(): void;
    public function testThrowsOnMalformedJson(): void;
    public function testThrowsOnMissingFile(): void;
}

class BaselineWriterTest extends TestCase
{
    public function testWritesValidJson(): void;
    public function testAtomicWrite(): void;
    public function testCreatesDirectory(): void;
}

class BaselineGeneratorTest extends TestCase
{
    public function testGeneratesFromViolations(): void;
    public function testGroupsByFile(): void;
    public function testSortsForDeterministicOutput(): void;
}
```

---

## Definition of Done

- [ ] `Baseline`, `BaselineEntry` value objects созданы
- [ ] `ViolationHasher` генерирует стабильные хеши
- [ ] `BaselineFilter` корректно фильтрует violations
- [ ] `BaselineLoader` читает JSON baseline
- [ ] `BaselineWriter` атомарно записывает baseline
- [ ] `BaselineGenerator` создаёт baseline из violations
- [ ] CLI опции `--baseline`, `--generate-baseline` работают
- [ ] `--show-resolved` показывает исправленные violations
- [ ] Unit-тесты для всех компонентов
- [ ] Integration-тест end-to-end
- [ ] `composer check` проходит без ошибок
- [ ] CLAUDE.md обновлён с информацией о baseline

---

## Будущие улучшения

- [ ] NEON формат baseline (для совместимости с PHPStan)
- [ ] `baseline:migrate` для обработки переименований через git
- [ ] Baseline diff между версиями для PR comments
- [ ] Интеграция с `--diff` для инкрементального анализа
