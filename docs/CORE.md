# Core — Контракты и примитивы

## Обзор

Core содержит базовые контракты, Value Objects и Enums, которые используются всеми остальными доменами. Core не зависит ни от чего, кроме PHP и php-parser (только для типов Node).

## Структура

```
Core/
├── Metric/
│   ├── MetricBag.php
│   ├── MetricCollectorInterface.php
│   ├── MethodMetricsProviderInterface.php
│   ├── MethodWithMetrics.php
│   ├── MetricRepositoryInterface.php
│   └── AggregatedMetrics.php
├── Rule/
│   ├── RuleInterface.php
│   ├── RuleCategory.php
│   └── AnalysisContext.php
├── Symbol/
│   ├── SymbolType.php
│   ├── SymbolInfo.php
│   ├── MethodInfo.php
│   ├── ClassInfo.php
│   └── ClassType.php
├── Ast/
│   └── FileParserInterface.php
├── Namespace_/
│   └── NamespaceDetectorInterface.php
├── Violation/
│   ├── Violation.php
│   ├── Severity.php
│   ├── SymbolPath.php
│   ├── Location.php
│   └── Filter/
│       └── ViolationFilterInterface.php
└── Exception/
    └── ParseException.php
```

---

## Контракты метрик

### MetricCollectorInterface

Коллектор собирает конкретную группу метрик из AST.

**Методы:**
- `getName(): string` — уникальное имя коллектора
- `provides(): array<string>` — список метрик, которые собирает (для dependency resolution)
- `getVisitor(): NodeVisitorAbstract` — visitor для обхода AST
- `collect(SplFileInfo $file, array $ast): MetricBag` — сбор метрик после обхода
- `reset(): void` — сброс состояния visitor между файлами

**Теги DI:** `aimd.collector`

### MethodMetricsProviderInterface

Опциональный интерфейс для коллекторов, предоставляющих метрики на уровне методов/функций.

Позволяет Analyzer извлекать детальные метрики без знания о конкретных типах коллекторов.
Это обеспечивает корректное разделение слоёв: Analysis зависит от Core-абстракций, не от Metrics-реализаций.

**Методы:**
- `getMethodsWithMetrics(): list<MethodWithMetrics>` — возвращает метрики методов после обхода AST

**Использование:** Реализуется коллекторами, которые собирают метрики на уровне методов (например, CyclomaticComplexityCollector).

### MethodWithMetrics

Value Object — метод/функция с собранными метриками.

**Поля:**
- `namespace: ?string` — namespace (null для глобальных функций)
- `class: ?string` — имя класса (null для функций)
- `method: string` — имя метода/функции
- `line: int` — номер строки
- `metrics: MetricBag` — собранные метрики

**Методы:**
- `getSymbolPath(): ?SymbolPath` — создаёт SymbolPath (null для closures)

### MetricBag

Value Object — контейнер метрик для одной сущности (файл/класс/метод).

**Методы:**
- `set(string $name, int|float $value): void`
- `get(string $name): int|float|null`
- `has(string $name): bool`
- `all(): array<string, int|float>`
- `merge(self $other): self` — объединение метрик (для параллелизации)
- `withPrefix(string $prefix): self` — добавляет префикс к именам метрик

**Serializable:** Да (для передачи между процессами)

### MetricRepositoryInterface

Доступ к собранным метрикам для правил. Использует `SymbolPath` для унифицированного доступа.

**Методы:**
- `get(SymbolPath $symbol): MetricBag|AggregatedMetrics` — метрики для любого символа
- `all(SymbolType $type): iterable<SymbolInfo>` — итератор по символам заданного типа
- `has(SymbolPath $symbol): bool` — проверка существования метрик

**SymbolType (Enum):**
```php
enum SymbolType {
    case Method;    // все методы
    case Class_;    // все классы
    case File;      // все файлы
    case Namespace_; // все namespaces
}
```

**Примеры использования:**
```php
// Метрики метода
$metrics = $repository->get(SymbolPath::forMethod('App\Service', 'UserService', 'calculate'));

// Метрики namespace (агрегированные)
$aggregated = $repository->get(SymbolPath::forNamespace('App\Service'));

// Итерация по всем методам
foreach ($repository->all(SymbolType::Method) as $methodInfo) {
    $metrics = $repository->get($methodInfo->symbolPath);
}
```

**Преимущества упрощённого API:**
- 3 метода вместо 9 — проще реализовать и тестировать
- Единый паттерн доступа через SymbolPath
- SymbolPath уже используется для violations — переиспользование

### AggregatedMetrics

Value Object — агрегированные метрики для namespace/module/project.

**Поля:**
- `namespace: string` — идентификатор (namespace prefix или "project")
- `classCount: int`
- `methodCount: int`
- `totalLoc: int`
- `avgCyclomaticComplexity: float`
- `maxCyclomaticComplexity: int`
- `avgLoc: float`
- `firstFile: string` — для Location в violations

---

## Контракты правил

### RuleInterface

Правило анализирует метрики и генерирует violations. **Полностью stateless.**

**Методы:**
- `getName(): string` — уникальное имя правила (slug)
- `getDescription(): string` — человекочитаемое описание
- `getCategory(): RuleCategory` — категория для группировки
- `requires(): array<string>` — какие метрики требуются (для автоактивации коллекторов)
- `analyze(AnalysisContext $context): array<Violation>` — анализ метрик, генерация violations

**Static:**
- `getOptionsClass(): class-string<RuleOptionsInterface>` — класс опций правила
- `getCliAliases(): array<string, string>` — CLI short aliases для опций

**Теги DI:** `aimd.rule`

### RuleCategory (Enum)

| Значение | Описание |
|----------|----------|
| `Complexity` | CC, NPath, Cognitive |
| `Size` | NamespaceSize, ClassSize, MethodLength |
| `Design` | GodClass, Coupling |
| `Naming` | ShortVariable, LongVariable |
| `Maintainability` | MI, Code Duplication |

---

## Value Objects нарушений

### Severity (Enum)

| Значение | Exit Code | Описание |
|----------|-----------|----------|
| `Warning` | 1 | Требует внимания |
| `Error` | 2 | Критическая проблема |

### Location

Физическое расположение нарушения в файловой системе.

**Поля:**
- `file: string` — путь к файлу
- `line: ?int` — номер строки (null для namespace-level)

**Методы:**
- `toString(): string` — `"file.php:42"` или `"file.php"`

### SymbolPath

Стабильный идентификатор символа для baseline. Не зависит от номера строки.

**Поля:**
- `namespace: ?string` — `App\Service`
- `type: ?string` — `UserService` (class/interface/trait/enum)
- `member: ?string` — `calculateTotal` (method/function)

**Методы:**
- `toCanonical(): string` — канонический формат для baseline

**Factory methods:**
- `forMethod(namespace, class, method): self`
- `forClass(namespace, class): self`
- `forNamespace(namespace): self`
- `forFile(path): self`
- `forGlobalFunction(namespace, function): self`

**Примеры canonical:**
- `App\Service\UserService::calculateTotal` — метод
- `App\Service\UserService` — класс
- `file:src/Service/UserService.php` — файл
- `App\Service` — namespace
- `::globalFunction` — глобальная функция

### Violation

Нарушение правила.

**Поля:**
- `location: Location`
- `symbolPath: SymbolPath`
- `ruleName: string`
- `message: string`
- `severity: Severity`
- `metricValue: ?int` — значение метрики (для отчётов)

**Методы:**
- `getFingerprint(): string` — уникальный идентификатор для baseline (`ruleName:symbolPath`)

---

## Прочие контракты

### FileParserInterface

**Методы:**
- `parse(SplFileInfo $file): array<Node>` — парсинг PHP файла в AST
- Throws: `ParseException`

### NamespaceDetectorInterface

**Методы:**
- `detect(SplFileInfo $file): string` — определение namespace файла (пустая строка для global)

### ViolationFilterInterface

Заготовка для baseline и suppression.

**Методы:**
- `shouldInclude(Violation $violation): bool` — включать ли violation в отчёт

### ParseException

**Поля:**
- `file: string` — путь к файлу с ошибкой
- `message: string` — описание ошибки парсинга

---

## Info-классы для итераторов

### MethodInfo

**Поля:**
- `fqn: string` — `App\Service\User::calculate`
- `namespace: string`
- `class: string`
- `name: string`
- `file: string`
- `line: int`

**Методы:**
- `getSymbolPath(): SymbolPath` — создаёт SymbolPath для метода

### ClassInfo

**Поля:**
- `fqn: string` — `App\Service\User`
- `namespace: string`
- `name: string`
- `file: string`
- `line: int`
- `type: ClassType` — class/interface/trait/enum

**Методы:**
- `getSymbolPath(): SymbolPath` — создаёт SymbolPath для класса

---

## Этапы реализации

### Шаги

1. [ ] Severity enum
2. [ ] RuleCategory enum
3. [ ] Location VO
4. [ ] SymbolPath VO
5. [ ] Violation VO
6. [ ] MetricBag VO
7. [ ] AggregatedMetrics VO
8. [ ] MethodInfo, ClassInfo
9. [ ] MetricCollectorInterface
10. [ ] MetricRepositoryInterface
11. [ ] RuleInterface
12. [ ] FileParserInterface
13. [ ] NamespaceDetectorInterface
14. [ ] ViolationFilterInterface
15. [ ] ParseException
16. [ ] Unit-тесты

### Definition of Done

- Все контракты и VO созданы
- Unit-тесты для SymbolPath::toCanonical()
- Unit-тесты для MetricBag::merge()
- Unit-тесты для Violation::getFingerprint()
- PHPStan level 9 без ошибок

---

## Граничные случаи

- Location с null line → выводить только file
- Global namespace → пустая строка
- SymbolPath с null namespace → начинается с `::` для глобальных функций
- MetricBag::get() для несуществующей метрики → null
- MetricBag::merge() с конфликтом ключей → значение из `$other`
