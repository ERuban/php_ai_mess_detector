# План: Иерархические правила с уровнями

**Дата создания:** 2025-12-06
**Статус:** ✅ Реализован
**Приоритет:** Высокий

---

## Цель

Подготовить архитектуру для правил, работающих на разных уровнях иерархии:
- **method** — методы (текущий cyclomatic-complexity)
- **class** — классы (method_count, max_ccn)
- **namespace** — неймспейсы (class_count, cohesion)

**Scope этого плана:** Только архитектурные изменения. Новые коллекторы и правила — отдельные планы.

---

## Текущее состояние (AS-IS)

### Конфигурация правил
```yaml
rules:
  cyclomatic-complexity:
    warning_threshold: 10
    error_threshold: 20
  namespace-size:
    warning_threshold: 10
```

### Структура правила
```php
interface RuleInterface {
    public function getName(): string;           // 'cyclomatic-complexity'
    public function analyze(AnalysisContext): array<Violation>;
}
```

### CLI
```bash
--cc-warning=10                    # alias
--disable-rule=cyclomatic-complexity
--rule-opt=cyclomatic-complexity:warning_threshold=10
```

### Проблемы
1. Правила плоские — нет понятия уровня
2. Нельзя задать разные пороги для method vs class
3. CLI алиасы привязаны к конкретным правилам

---

## Целевое состояние (TO-BE)

### Конфигурация правил
```yaml
rules:
  complexity:
    method:
      warning: 10
      error: 20
    class:
      max_warning: 30        # max CCN среди методов
      max_error: 50

  size:
    class:
      methods_warning: 10    # методов в классе
      methods_error: 20
    namespace:
      classes_warning: 10    # классов в неймспейсе
      classes_error: 15

  cohesion:                  # Фаза 2-3
    namespace:
      internal_ratio_warning: 0.3
      variance_warning: 0.7
```

### CLI
```bash
# Общий формат
--rule-warning complexity.method=10
--rule-error complexity.class.max=50
--disable-rule=complexity.class
--disable-rule=size              # отключить всё правило size

# Алиасы (опционально, для частых случаев)
--method-cc-warning=10           # complexity.method.warning
```

### Структура правила
```php
interface HierarchicalRuleInterface extends RuleInterface {
    /**
     * Уровни, на которых работает правило.
     * @return list<RuleLevel>
     */
    public function getSupportedLevels(): array;

    /**
     * Анализ на конкретном уровне.
     */
    public function analyzeLevel(
        RuleLevel $level,
        AnalysisContext $context,
    ): array;
}

enum RuleLevel: string {
    case Method = 'method';
    case Class_ = 'class';
    case Namespace_ = 'namespace';
}
```

---

## Архитектурные решения

### 1. Идентификация правила

**Формат:** `{rule}.{level}` или `{rule}` (для всех уровней)

```
complexity.method     → правило complexity, уровень method
complexity.class      → правило complexity, уровень class
complexity            → правило complexity, все уровни
size.namespace        → правило size, уровень namespace
```

### 2. RuleOptions с уровнями

```php
interface HierarchicalRuleOptionsInterface extends RuleOptionsInterface {
    /**
     * Получить опции для конкретного уровня.
     */
    public function forLevel(RuleLevel $level): LevelOptions;

    /**
     * Проверить, включён ли уровень.
     */
    public function isLevelEnabled(RuleLevel $level): bool;
}

// Пример
final readonly class ComplexityOptions implements HierarchicalRuleOptionsInterface {
    public function __construct(
        private MethodComplexityOptions $method,
        private ClassComplexityOptions $class,
        private array $disabledLevels = [],
    ) {}

    public function forLevel(RuleLevel $level): LevelOptions {
        return match ($level) {
            RuleLevel::Method => $this->method,
            RuleLevel::Class_ => $this->class,
            default => throw new InvalidArgumentException(),
        };
    }
}
```

### 3. Агрегация метрик на class-level

Расширить `MetricAggregator` для агрегации на уровне классов:

```php
// Текущая агрегация
SymbolPath::forNamespace('App\Service') → {class_count, total_loc, ...}

// Добавить
SymbolPath::forClass('App\Service', 'UserService') → {
    method_count,
    max_method_ccn,
    avg_method_ccn,
    total_loc,
}
```

**Источник данных:**
- `ClassCountCollector` уже считает классы
- `CyclomaticComplexityCollector` уже считает CCN методов
- Нужно агрегировать CCN по классам

### 4. Violation с уровнем

```php
final readonly class Violation {
    public function __construct(
        public Severity $severity,
        public string $message,
        public string $rule,
        public SymbolPath $symbolPath,
        public ?Location $location = null,
        public ?RuleLevel $level = null,  // NEW
    ) {}
}
```

### 5. Парсинг конфига

Расширить `AnalysisConfiguration` для вложенной структуры:

```php
final readonly class AnalysisConfiguration {
    /**
     * @param array<string, array<string, mixed>> $rules
     *        Формат: ['complexity' => ['method' => [...], 'class' => [...]]]
     */
}
```

### 6. Disable/Only с точечной нотацией

```php
final readonly class AnalysisConfiguration {
    /** @var list<string> e.g. ['complexity.class', 'size'] */
    public array $disabledRules;

    public function isRuleLevelEnabled(string $rule, RuleLevel $level): bool {
        // Проверяет:
        // - disabled 'complexity' → false для любого уровня
        // - disabled 'complexity.class' → false только для class
        // - disabled 'complexity.method' → true для class
    }
}
```

---

## Изменяемые компоненты

### Core (новое/изменения)

| Компонент | Изменение |
|-----------|-----------|
| `RuleLevel` | **NEW** enum |
| `HierarchicalRuleInterface` | **NEW** интерфейс |
| `HierarchicalRuleOptionsInterface` | **NEW** интерфейс |
| `LevelOptions` | **NEW** базовый класс/интерфейс для опций уровня |
| `Violation` | Добавить `?RuleLevel $level` |

### Configuration (изменения)

| Компонент | Изменение |
|-----------|-----------|
| `AnalysisConfiguration` | Вложенная структура rules, точечная нотация в disabled |
| `RuleOptionsFactory` | Парсинг hierarchical options |
| `RuleOptionsParser` | Парсинг `complexity.method.warning` |

### Analysis (изменения)

| Компонент | Изменение |
|-----------|-----------|
| `MetricAggregator` | Агрегация на class-level |
| `RuleExecutor` | Поддержка HierarchicalRuleInterface |
| `AnalysisContext` | Доступ к class-level метрикам |

### Infrastructure (изменения)

| Компонент | Изменение |
|-----------|-----------|
| `CliOptionsParser` | Парсинг `--rule-warning complexity.method=10` |
| `RuleRegistry` | Информация об уровнях для CLI help |

---

## Этапы реализации

### Этап 1: Core контракты ✅

**Задачи:**
- [x] Создать `RuleLevel` enum
- [x] Создать `HierarchicalRuleInterface`
- [x] Создать `HierarchicalRuleOptionsInterface`
- [x] Создать `LevelOptions` интерфейс
- [x] Добавить `?RuleLevel $level` в `Violation`
- [x] Unit-тесты

**DoD:**
- ✅ Новые контракты созданы
- ✅ Violation поддерживает level
- ✅ Существующий код не сломан

### Этап 2: Configuration ✅

**Задачи:**
- [x] Расширить `AnalysisConfiguration` для вложенных rules
- [x] Расширить `isRuleEnabled()` → `isRuleLevelEnabled()`
- [x] Обновить `RuleOptionsFactory` для hierarchical options
- [x] Создать `aimd.yaml.dist` с дефолтным конфигом
- [x] Unit-тесты для парсинга конфига

**DoD:**
- ✅ Вложенный конфиг парсится
- ✅ `isRuleLevelEnabled('complexity', RuleLevel::Class_)` работает
- ✅ Дефолтный конфиг создан

### Этап 3: MetricAggregator для class-level ✅

**Задачи:**
- [x] Добавить агрегацию метрик на уровне класса
- [x] `SymbolPath::forClass()` → `{methodCount, ccn.max, ccn.avg}`
- [x] Источник: существующие коллекторы
- [x] Unit-тесты

**DoD:**
- ✅ `repository->get(SymbolPath::forClass(...))` возвращает агрегированные метрики
- ✅ Метрики: methodCount, ccn.max, ccn.avg

### Этап 4: RuleExecutor для hierarchical rules ✅

**Задачи:**
- [x] Обновить `RuleExecutor` для поддержки `HierarchicalRuleInterface`
- [x] Фильтрация по `isRuleLevelEnabled()`
- [x] Вызов `analyzeLevel()` для каждого включённого уровня
- [x] Unit-тесты

**DoD:**
- ✅ Обычные правила работают как раньше
- ✅ Hierarchical правила вызываются для каждого уровня
- ✅ Отключённые уровни не анализируются

### Этап 5: CLI ✅

**Задачи:**
- [x] Расширить `CliOptionsParser` для точечной нотации
- [x] `--rule-warning complexity.method=10`
- [x] `--disable-rule=complexity.class`
- [x] Обновить help/description
- [x] Unit-тесты для точечной нотации

**DoD:**
- ✅ CLI с точечной нотацией работает
- ✅ `bin/aimd analyze src/ --disable-rule=complexity.class` работает

### Этап 6: Миграция существующих правил ✅

**Задачи:**
- [x] Удалить `CyclomaticComplexityRule`, создать `ComplexityRule` с method + class levels
- [ ] Удалить `NamespaceSizeRule`, создать `SizeRule` с class + namespace levels (отложено)
- [x] Удалить старые Options классы, создать новые hierarchical
- [x] Обновить тесты

**DoD:**
- ✅ Старый `CyclomaticComplexityRule` удалён
- ✅ Новый `ComplexityRule` (hierarchical) работает
- ⏳ `SizeRule` — отдельный план (требует namespace-level метрик)

---

## Граничные случаи

### 1. Неуказанный level
```yaml
rules:
  complexity:
    method:
      warning: 10
    # class не указан → отключён
```
**Решение:** Если level не указан — он отключён. Правила включаются явно.

### 2. Disable всего vs disable level
```bash
--disable-rule=complexity        # отключить всё
--disable-rule=complexity.method # отключить только method
```
**Решение:** Точечная нотация = конкретный level. Без точки = всё.

### 3. Only + Disable
```bash
--only-rule=complexity --disable-rule=complexity.class
```
**Решение:** Only фильтрует правила, disable фильтрует уровни. Результат: только complexity.method.

---

## Тестовый план

### Unit-тесты

1. **RuleLevelTest**
   - Enum values

2. **AnalysisConfigurationTest**
   - Парсинг вложенного конфига
   - isRuleLevelEnabled с точечной нотацией
   - Неуказанный level = отключён

3. **MetricAggregatorTest**
   - Агрегация class-level метрик
   - method_count, max_ccn, avg_ccn

4. **RuleExecutorTest**
   - HierarchicalRuleInterface
   - Фильтрация по уровням

5. **CliOptionsParserTest**
   - Точечная нотация

### Integration-тесты

6. **E2E**
   - `bin/aimd analyze src/ --disable-rule=complexity.class`
   - Вложенный YAML конфиг

---

## Принятые решения

### 1. Defaults для уровней
**Решение:** Правила включаются явно. Если level не указан в конфиге — он отключён.

Приложение поставляется с дефолтным конфигом (`aimd.yaml.dist`):
```yaml
rules:
  complexity:
    method:
      warning: 10
      error: 20
    class:
      max_warning: 30
      max_error: 50
  size:
    class:
      methods_warning: 10
      methods_error: 20
    namespace:
      classes_warning: 10
      classes_error: 15
```

### 2. Имена правил
**Решение:** Прямая миграция без backward compatibility.

```
cyclomatic-complexity → complexity
namespace-size → size
```

Breaking change — допустимо, проект в ранней стадии.

### 3. Приоритет реализации
**Решение:** Этапы 1-5 — инфраструктура. Этап 6 — миграция правил (часть плана).

---

## Чеклист перед началом

- [x] Ревью плана
- [x] Согласование решений
- [x] `composer check` проходит на текущем коде

---

## Реализовано (2025-12-06)

### Созданные файлы
- `src/Core/Rule/RuleLevel.php` — enum уровней
- `src/Core/Rule/LevelOptionsInterface.php` — интерфейс опций уровня
- `src/Core/Rule/HierarchicalRuleInterface.php` — интерфейс иерархических правил
- `src/Core/Rule/HierarchicalRuleOptionsInterface.php` — интерфейс опций
- `src/Rules/Complexity/MethodComplexityOptions.php` — опции method-level
- `src/Rules/Complexity/ClassComplexityOptions.php` — опции class-level
- `src/Rules/Complexity/ComplexityOptions.php` — hierarchical опции
- `src/Rules/Complexity/ComplexityRule.php` — иерархическое правило
- `aimd.yaml.dist` — дефолтный конфиг

### Изменённые файлы
- `src/Core/Violation/Violation.php` — добавлен `?RuleLevel $level`
- `src/Configuration/AnalysisConfiguration.php` — добавлен `isRuleLevelEnabled()`
- `src/Analysis/Aggregator/MetricAggregator.php` — добавлена агрегация `methodCount`
- `src/Analysis/RuleExecutor.php` — поддержка HierarchicalRuleInterface
- `src/Infrastructure/DependencyInjection/ContainerFactory.php` — регистрация ComplexityRule

### Удалённые файлы
- `src/Rules/Complexity/CyclomaticComplexityRule.php`
- `src/Rules/Complexity/CyclomaticComplexityOptions.php`
- `tests/Unit/Rules/Complexity/CyclomaticComplexityRuleTest.php`
- `tests/Unit/Rules/Complexity/CyclomaticComplexityOptionsTest.php`
