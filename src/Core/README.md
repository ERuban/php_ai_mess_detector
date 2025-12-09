# Core — Контракты и примитивы

## Обзор

Core содержит базовые контракты, Value Objects и Enums, которые используются всеми остальными доменами. Core не зависит ни от чего, кроме PHP и php-parser (только для типов Node).

## Структура

```
Core/
├── Metric/
│   ├── MetricBag.php
│   ├── MetricCollectorInterface.php
│   ├── MetricDefinition.php              # VO для описания агрегаций
│   ├── MetricRepositoryInterface.php
│   ├── MethodMetricsProviderInterface.php
│   ├── MethodWithMetrics.php
│   ├── AggregationStrategy.php           # Enum стратегий
│   └── SymbolLevel.php                   # Enum уровней иерархии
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
│   ├── NamespaceDetectorInterface.php
│   └── ProjectNamespaceResolver.php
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
- `getMetricDefinitions(): array<MetricDefinition>` — описание метрик и стратегий агрегации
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
- `get(SymbolPath $symbol): MetricBag` — метрики для любого символа
- `all(SymbolType $type): iterable<SymbolInfo>` — итератор по символам заданного типа
- `has(SymbolPath $symbol): bool` — проверка существования метрик

Все уровни символов (Method, Class, File, Namespace, Project) возвращают `MetricBag`.
Агрегированные метрики используют naming convention: `{metric}.{strategy}` (например, `ccn.sum`, `loc.avg`).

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
// Метрики метода (сырые)
$metrics = $repository->get(SymbolPath::forMethod('App\Service', 'UserService', 'calculate'));
$ccn = $metrics->get('ccn'); // int

// Метрики namespace (агрегированные)
$nsMetrics = $repository->get(SymbolPath::forNamespace('App\Service'));
$avgCcn = $nsMetrics->get('ccn.avg'); // float
$totalLoc = $nsMetrics->get('loc.sum'); // int
$classCount = $nsMetrics->get('classCount.sum'); // int

// Итерация по всем методам
foreach ($repository->all(SymbolType::Method) as $methodInfo) {
    $metrics = $repository->get($methodInfo->symbolPath);
}
```

**Преимущества унифицированного API:**
- Единый тип `MetricBag` для всех уровней — проще работать
- Naming convention `{metric}.{strategy}` — понятно, какая агрегация применена
- SymbolPath уже используется для violations — переиспользование

### AggregationStrategy (Enum)

Определяет, как метрики агрегируются при переходе на более высокий уровень.

| Значение | Описание |
|----------|----------|
| `Sum` | Сумма значений |
| `Average` | Среднее арифметическое |
| `Max` | Максимум |
| `Min` | Минимум |
| `Count` | Количество элементов |

### SymbolLevel (Enum)

Уровень иерархии символа в дереве агрегации.

| Значение | Описание |
|----------|----------|
| `Method` | Метод или функция (leaf) |
| `Class_` | Класс, интерфейс, трейт, enum |
| `File` | Файл |
| `Namespace_` | Namespace |
| `Project` | Проект (root) |

### MetricDefinition

Value Object — описывает метрику и её стратегии агрегации.

**Поля:**
- `name: string` — базовое имя (`ccn`, `loc`, `classCount`)
- `collectedAt: SymbolLevel` — уровень сбора
- `aggregations: array<string, list<AggregationStrategy>>` — стратегии по уровням

**Методы:**
- `aggregatedName(AggregationStrategy $strategy): string` — `{name}.{strategy}`
- `getStrategiesForLevel(SymbolLevel $level): list<AggregationStrategy>`
- `hasAggregationsForLevel(SymbolLevel $level): bool`

**Пример:**
```php
new MetricDefinition(
    name: 'ccn',
    collectedAt: SymbolLevel::Method,
    aggregations: [
        'class' => [AggregationStrategy::Sum, AggregationStrategy::Average, AggregationStrategy::Max],
        'namespace' => [AggregationStrategy::Sum, AggregationStrategy::Average, AggregationStrategy::Max],
        'project' => [AggregationStrategy::Sum, AggregationStrategy::Average, AggregationStrategy::Max],
    ],
);
```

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

### ProjectNamespaceResolver

Определяет, принадлежит ли namespace проекту (не внешней зависимости).

**Назначение:**
- Чтение `autoload.psr-4` и `autoload-dev.psr-4` из composer.json
- Извлечение namespace префиксов проекта
- Проверка принадлежности namespace к проекту (для фильтрации внешних зависимостей)

**Конструктор:**
- `__construct(?string $composerJsonPath = null, ?array $overridePrefixes = null)`
  - `composerJsonPath` — путь к composer.json (null = автопоиск в текущей директории и выше)
  - `overridePrefixes` — переопределение префиксов (для тестирования или специфичных случаев)

**Методы:**
- `isProjectNamespace(string $namespace): bool` — проверка принадлежности namespace к проекту
- `getProjectPrefixes(): list<string>` — список обнаруженных префиксов (отсортированы по длине по убыванию)

**Примеры использования:**
```php
// Автоопределение из composer.json
$resolver = new ProjectNamespaceResolver();
$resolver->isProjectNamespace('App\\Service'); // true (если App\\ в autoload)
$resolver->isProjectNamespace('Vendor\\Package'); // false

// Явный путь к composer.json
$resolver = new ProjectNamespaceResolver('/path/to/composer.json');

// Переопределение префиксов (для тестирования)
$resolver = new ProjectNamespaceResolver(
    composerJsonPath: null,
    overridePrefixes: ['App\\', 'Domain\\'],
);
```

**Особенности:**
- Пустой namespace (глобальная область) считается проектным
- Префиксы нормализуются (удаляются trailing backslashes)
- Сортировка по длине (по убыванию) для корректной проверки вложенных namespace
- Проверка границ namespace (App не совпадает с Application)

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

1. [x] Severity enum
2. [x] RuleCategory enum
3. [x] Location VO
4. [x] SymbolPath VO
5. [x] Violation VO
6. [x] MetricBag VO
7. [x] AggregationStrategy enum
8. [x] SymbolLevel enum
9. [x] MetricDefinition VO
10. [x] MethodInfo, ClassInfo
11. [x] MetricCollectorInterface (с getMetricDefinitions)
12. [x] MetricRepositoryInterface (унифицированный MetricBag)
13. [x] RuleInterface
14. [x] FileParserInterface
15. [x] NamespaceDetectorInterface
16. [x] ViolationFilterInterface
17. [x] ParseException
18. [x] Unit-тесты

### Definition of Done

- Все контракты и VO созданы
- Unit-тесты для SymbolPath::toCanonical()
- Unit-тесты для MetricBag::merge()
- Unit-тесты для Violation::getFingerprint()
- Unit-тесты для MetricDefinition::aggregatedName()
- PHPStan level 8 без ошибок

---

## Граничные случаи

- Location с null line → выводить только file
- Global namespace → пустая строка
- SymbolPath с null namespace → начинается с `::` для глобальных функций
- MetricBag::get() для несуществующей метрики → null
- MetricBag::merge() с конфликтом ключей → значение из `$other`
