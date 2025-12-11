# RFC-003: Рефакторинг DI-конфигурации

## Резюме

Переход от ручной регистрации сервисов с `setArguments()` к autowiring в соответствии с best practices Symfony. Включает автоматическую регистрацию правил для масштабируемости при добавлении новых фич.

**Ожидаемый результат:** Сокращение ~250 строк кода, устранение риска рассинхронизации с конструкторами, подготовка к росту (Feature Gap Analysis).

## Мотивация

### Текущие проблемы

- **21 ручная регистрация** с `setArguments()`
- **14 правил** требуют по 2 вызова каждое (`registerRule()` для Rule + Options)
- Type-hints в конструкторах уже есть, но не используются
- Отсутствуют глобальные bindings для `LoggerInterface`, `ProgressReporter`
- `DependencyGraphBuilder` регистрируется дважды (строки 561 и 668) — дубликат

### Планы роста (Feature Gap Analysis)

Согласно `docs/FEATURE_GAP_ANALYSIS.md`, планируется добавить **~10+ новых правил**:
- `UnusedPrivateField`, `UnusedPrivateMethod` (высокий приоритет)
- `DevelopmentCodeFragment`, `EmptyCatchBlock` (высокий приоритет)
- `BooleanArgumentFlag`, `StaticAccess` (средний приоритет)
- и другие

**При текущем подходе:** +10 правил = +20 строк в `registerRules()` + 20 импортов

**При автоматической регистрации:** +10 правил = 0 изменений в `ContainerFactory`

## Архитектурные решения

### 1. Глобальные алиасы для autowiring

```php
LoggerInterface::class → DelegatingLogger::class
ProgressReporter::class → DelegatingProgressReporter::class
```

### 2. Автоматическая регистрация правил (НОВОЕ)

Использовать существующий паттерн `Rule::getOptionsClass()` для автоматического связывания:

```php
private function registerRules(ContainerBuilder $container): void
{
    $srcDir = \dirname(__DIR__, 2);
    $loader = new PhpFileLoader($container, new FileLocator($srcDir));

    // Авто-регистрация всех *Rule.php
    $prototype = (new Definition())
        ->setAutoconfigured(true)
        ->setAutowired(true)
        ->setLazy(true);

    $loader->registerClasses(
        $prototype,
        'AiMessDetector\\Rules\\',
        $srcDir . '/Rules/**/*Rule.php',
        $srcDir . '/Rules/AbstractRule.php',
    );
}
```

**Для Options** — новый CompilerPass `RuleOptionsCompilerPass`:

```php
// Псевдокод
foreach ($taggedRules as $ruleId => $rule) {
    $ruleClass = $container->getDefinition($ruleId)->getClass();
    $optionsClass = $ruleClass::getOptionsClass();

    $container->register($optionsClass)
        ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
        ->setArguments([$ruleClass::NAME, $optionsClass])
        ->setLazy(true);
}
```

### 3. Сохранение ручной регистрации для особых случаев

| Класс | Причина |
|-------|---------|
| `PhpFileParser` | Nullable `?Parser $parser = null` — внешняя зависимость без сервиса |
| `ChainNamespaceDetector` | Упорядоченный массив детекторов |
| `Psr4NamespaceDetector` | Скалярный параметр `'composer.json'` |
| `CompositeCollector` | Compiler pass инъекция |
| `GlobalCollectorRunner` | Compiler pass инъекция |
| `RuleExecutor` | Compiler pass инъекция |
| `FormatterRegistry` | Compiler pass инъекция |
| `RuleRegistry` | Compiler pass инъекция |

### 4. Synthetic services остаются как есть

Mutable singletons (`LoggerHolder`, `ProgressReporterHolder`, `ConfigurationHolder`, `RuleOptionsFactory`) требуют `setSynthetic(true)` для runtime-конфигурации.

## Контракты (что меняется)

### Новый метод: `configureDefaults()`

```php
private function configureDefaults(ContainerBuilder $container): void
{
    $container->setAlias(LoggerInterface::class, DelegatingLogger::class);
    $container->setAlias(ProgressReporter::class, DelegatingProgressReporter::class);
}
```

### Новый CompilerPass: `RuleOptionsCompilerPass`

```php
final class RuleOptionsCompilerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $ruleOptionsFactory = $container->findDefinition(RuleOptionsFactory::class);

        foreach ($container->findTaggedServiceIds(RuleCompilerPass::TAG) as $ruleId => $tags) {
            $ruleDefinition = $container->getDefinition($ruleId);
            $ruleClass = $ruleDefinition->getClass();

            if (!method_exists($ruleClass, 'getOptionsClass')) {
                continue;
            }

            $optionsClass = $ruleClass::getOptionsClass();
            $ruleName = $ruleClass::NAME;

            // Регистрируем Options через factory
            $container->register($optionsClass)
                ->setFactory([new Reference(RuleOptionsFactory::class), 'create'])
                ->setArguments([$ruleName, $optionsClass])
                ->setLazy(true);

            // Связываем Rule с Options
            $ruleDefinition->setArgument('$options', new Reference($optionsClass));
        }
    }
}
```

### Удаляемый метод: `registerRule()`

Полностью удаляется — логика переносится в `RuleOptionsCompilerPass`.

### Изменённые методы

- **`registerLogging()`** — убрать `setArguments()` для `DelegatingLogger`
- **`registerProgress()`** — убрать `setArguments()` для `DelegatingProgressReporter`
- **`registerCache()`** — добавить `setAutowired(true)` для `CacheFactory`
- **`registerParsers()`** — `CachedFileParser` и `FileParserFactory` на autowiring
- **`registerParallel()`** — добавить `setAutowired(true)`
- **`registerAnalysis()`** — заменить на autowiring, удалить дубликат `DependencyGraphBuilder`
- **`registerCli()`** — заменить на autowiring
- **`registerRules()`** — полностью переписать на `registerClasses()`

## Последовательность шагов

### Этап 1: Подготовка (низкий риск)

1. Зафиксировать performance baseline: `time bin/aimd analyze src/ --no-cache`
2. Добавить метод `configureDefaults()` с глобальными алиасами
3. Вызвать его в начале `create()`
4. **Проверка:** `composer check` + проверка circular deps

### Этап 2: Простые сервисы (низкий риск)

5. `DelegatingLogger` → `setAutowired(true)`
6. `DelegatingProgressReporter` → `setAutowired(true)`
7. `CacheFactory` → `setAutowired(true)`
8. **Проверка:** `composer check` + проверка circular deps

### Этап 3: Парсеры (средний риск)

9. `PhpFileParser` → оставить ручную регистрацию с `setAutowired(true)` + `setArgument('$parser', null)`
10. `CachedFileParser` → `setAutowired(true)`
11. `FileParserFactory` → `setAutowired(true)`
12. **Проверка:** `composer check` + проверка circular deps

### Этап 4: Параллельность (низкий риск)

13. `WorkerCountDetector`, `PcntlForkStrategy`, `SequentialStrategy` → `setAutowired(true)`
14. `StrategySelector` → `setAutowired(true)`
15. **Проверка:** `composer check` + проверка circular deps

### Этап 5: Analysis (высокий риск)

16. `FileProcessor` → `setAutowired(true)`
17. `CollectionOrchestrator` → `setAutowired(true)`
18. `AnalysisPipeline` → `setAutowired(true)`
19. Удалить дубликат регистрации `DependencyGraphBuilder` (строка 668)
20. **Проверка:** `composer check` + integration test + проверка circular deps

### Этап 6: CLI (средний риск)

21. `AnalyzeCommand` → `setAutowired(true)`
22. `BaselineCleanupCommand` → `setAutowired(true)`
23. `GraphExportCommand` → `setAutowired(true)`
24. **Проверка:** `composer check` + manual CLI test

### Этап 7: Автоматическая регистрация правил (высокий риск)

25. Создать `RuleOptionsCompilerPass`
26. Переписать `registerRules()` на `registerClasses()`
27. Удалить все ручные вызовы `registerRule()`
28. Удалить импорты классов правил и опций (14 Rule + 14 Options = 28 импортов)
29. Добавить `RuleOptionsCompilerPass` в `create()`
30. **Проверка:** `composer check` + integration test для всех правил

### Этап 8: Финализация

31. Удалить неиспользуемые импорты
32. Обновить документацию в CLAUDE.md (секция про DI)
33. **Финальная проверка:** полный `composer check` + performance test

## Кейсы и граничные условия

### Nullable параметры с зарегистрированными сервисами

```php
// AnalysisPipeline имеет optional параметры
?DependencyCollectorInterface $dependencyCollector = null,
?DependencyGraphBuilder $graphBuilder = null,
private readonly LoggerInterface $logger = new NullLogger(),
```

**Важно:** Symfony autowiring **игнорирует default values** если сервис зарегистрирован. Если `DependencyCollectorInterface` имеет алиас в контейнере — он будет инъектирован.

**В нашем случае:** Это корректное поведение.

### Nullable параметры БЕЗ зарегистрированного сервиса

```php
// PhpFileParser
public function __construct(
    ?Parser $parser = null,  // PhpParser\Parser — НЕ зарегистрирован
    private readonly LoggerInterface $logger = new NullLogger(),
)
```

**Решение:** Ручная регистрация с `setArgument('$parser', null)`.

### Rule без getOptionsClass()

Если правило не имеет статического метода `getOptionsClass()`, `RuleOptionsCompilerPass` его пропустит. Это позволяет иметь правила без конфигурации (simple rules).

### Порядок CompilerPass'ов

```php
$container->addCompilerPass(new CollectorCompilerPass());
$container->addCompilerPass(new GlobalCollectorCompilerPass());
$container->addCompilerPass(new RuleRegistryCompilerPass());
$container->addCompilerPass(new RuleOptionsCompilerPass());  // НОВЫЙ — перед RuleCompilerPass
$container->addCompilerPass(new RuleCompilerPass());
$container->addCompilerPass(new FormatterCompilerPass());
$container->addCompilerPass(new ConfigurationStageCompilerPass());
```

**Важно:** `RuleOptionsCompilerPass` должен выполняться **перед** `RuleCompilerPass`, чтобы Options были зарегистрированы до инъекции в Rules.

### CompilerPass + Autowiring

При ручной манипуляции аргументами в CompilerPass autowiring может конфликтовать:

```php
// В RuleOptionsCompilerPass:
$ruleDefinition->setArgument('$options', new Reference($optionsClass));
// Это явно устанавливает аргумент, autowiring не будет его перезаписывать
```

## Зависимости

- Symfony DI ^7.0|^8.0 (уже установлен)
- Никаких новых зависимостей не требуется

## Тестовый план

1. **Unit tests:** Все существующие тесты должны пройти
2. **PHPStan:** Level 8 без ошибок
3. **Deptrac:** Архитектурные правила соблюдены
4. **Circular dependencies:** Проверка после каждого этапа
5. **Integration:** `bin/aimd analyze src/` работает корректно
6. **All rules test:** Все 14 правил создаются и работают
7. **Performance:** Время запуска CLI не увеличилось значительно
8. **Manual:**
   - Проверить логирование (`--log-file=debug.log -vvv`)
   - Проверить прогресс-бар (TTY detection)
   - Проверить параллельную обработку (`--workers=4`)

### Проверка circular dependencies

После каждого этапа:
```bash
bin/aimd analyze src/ --help
```

### Performance baseline

До начала рефакторинга:
```bash
time bin/aimd analyze src/ --no-cache
```

### Проверка всех правил

```bash
# После этапа 7
bin/aimd analyze src/ --format=json | jq '.violations | group_by(.rule) | map({rule: .[0].rule, count: length})'
```

## Definition of Done

- [ ] ~~12 сервисов переведены на autowiring~~ **НЕ ПРИМЕНИМО** — synthetic services блокируют autowiring
- [ ] `PhpFileParser` оставлен с ручной регистрацией `$parser` — **сохранено как есть**
- [x] Добавлены глобальные алиасы для `LoggerInterface` и `ProgressReporter` (registerAliasForArgument)
- [x] Удалён дубликат регистрации `DependencyGraphBuilder` (строка 668)
- [x] Создан `RuleOptionsCompilerPass`
- [x] `registerRules()` переписан на `registerClasses()`
- [x] Удалены 26 импортов (13 Rule + 13 Options классов)
- [x] `composer check` проходит без ошибок
- [x] Отсутствуют circular dependencies
- [x] Все 13 правил работают корректно (через auto-registration)
- [x] CLI команды работают корректно
- [x] Performance не деградировал (0.504s vs 0.533s baseline = -5%)
- [x] CLAUDE.md обновлён
- [ ] ~~Код сократился на ~250+ строк~~ **НЕ ДОСТИГНУТО** — +54 строки из-за ограничений synthetic services

## Результат реализации (2025-12-11)

**Выполнено:**
- Автоматическая регистрация правил через `registerClasses()`
- `RuleOptionsCompilerPass` для автоматической регистрации Options
- Удалён дубликат `DependencyGraphBuilder`
- Удалены 26 неиспользуемых импортов
- Обновлена документация CLAUDE.md

**НЕ выполнено (ограничения Symfony DI):**
- Этапы 2-6 (autowiring для сервисов) — **невозможны** из-за synthetic services
- Сокращение кода на 250 строк — **не достигнуто**

**Причина:** В проекте используются **synthetic services** (`ConfigurationProviderInterface`, `RuleOptionsFactory`, `LoggerHolder`, `ProgressReporterHolder`) для runtime-конфигурации. Autowiring в Symfony DI **не работает** с зависимостями от synthetic services, потому что `hasDefinition()` возвращает `false` для них.

**Альтернативы для будущего:**
1. Заменить synthetic services на обычные singletons с setter-injection
2. Использовать service locator pattern
3. Разделить container на compile-time и runtime части

## Риски и митигация

| Риск | Вероятность | Митигация |
|------|-------------|-----------|
| Circular dependency | **Средняя** | Проверка после каждого этапа, lazy services для Rules |
| Missing binding | Средняя | Поэтапное внедрение с проверкой |
| RuleOptionsCompilerPass ошибка | Средняя | Детальные unit tests для CompilerPass |
| Порядок CompilerPass'ов | Низкая | Явное определение порядка в create() |
| Runtime configuration broken | Низкая | Synthetic services не меняем |
| Lazy services конфликт | Низкая | Integration test для всех rules |
| Performance regression | Низкая | Baseline + измерение |

## Альтернативы (отклонённые)

### YAML/PHP конфигурация в отдельном файле

**Против:** Добавляет сложность. Programmatic подход с `registerClasses()` даёт те же преимущества.

### Полный переход на `registerClasses()` для всего

**Против:** Не все классы — сервисы. Нужны сложные exclude patterns.

### PHP 8 Attributes (`#[AsRule]`)

**За:** Современный подход, конфигурация рядом с кодом.
**Против:** Требует добавления атрибутов во все правила. Можно рассмотреть в будущем.

**Примечание:** Стоит рассмотреть как "Future improvement" после стабилизации текущего подхода.

## Документация для CLAUDE.md

После завершения добавить:

```markdown
### Автоматическая регистрация правил

Правила регистрируются автоматически через `registerClasses()`:

1. Создай класс в `src/Rules/{Category}/` с суффиксом `*Rule.php`
2. Реализуй `RuleInterface`
3. Добавь статический метод `getOptionsClass()` возвращающий класс Options
4. Добавь константу `NAME` со slug'ом правила
5. Создай класс Options реализующий `RuleOptionsInterface`

Класс будет зарегистрирован **автоматически** — НЕ нужно менять `ContainerFactory`.

### Исключения для Autowiring

- `PhpFileParser::$parser` — nullable параметр без сервиса
- `Psr4NamespaceDetector::$composerJsonPath` — скалярный параметр
- `ChainNamespaceDetector` — упорядоченный массив
- Compiler pass services — аргументы заменяются при компиляции
```

## Оценка

- **Сложность:** Средняя-Высокая (из-за RuleOptionsCompilerPass)
- **Строки кода:** −250 (примерно)
- **Новые файлы:** 1 (`RuleOptionsCompilerPass.php`)
- **Изменённые файлы:** 2 (`ContainerFactory.php`, `CLAUDE.md`)
- **Оценка ревью:** 7/10 (консенсус Claude/Codex/Gemini) + расширение

## Масштабируемость

| Сценарий | До RFC-003 | После RFC-003 |
|----------|------------|---------------|
| Добавить 1 правило | +4 строки в ContainerFactory | 0 изменений |
| Добавить 10 правил | +40 строк | 0 изменений |
| Добавить 20 правил | +80 строк | 0 изменений |

## История ревью

| Дата | Ревьюер | Оценка | Основные замечания |
|------|---------|--------|-------------------|
| 2025-12-11 | Claude | — | Найден дубликат `DependencyGraphBuilder`, проблема с `?Parser` |
| 2025-12-11 | Codex | 7.5/10 | `PhpFileParser` требует ручной регистрации, circular deps недооценены |
| 2025-12-11 | Gemini | 6.5/10 | CompilerPass + autowiring конфликт, performance baseline |
| 2025-12-11 | Claude | — | Добавлена автоматическая регистрация правил (Feature Gap Analysis) |
