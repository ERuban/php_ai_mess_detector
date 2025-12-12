# RFC-009: Code Smell Detection Rules

> **Статус:** Draft
> **Дата:** 2025-12-11
> **Источник:** [FEATURE_GAP_ANALYSIS.md](../FEATURE_GAP_ANALYSIS.md)

---

## Цель

Реализовать набор правил для обнаружения распространённых code smells и антипаттернов, которые есть в PHPMD, но отсутствуют в AIMD.

---

## Scope

### Реализуем (Quick Wins)

| Правило | Описание | PHPMD эквивалент | Приоритет |
|---------|----------|------------------|-----------|
| `goto` | Использование `goto` | GotoStatement | Высокий |
| `eval` | Использование `eval()` | EvalExpression | Высокий |
| `exit` | Использование `exit()`/`die()` | ExitExpression | Средний |
| `empty-catch` | Пустые блоки catch | EmptyCatchBlock | Высокий |
| `debug-code` | `var_dump()`, `print_r()`, `dd()`, `dump()` | DevelopmentCodeFragment | Высокий |
| `error-suppression` | Использование `@` оператора | ErrorControlOperator | Средний |
| `count-in-loop` | `count()` в условии цикла | CountInLoopExpression | Средний |
| `superglobals` | Прямой доступ к `$_GET`, `$_POST`, etc. | Superglobals | Средний |

### НЕ реализуем (требуют серьёзной доработки)

| Правило | Причина отказа |
|---------|----------------|
| `UnusedPrivateField/Method` | Требует data-flow анализа, PHPStan справляется лучше |
| `UnusedFormalParameter` | То же самое |
| `BooleanArgumentFlag` | Субъективное, спорная ценность |
| `StaticAccess` | Слишком много false positives |
| Naming conventions | PHP-CS-Fixer справляется лучше |

---

## Архитектура

### Общий подход

Создаём **один универсальный коллектор** `CodeSmellCollector`, который собирает все простые паттерны за один проход AST. Затем несколько правил читают его метрики.

```
CodeSmellCollector (один проход AST)
        ↓
┌───────┼───────┼───────┼───────┐
│       │       │       │       │
GotoRule EvalRule EmptyCatchRule ...
```

### Альтернатива: отдельные коллекторы

Можно сделать отдельный коллектор на каждый паттерн, но это:
- Больше boilerplate
- Больше файлов
- Тот же результат

**Решение:** Один `CodeSmellCollector` с конфигурируемыми детекторами.

---

## Детальный дизайн

### 1. CodeSmellCollector

**Расположение:** `src/Metrics/CodeSmell/CodeSmellCollector.php`

**Собирает метрики:**
- `codeSmell.goto.count` — количество `goto` в файле
- `codeSmell.goto.locations` — JSON с позициями `[{line, column}]`
- `codeSmell.eval.count`
- `codeSmell.eval.locations`
- `codeSmell.exit.count`
- `codeSmell.exit.locations`
- `codeSmell.emptyCatch.count`
- `codeSmell.emptyCatch.locations`
- `codeSmell.debugCode.count`
- `codeSmell.debugCode.locations`
- `codeSmell.errorSuppression.count`
- `codeSmell.errorSuppression.locations`
- `codeSmell.countInLoop.count`
- `codeSmell.countInLoop.locations`
- `codeSmell.superglobals.count`
- `codeSmell.superglobals.locations`

**Примечание:** `locations` — JSON-строка для хранения позиций в MetricBag (который поддерживает только scalar values).

### 2. CodeSmellVisitor

**Расположение:** `src/Metrics/CodeSmell/CodeSmellVisitor.php`

Обнаруживает:

| Node type | Паттерн |
|-----------|---------|
| `Stmt\Goto_` | goto statement |
| `Expr\Eval_` | eval() |
| `Expr\Exit_` | exit()/die() |
| `Stmt\Catch_` | empty catch (body empty or only comment) |
| `Expr\FuncCall` | var_dump, print_r, dd, dump, debug_backtrace |
| `Expr\ErrorSuppress` | @ operator |
| `Stmt\For_`, `Stmt\While_`, `Stmt\DoWhile_` | count() in condition |
| `Expr\Variable` | $_GET, $_POST, $_REQUEST, $_COOKIE, $_SESSION, $_SERVER, $_FILES |

### 3. Правила

Каждое правило — отдельный класс:

| Класс | Slug | Severity |
|-------|------|----------|
| `GotoRule` | `goto` | Error |
| `EvalRule` | `eval` | Error |
| `ExitRule` | `exit` | Warning |
| `EmptyCatchRule` | `empty-catch` | Error |
| `DebugCodeRule` | `debug-code` | Error |
| `ErrorSuppressionRule` | `error-suppression` | Warning |
| `CountInLoopRule` | `count-in-loop` | Warning |
| `SuperglobalsRule` | `superglobals` | Warning |

**Расположение:** `src/Rules/CodeSmell/`

### 4. Конфигурация

```yaml
# aimd.yaml
rules:
  goto:
    enabled: true
  eval:
    enabled: true
  exit:
    enabled: true
    # Можно добавить allow_in_cli: true для CLI-скриптов
  empty-catch:
    enabled: true
  debug-code:
    enabled: true
    # Дополнительные функции для детекции
    extra_functions: ['ray', 'clockwork']
  error-suppression:
    enabled: true
  count-in-loop:
    enabled: true
  superglobals:
    enabled: true
    # Разрешённые в определённых файлах
    allowed_in: ['public/index.php']
```

---

## Контракты

### CodeSmellVisitor

```php
interface CodeSmellDetectorInterface
{
    /** @return list<CodeSmellLocation> */
    public function getDetectedSmells(): array;
    public function reset(): void;
}

final readonly class CodeSmellLocation
{
    public function __construct(
        public string $type,    // 'goto', 'eval', etc.
        public int $line,
        public int $column,
        public ?string $extra = null,  // e.g., function name for debug-code
    ) {}
}
```

### Rule Options (пример)

```php
final readonly class DebugCodeOptions implements RuleOptionsInterface
{
    /** @param list<string> $extraFunctions */
    public function __construct(
        public bool $enabled = true,
        public array $extraFunctions = [],
    ) {}

    public static function fromArray(array $data): self;
    public function toArray(): array;
}
```

---

## Последовательность реализации

### Этап 1: Инфраструктура (1 PR)

1. Создать `src/Metrics/CodeSmell/` директорию
2. Реализовать `CodeSmellLocation` VO
3. Реализовать `CodeSmellVisitor` (все паттерны)
4. Реализовать `CodeSmellCollector`
5. Unit-тесты для visitor и collector

### Этап 2: Базовые правила (1 PR)

1. Создать `src/Rules/CodeSmell/` директорию
2. Реализовать `AbstractCodeSmellRule` (базовый класс)
3. Реализовать правила высокого приоритета:
   - `GotoRule`
   - `EvalRule`
   - `EmptyCatchRule`
   - `DebugCodeRule`
4. Unit-тесты для каждого правила
5. Интеграционные тесты

### Этап 3: Дополнительные правила (1 PR)

1. `ExitRule`
2. `ErrorSuppressionRule`
3. `CountInLoopRule`
4. `SuperglobalsRule`
5. Тесты

### Этап 4: Документация

1. Обновить README.md
2. Добавить описание правил в документацию
3. Примеры конфигурации

---

## Тестовый план

### Unit-тесты

**CodeSmellVisitor:**
- Обнаружение каждого типа smell
- Корректные позиции (line, column)
- Reset между файлами
- Edge cases (nested structures)

**CodeSmellCollector:**
- Корректные метрики
- JSON-сериализация locations

**Rules:**
- Генерация violations при наличии smell
- Отсутствие violations при enabled: false
- Корректные severity, message, location

### Интеграционные тесты

- Полный pipeline с включёнными правилами
- Проверка формата вывода (text, json, sarif)
- Baseline/suppression для code smell violations

---

## Definition of Done

- [ ] `CodeSmellCollector` собирает все метрики
- [ ] Все 8 правил реализованы и протестированы
- [ ] `composer check` проходит (tests + phpstan + deptrac)
- [ ] Документация обновлена
- [ ] Примеры в README

---

## Edge Cases и ограничения

### Empty catch с комментарием

```php
try {
    // ...
} catch (Exception $e) {
    // Intentionally empty
}
```

**Решение:** Считать пустым, если нет statement'ов. Комментарий — не statement.

### exit() в CLI scripts

Легитимное использование в entry points.

**Решение:** Опция `allowed_files` в конфиге.

### Debug code в тестах

```php
// tests/SomeTest.php
var_dump($result); // Может быть намеренно
```

**Решение:** Правило проверяет все файлы. Пользователь может:
- Исключить тесты в конфиге (`exclude: [tests/]`)
- Добавить в baseline
- Использовать `@aimd-ignore debug-code`

### count() в for с переменной

```php
$count = count($items);
for ($i = 0; $i < $count; $i++) {} // OK
```

vs

```php
for ($i = 0; $i < count($items); $i++) {} // BAD
```

**Решение:** Проверяем только прямой вызов count() в condition.

---

## Примечания по реализации

### Хранение locations в MetricBag

`MetricBag` хранит `array<string, int|float|string>`. Для locations используем JSON:

```php
$bag->with('codeSmell.goto.locations', json_encode($locations));
```

### Альтернатива: additionalData в AnalysisContext

Можно передавать через `AnalysisContext::$additionalData`, но это усложняет архитектуру.

**Решение:** JSON в MetricBag — проще и соответствует текущим паттернам.

---

## История изменений

| Дата | Изменение |
|------|-----------|
| 2025-12-11 | Создан RFC |
