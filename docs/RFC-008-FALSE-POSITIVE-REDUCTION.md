# RFC-008: Уменьшение ложных срабатываний правил

## Резюме

Добавление флагов в Options правил для фильтрации классов, которые по своей природе не должны проверяться определёнными правилами (readonly DTO, data classes, тесты, сгенерированный код).

## Мотивация

Текущие правила не учитывают контекст классов:
- **LCOM** на readonly DTO даёт высокие значения, т.к. свойства намеренно независимы
- **PropertyCount** срабатывает на DTO с constructor promotion, где много свойств — норма
- **WMC** накапливается на Entity с тривиальными геттерами/сеттерами
- **Maintainability Index** нестабилен на коротких файлах и имеет специфику в тестах

## Подход к реализации

### Архитектурное решение

Информация о классах (readonly, только promoted properties и т.д.) должна собираться на фазе Collection и храниться как метрики. Правила на фазе Analysis используют эти метрики для фильтрации.

**Причины:**
1. Правила **stateless** и не имеют доступа к AST
2. Сохраняется разделение фаз pipeline
3. Метрики кешируются — повторный анализ быстрее
4. Разные правила могут использовать одни и те же метрики

### Новые метрики (собираются в MethodCountCollector)

| Метрика | Тип | Описание |
|---------|-----|----------|
| `isReadonly` | bool (0/1) | Класс объявлен как `readonly class` |
| `isPromotedPropertiesOnly` | bool (0/1) | Все свойства — promoted (в конструкторе) |
| `isDataClass` | bool (0/1) | Derived: методы только геттеры/сеттеры/конструктор |

**Формула isDataClass:**
```
isDataClass = (methodCount == 0) || (getterCount + setterCount == methodCountTotal - constructorCount)
```

Где `constructorCount = 1` если есть `__construct`, иначе `0`.

---

## Этап 1: Сбор метрик readonly и isPromotedPropertiesOnly

### 1.1 MethodCountMetrics — добавить поля

**Файл:** `src/Metrics/Structure/MethodCountMetrics.php`

```php
// Добавить публичные свойства:
public bool $isReadonly = false;
public bool $hasConstructor = false;
```

**DoD:**
- [ ] Поля добавлены
- [ ] PHPStan проходит

### 1.2 MethodCountVisitor — собирать isReadonly и hasConstructor

**Файл:** `src/Metrics/Structure/MethodCountVisitor.php`

**Изменения в `enterNode()` при обработке Class_:**
```php
if ($node instanceof Class_) {
    // ... существующий код ...
    $this->classMetrics[$fqn]->isReadonly = $node->isReadonly();
    // ... при обработке конструктора ...
}
```

**Изменения в `countMethod()`:**
```php
if ($methodName === '__construct') {
    $metrics->hasConstructor = true;
}
```

**DoD:**
- [ ] isReadonly определяется корректно
- [ ] hasConstructor определяется корректно
- [ ] Unit-тесты на readonly class
- [ ] Unit-тесты на класс с/без конструктора

### 1.3 MethodCountCollector — экспортировать новые метрики

**Файл:** `src/Metrics/Structure/MethodCountCollector.php`

**Добавить константы:**
```php
private const METRIC_IS_READONLY = 'isReadonly';
private const METRIC_IS_PROMOTED_PROPERTIES_ONLY = 'isPromotedPropertiesOnly';
private const METRIC_IS_DATA_CLASS = 'isDataClass';
```

**В `provides()`:**
```php
return [
    // ... существующие ...
    self::METRIC_IS_READONLY,
    self::METRIC_IS_PROMOTED_PROPERTIES_ONLY,
    self::METRIC_IS_DATA_CLASS,
];
```

**В `collect()` и `getClassesWithMetrics()`:**
```php
// isPromotedPropertiesOnly = все свойства promoted
$isPromotedOnly = $metrics->propertyCount > 0
    && $metrics->propertyCount === $metrics->promotedPropertyCount;

// isDataClass = только геттеры/сеттеры/конструктор
$nonAccessorMethods = $metrics->methodCountTotal
    - $metrics->getterCount
    - $metrics->setterCount
    - ($metrics->hasConstructor ? 1 : 0);
$isDataClass = $nonAccessorMethods === 0;

$bag = $bag
    ->with(self::METRIC_IS_READONLY . ':' . $classFqn, $metrics->isReadonly ? 1 : 0)
    ->with(self::METRIC_IS_PROMOTED_PROPERTIES_ONLY . ':' . $classFqn, $isPromotedOnly ? 1 : 0)
    ->with(self::METRIC_IS_DATA_CLASS . ':' . $classFqn, $isDataClass ? 1 : 0);
```

**DoD:**
- [ ] Метрики экспортируются
- [ ] getMetricDefinitions() обновлён
- [ ] Integration-тест на readonly DTO class

---

## Этап 2: LcomRule — excludeReadonly, minMethods

### 2.1 LcomOptions — добавить флаги

**Файл:** `src/Rules/Structure/LcomOptions.php`

```php
public function __construct(
    public bool $enabled = true,
    public int $warning = 2,
    public int $error = 3,
    public bool $excludeReadonly = true,     // NEW
    public int $minMethods = 3,              // NEW
) {}
```

**fromArray():**
```php
return new self(
    // ... существующие ...
    excludeReadonly: (bool) ($config['exclude_readonly'] ?? $config['excludeReadonly'] ?? true),
    minMethods: (int) ($config['min_methods'] ?? $config['minMethods'] ?? 3),
);
```

**DoD:**
- [ ] Конструктор обновлён
- [ ] fromArray() обновлён
- [ ] Unit-тесты на парсинг опций

### 2.2 LcomRule — использовать фильтры

**Файл:** `src/Rules/Structure/LcomRule.php`

**requires():**
```php
return [self::METRIC_LCOM, 'methodCount', 'isReadonly'];
```

**analyze():**
```php
foreach ($context->metrics->all(SymbolType::Class_) as $classInfo) {
    $metrics = $context->metrics->get($classInfo->symbolPath);

    // Skip readonly classes if configured
    if ($this->options->excludeReadonly && $metrics->get('isReadonly') === 1) {
        continue;
    }

    // Skip classes with too few methods
    $methodCount = (int) ($metrics->get('methodCount') ?? 0);
    if ($methodCount < $this->options->minMethods) {
        continue;
    }

    $lcom = $metrics->get(self::METRIC_LCOM);
    // ... остальной код без изменений ...
}
```

**getCliAliases():**
```php
return [
    'lcom-warning' => 'warning',
    'lcom-error' => 'error',
    'lcom-exclude-readonly' => 'excludeReadonly',
    'lcom-min-methods' => 'minMethods',
];
```

**DoD:**
- [ ] Фильтрация по readonly работает
- [ ] Фильтрация по minMethods работает
- [ ] Unit-тесты на фильтрацию
- [ ] CLI алиасы работают

---

## Этап 3: PropertyCountRule — excludeReadonly, excludePromotedOnly

### 3.1 PropertyCountOptions — добавить флаги

**Файл:** `src/Rules/Size/PropertyCountOptions.php`

```php
public function __construct(
    public bool $enabled = true,
    public int $warning = 10,
    public int $error = 15,
    public bool $excludeReadonly = true,         // NEW
    public bool $excludePromotedOnly = true,     // NEW
) {}
```

**DoD:**
- [ ] Конструктор обновлён
- [ ] fromArray() обновлён
- [ ] Unit-тесты

### 3.2 PropertyCountRule — использовать фильтры

**Файл:** `src/Rules/Size/PropertyCountRule.php`

**requires():**
```php
return ['propertyCount', 'isReadonly', 'isPromotedPropertiesOnly'];
```

**analyze():**
```php
// Skip readonly classes if configured
if ($this->options->excludeReadonly && $metrics->get('isReadonly') === 1) {
    continue;
}

// Skip classes with only promoted properties if configured
if ($this->options->excludePromotedOnly && $metrics->get('isPromotedPropertiesOnly') === 1) {
    continue;
}
```

**DoD:**
- [ ] Фильтрация работает
- [ ] Unit-тесты
- [ ] CLI алиасы

---

## Этап 4: WmcRule — excludeDataClasses

### 4.1 WmcOptions — добавить флаг

**Файл:** `src/Rules/Structure/WmcOptions.php`

```php
public function __construct(
    public bool $enabled = true,
    public int $warning = 35,
    public int $error = 50,
    public bool $excludeDataClasses = false,     // NEW (opt-in)
) {}
```

**DoD:**
- [ ] Конструктор обновлён
- [ ] fromArray() обновлён

### 4.2 WmcRule — использовать фильтр

**Файл:** `src/Rules/Structure/WmcRule.php`

**requires():**
```php
return [self::METRIC_WMC, 'isDataClass'];
```

**analyze():**
```php
if ($this->options->excludeDataClasses && $metrics->get('isDataClass') === 1) {
    continue;
}
```

**DoD:**
- [ ] Фильтрация работает
- [ ] Unit-тесты

---

## Этап 5: MaintainabilityRule — excludeTests, minLoc

### 5.1 MaintainabilityOptions — добавить флаги

**Файл:** `src/Rules/Maintainability/MaintainabilityOptions.php`

```php
public function __construct(
    public bool $enabled = true,
    public float $warning = 65.0,
    public float $error = 20.0,
    public bool $excludeTests = true,     // NEW
    public int $minLoc = 10,              // NEW
) {}
```

**DoD:**
- [ ] Конструктор обновлён
- [ ] fromArray() обновлён

### 5.2 MaintainabilityRule — использовать фильтры

**Файл:** `src/Rules/Maintainability/MaintainabilityRule.php`

MaintainabilityRule работает на уровне методов, поэтому нужна проверка по файлу:

**requires():**
```php
return [self::METRIC_MI, 'lloc'];  // lloc для minLoc check
```

**analyze():**
```php
foreach ($context->metrics->all(SymbolType::Method) as $methodInfo) {
    // Skip test files if configured
    if ($this->options->excludeTests && $this->isTestFile($methodInfo->file)) {
        continue;
    }

    $metrics = $context->metrics->get($methodInfo->symbolPath);

    // Skip methods with too few LOC
    $lloc = (int) ($metrics->get('lloc') ?? 0);
    if ($lloc < $this->options->minLoc) {
        continue;
    }

    // ... остальной код ...
}

private function isTestFile(string $file): bool
{
    return str_ends_with($file, 'Test.php')
        || str_contains($file, '/tests/')
        || str_contains($file, '/Tests/');
}
```

**DoD:**
- [ ] Фильтрация по тестам работает
- [ ] Фильтрация по minLoc работает
- [ ] Unit-тесты

---

## Этап 6: Документация и тесты

### 6.1 Обновить CLAUDE.md

Добавить информацию о новых CLI опциях:
```bash
# Фильтрация ложных срабатываний
bin/aimd analyze src/ --lcom-exclude-readonly=false  # включить readonly классы
bin/aimd analyze src/ --lcom-min-methods=5           # минимум 5 методов для LCOM
bin/aimd analyze src/ --property-exclude-readonly=false
bin/aimd analyze src/ --wmc-exclude-data-classes     # исключить data classes
bin/aimd analyze src/ --mi-exclude-tests=false       # включить тесты
```

### 6.2 Обновить README.md в src/Rules/

Документировать новые опции для каждого правила.

### 6.3 Integration-тесты

Создать тестовые fixtures:
- `tests/Fixture/ReadonlyDto.php` — readonly class с promoted properties
- `tests/Fixture/DataClassEntity.php` — класс только с геттерами/сеттерами
- `tests/Fixture/SmallClass.php` — класс с 1-2 методами

**DoD:**
- [ ] Документация обновлена
- [ ] Integration-тесты проходят
- [ ] `composer check` проходит

---

## Приоритеты реализации

1. **Этап 1** (метрики) — блокирует все остальные
2. **Этап 2** (LCOM) — самый частый false positive
3. **Этап 3** (PropertyCount) — второй по частоте
4. **Этап 5** (Maintainability) — полезен сразу
5. **Этап 4** (WMC) — opt-in, менее критичен
6. **Этап 6** (документация) — финализация

---

## Возможности параллельного выполнения

- Этапы 2, 3, 4, 5 могут выполняться **параллельно** после завершения Этапа 1
- Каждый этап изменяет разные файлы
- Этап 6 выполняется после всех остальных

---

## Оценка сложности

| Этап | Файлы | Сложность |
|------|-------|-----------|
| 1 | 3 | Средняя |
| 2 | 2 | Низкая |
| 3 | 2 | Низкая |
| 4 | 2 | Низкая |
| 5 | 2 | Средняя |
| 6 | 3+ | Низкая |

**Общая оценка:** ~4-6 часов работы агентов.
