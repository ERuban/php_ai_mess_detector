# Size Metrics

Метрики размера измеряют количество кода, классов и структурных элементов.

---

## LOC (Lines of Code)

**Collector:** `LocCollector`
**Provides:** `loc`, `lloc`, `cloc`
**Level:** File

### Метрики

| Метрика | Описание |
|---------|----------|
| `loc` | Общее количество строк в файле |
| `lloc` | Логические строки (без пустых и комментариев) |
| `cloc` | Строки комментариев |

### Что считается

**LOC (Lines of Code):**
- Все строки файла, включая пустые

**LLOC (Logical Lines of Code):**
- Строки с кодом
- Исключая пустые строки
- Исключая строки только с комментариями

**CLOC (Comment Lines of Code):**
- Однострочные комментарии: `//`
- Многострочные комментарии: `/* ... */`
- DocBlocks: `/** ... */`

### Пример

```php
<?php
// LOC = 10
// LLOC = 4
// CLOC = 3

/**
 * Calculator class
 */
class Calculator  // LLOC +1
{
    public function add(int $a, int $b): int  // LLOC +1
    {
        // Add two numbers  // CLOC +1
        return $a + $b;  // LLOC +1
    }
}  // LLOC +1
```

---

## Class Count

**Collector:** `ClassCountCollector`
**Provides:** `classCount`, `interfaceCount`, `traitCount`, `enumCount`
**Level:** File

### Метрики

| Метрика | Описание |
|---------|----------|
| `classCount` | Именованные классы (не анонимные) |
| `interfaceCount` | Интерфейсы |
| `traitCount` | Трейты |
| `enumCount` | Enums (PHP 8.1+) |

### Что учитывается

**Классы:**
- Именованные классы: `class UserService { }`
- Abstract классы: `abstract class BaseService { }`

**Что НЕ учитывается:**
- Анонимные классы: `new class { }`

### Пример

```php
<?php

interface PaymentGateway { }  // interfaceCount +1

abstract class AbstractGateway implements PaymentGateway { }  // classCount +1

class StripeGateway extends AbstractGateway { }  // classCount +1

trait LoggerTrait { }  // traitCount +1

enum Status { case Active; }  // enumCount +1

$anon = new class { };  // НЕ учитывается

// classCount = 2
// interfaceCount = 1
// traitCount = 1
// enumCount = 1
```

---

## Property Count

**Collector:** `PropertyCountCollector`
**Provides:** `propertyCount`, `propertyCountPublic`, `propertyCountProtected`, `propertyCountPrivate`, `propertyCountStatic`
**Level:** Class

### Метрики

| Метрика | Описание |
|---------|----------|
| `propertyCount` | Общее количество свойств |
| `propertyCountPublic` | Public свойства |
| `propertyCountProtected` | Protected свойства |
| `propertyCountPrivate` | Private свойства |
| `propertyCountStatic` | Static свойства (любой видимости) |

### Что учитывается

- Обычные свойства
- Promoted properties (PHP 8.0+)
- Static свойства
- Typed и untyped свойства

**Что НЕ учитывается:**
- Dynamic properties: `$this->dynamicProp = 1`
- Constants: `const VERSION = '1.0'`

### Пример

```php
class User
{
    public int $id;                              // propertyCountPublic +1
    protected string $name;                      // propertyCountProtected +1
    private string $email;                       // propertyCountPrivate +1
    private static array $instances = [];       // propertyCountPrivate +1, propertyCountStatic +1

    public function __construct(
        public string $username,                 // propertyCountPublic +1 (promoted)
    ) {}
}

// propertyCount = 5
// propertyCountPublic = 2
// propertyCountProtected = 1
// propertyCountPrivate = 2
// propertyCountStatic = 1
```

### Интерпретация

| Property Count | Качество |
|----------------|----------|
| 0-5 | Нормально |
| 6-10 | Средняя сложность |
| 11-15 | Много состояния (SRP?) |
| 15+ | Слишком много, рефакторинг необходим |

---

## Method Count

**Collector:** `MethodCountCollector`
**Provides:** `methodCount`, `methodCountTotal`, `methodCountPublic`, `methodCountProtected`, `methodCountPrivate`, `getterCount`, `setterCount`
**Level:** Class

### Метрики

| Метрика | Описание |
|---------|----------|
| `methodCount` | Методы без геттеров/сеттеров |
| `methodCountTotal` | Все методы |
| `methodCountPublic` | Public методы (без геттеров/сеттеров) |
| `methodCountProtected` | Protected методы (без геттеров/сеттеров) |
| `methodCountPrivate` | Private методы (без геттеров/сеттеров) |
| `getterCount` | Геттеры (`get*`, `is*`, `has*`) |
| `setterCount` | Сеттеры (`set*`) |

### Определение геттеров/сеттеров

**Геттеры** (case-insensitive):
- `get*` — `getName()`, `getValue()`
- `is*` — `isActive()`, `isValid()`
- `has*` — `hasChildren()`, `hasErrors()`

**Сеттеры** (case-insensitive):
- `set*` — `setName()`, `setValue()`

### Пример

```php
class User
{
    public function getName(): string { }      // getterCount +1
    public function setName(string $name): void { }  // setterCount +1
    public function isActive(): bool { }       // getterCount +1
    public function hasPermission(): bool { }  // getterCount +1

    public function save(): void { }           // methodCountPublic +1
    protected function validate(): bool { }    // methodCountProtected +1
    private function hash(): string { }        // methodCountPrivate +1
}

// methodCountTotal = 7
// methodCount = 3 (save, validate, hash)
// getterCount = 3
// setterCount = 1
```

---

## Aggregation

### LOC, Class Count

```php
new MetricDefinition(
    name: 'loc', // 'lloc', 'cloc', 'classCount', 'interfaceCount', ...
    collectedAt: SymbolLevel::File,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average],
        SymbolLevel::Project->value => [Sum, Average],
    ],
)
```

**Агрегированные имена:** `loc.sum`, `loc.avg`, `classCount.sum`

### Property Count, Method Count

```php
new MetricDefinition(
    name: 'propertyCount', // 'methodCount', ...
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

**Агрегированные имена:** `propertyCount.sum`, `propertyCount.avg`, `methodCount.max`

---

## Использование

**LOC** — базовая метрика для оценки размера кодовой базы. Используй для отслеживания роста проекта.

**LLOC** — более точная метрика, исключающая "шум" (пустые строки, комментарии). Используй для оценки объёма логики.

**Class Count** — количество классов в проекте. Полезно для понимания архитектуры и организации кода.

**Property Count** — индикатор сложности состояния класса. Высокое значение может указывать на нарушение SRP.

**Method Count** — показывает API класса. Много методов (особенно public) может означать слишком широкую ответственность.
