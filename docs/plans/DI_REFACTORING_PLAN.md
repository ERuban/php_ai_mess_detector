# План рефакторинга DI контейнера

**Дата создания:** 2025-12-06
**Статус:** ✅ ВЫПОЛНЕНО (все 5 этапов)
**Приоритет:** Высокий

---

## Цель

Упростить архитектуру DI с двух контейнеров до одного, используя:
- Lazy-загрузку сервисов
- Runtime-фильтрацию правил вместо исключения из контейнера
- Автоконфигурацию и autowiring
- Устранение ServiceLocator антипаттерна

---

## Текущее состояние (AS-IS)

```
BootstrapContainerFactory          ContainerFactory
         ↓                              ↓
   RuleRegistry               Runtime-контейнер с:
   ConfigLoader               - Динамической регистрацией Rules
   AnalyzeCommand             - Исключением disabled rules
         ↓                    - Synthetic сервисами
         └──────→ $container->get() ←── ServiceLocator!
```

**Проблемы:**
1. Два контейнера — сложность
2. ServiceLocator в AnalyzeCommand (`$container->get()`)
3. Динамическая регистрация Rules — избыточно
4. Нет Lazy сервисов
5. Нет автоконфигурации для Collectors/Formatters
6. Synthetic сервисы для runtime-конфигурации

---

## Целевое состояние (TO-BE)

```
ContainerFactory (единственный)
         ↓
   Все сервисы зарегистрированы статически
   Rules — Lazy (создаются только при вызове)
   Фильтрация — через RuleExecutor в runtime
         ↓
   AnalyzeCommand получает Analyzer через конструктор
   (или через минимальную фабрику)
```

**Преимущества:**
- Один контейнер — проще
- Lazy Rules не создаются, если отключены
- Тестирование упрощается
- Соответствие Symfony best practices

---

## Архитектурные решения

### 1. Единый контейнер

Объединить `BootstrapContainerFactory` и `ContainerFactory` в один `ContainerFactory`.

### 2. Runtime-конфигурация через ConfigurationProvider

Вместо synthetic сервисов — провайдер с методом установки конфигурации:

```php
interface ConfigurationProviderInterface
{
    public function getConfiguration(): AnalysisConfiguration;
    public function setConfiguration(AnalysisConfiguration $config): void;
}
```

### 3. RuleExecutor для фильтрации

Вместо исключения правил из DI — фильтрация в runtime:

```php
interface RuleExecutorInterface
{
    /** @return list<Violation> */
    public function execute(AnalysisContext $context): array;

    /** @return list<RuleInterface> */
    public function getActiveRules(): array;
}
```

### 4. Lazy Rules

Все правила регистрируются с `->setLazy(true)`. Неактивные не инстанцируются.

### 5. Автоконфигурация

```php
$container->registerForAutoconfiguration(MetricCollectorInterface::class)
    ->addTag('aimd.collector');

$container->registerForAutoconfiguration(FormatterInterface::class)
    ->addTag('aimd.formatter');

$container->registerForAutoconfiguration(RuleInterface::class)
    ->addTag('aimd.rule')
    ->setLazy(true);
```

---

## Новые/изменённые контракты

### ConfigurationProviderInterface (новый)

```php
namespace AiMessDetector\Configuration;

interface ConfigurationProviderInterface
{
    public function getConfiguration(): AnalysisConfiguration;
    public function setConfiguration(AnalysisConfiguration $config): void;
    public function getRuleOptions(): array;
    public function setRuleOptions(array $options): void;
}
```

**Расположение:** `src/Configuration/ConfigurationProviderInterface.php`

### RuleExecutorInterface (новый)

```php
namespace AiMessDetector\Analysis;

use AiMessDetector\Core\Rule\AnalysisContext;
use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Core\Violation\Violation;

interface RuleExecutorInterface
{
    /**
     * Executes all active rules and returns violations.
     *
     * @return list<Violation>
     */
    public function execute(AnalysisContext $context): array;

    /**
     * Returns list of active (not disabled) rules.
     *
     * @return list<RuleInterface>
     */
    public function getActiveRules(): array;
}
```

**Расположение:** `src/Analysis/RuleExecutorInterface.php`

### AnalyzerInterface (новый)

```php
namespace AiMessDetector\Analysis;

interface AnalyzerInterface
{
    /**
     * @param list<string> $paths
     */
    public function analyze(array $paths): AnalysisResult;
}
```

**Расположение:** `src/Analysis/AnalyzerInterface.php`

---

## Этапы реализации

### Этап 1: Подготовка инфраструктуры ✅

**Задачи:**
- [x] ~~Добавить `symfony/var-exporter` для Lazy~~ (уже установлен v8.0.0)
- [x] Создать `ConfigurationProviderInterface` и `ConfigurationProvider`
- [x] Создать `RuleExecutorInterface` и `RuleExecutor`
- [x] Создать `AnalyzerInterface`
- [x] Написать unit-тесты для новых классов

**DoD:**
- ✅ Новые интерфейсы и реализации созданы
- ✅ Unit-тесты проходят (391 тест, +15 новых)
- ✅ `composer phpstan` проходит

### Этап 2: Рефакторинг Analyzer ✅

**Задачи:**
- [x] `Analyzer` имплементирует `AnalyzerInterface`
- [x] Заменить `$rules` на `RuleExecutorInterface`
- [x] Убрать `$ruleOptions` из конструктора (перенести в ConfigurationProvider)
- [x] Обновить тесты
- [x] Обновить `RuleCompilerPass` — инжектить rules в `RuleExecutor`
- [x] Обновить `ContainerFactory` — регистрация `RuleExecutor`, `ConfigurationProvider`

**DoD:**
- ✅ Analyzer использует RuleExecutor
- ✅ Старые тесты адаптированы и проходят (391 тест)
- ✅ `composer check` проходит
- ✅ E2E: `bin/aimd analyze src/` работает
- ✅ E2E: `--disable-rule` работает

### Этап 3: Объединение контейнеров ✅

**Задачи:**
- [x] Создать единый `ContainerFactory` с:
  - Статической регистрацией всех Rules
  - RuleRegistryCompilerPass для сбора классов правил
  - Автоконфигурацией для Rules (тег aimd.rule)
- [x] Добавить константу NAME в правила (для рефлексии без инстанцирования)
- [x] Изменить RuleRegistry для работы с классами вместо экземпляров
- [x] Зарегистрировать ConfigurationProvider как сервис
- [x] Убрать `BootstrapContainerFactory`
- [x] Обновить тесты (394 теста проходят)

**DoD:**
- ✅ Один контейнер (ContainerFactory)
- ✅ Все сервисы зарегистрированы статически
- ✅ RuleRegistry использует рефлексию для получения NAME
- ✅ `composer check` проходит (394 теста, PHPStan level 8, Deptrac)
- ✅ E2E: `bin/aimd analyze src/` работает
- ✅ E2E: `--disable-rule`, `--only-rule`, CLI алиасы работают

### Этап 4: Рефакторинг AnalyzeCommand ✅

**Задачи:**
- [x] Убрать `$container->get()` (ServiceLocator)
- [x] Инжектить `AnalyzerInterface`, `FormatterRegistryInterface`, `CacheInterface` через конструктор
- [x] Использовать `ConfigurationProvider::setConfiguration()` для runtime-конфигурации
- [x] Обновить регистрацию команды в bin/aimd
- [x] Сделать Rules и Options lazy для правильного применения runtime-конфигурации
- [x] Создать CacheFactory для lazy-создания кеша на основе конфигурации

**DoD:**
- ✅ Нет прямых вызовов `$container->get()` в AnalyzeCommand
- ✅ Зависимости через конструктор
- ✅ E2E тест проходит: `bin/aimd analyze src/`
- ✅ CLI алиасы работают: `--cc-warning`, `--cc-error`
- ✅ `composer check` проходит (395 тестов, PHPStan level 8, Deptrac)

### Этап 5: Очистка ✅

**Задачи:**
- [x] Удалить `BootstrapContainerFactory` (выполнено в Этапе 3)
- [x] Проверить CompilerPass'ы — все используются, ничего удалять не нужно
- [x] Публичные сервисы — только необходимые для AnalyzeCommand и тестов
- [x] Обновить документацию (INFRASTRUCTURE.md)

**DoD:**
- ✅ Нет мёртвого кода
- ✅ `composer check` проходит (395 тестов)
- ✅ Документация актуальна

---

## Граничные случаи и риски

### Риск 1: Lazy + PHP 8.4

**Проблема:** `symfony/var-exporter` может иметь проблемы с PHP 8.4.

**Статус:** ✅ Решено. `symfony/var-exporter` v8.0.0 уже установлен и требует PHP >=8.4.

### Риск 2: Порядок выполнения правил

**Проблема:** При Lazy порядок может быть недетерминированным.

**Митигация:** Использовать priority в тегах или сортировку в RuleExecutor.

### Риск 3: RuleOptions для disabled rules

**Проблема:** Сейчас RuleOptions создаются для всех правил. Для disabled — избыточно.

**Митигация:** RuleOptionsFactory должен возвращать default options для disabled rules (Lazy + не вызываются = не создаются).

### Риск 4: Тесты ContainerFactory

**Проблема:** Текущие тесты завязаны на два контейнера.

**Митигация:** Переписать тесты для нового ContainerFactory.

---

## Тестовый план

### Unit-тесты (новые)

1. `ConfigurationProviderTest`
   - Установка и получение конфигурации
   - Установка и получение rule options

2. `RuleExecutorTest`
   - Фильтрация disabled rules
   - Фильтрация по only_rules
   - Выполнение активных правил
   - Пустой список правил

### Unit-тесты (обновить)

3. `AnalyzerTest`
   - Использование RuleExecutor вместо прямого списка rules

4. `ContainerFactoryTest`
   - Единый контейнер
   - Autoconfigure работает
   - Lazy rules

### Integration-тесты

5. `AnalyzeCommandTest`
   - E2E: `bin/aimd analyze src/`
   - `--disable-rule` работает
   - `--only-rule` работает
   - `--clear-cache` работает

---

## Чеклист перед началом

- [x] Прочитать текущий код ContainerFactory, BootstrapContainerFactory
- [x] Прочитать текущие тесты
- [x] Проверить совместимость symfony/var-exporter с PHP 8.4
- [x] Убедиться, что `composer check` проходит на текущем коде

---

## Чеклист после Этапа 2

- [x] `composer test` — все тесты проходят (391 тест)
- [x] `composer phpstan` — нет ошибок
- [x] `composer deptrac` — архитектурные слои не нарушены
- [x] `bin/aimd analyze src/` — работает
- [x] `bin/aimd analyze src/ --disable-rule=cyclomatic-complexity` — работает
- [ ] Документация INFRASTRUCTURE.md обновлена (после Этапа 5)
- [x] Коммит с описанием изменений

---

## Чеклист после Этапа 3

- [x] `composer test` — все тесты проходят (394 теста, +3 новых)
- [x] `composer phpstan` — нет ошибок
- [x] `composer deptrac` — архитектурные слои не нарушены
- [x] `bin/aimd analyze src/` — работает
- [x] `bin/aimd analyze src/ --disable-rule=cyclomatic-complexity` — работает
- [x] `bin/aimd analyze src/ --only-rule=namespace-size` — работает
- [x] CLI алиасы работают (`--cc-warning=20`)
- [x] BootstrapContainerFactory удалён
- [x] Единый ContainerFactory создан
- [x] Коммит с описанием изменений

---

## Ссылки

- [Symfony Lazy Services](https://symfony.com/doc/current/service_container/lazy_services.html)
- [Symfony Autoconfigure](https://symfony.com/doc/current/service_container.html#the-autoconfigure-option)
- [Symfony TaggedIterator](https://symfony.com/doc/current/service_container/tags.html#tagged-services-with-index)
