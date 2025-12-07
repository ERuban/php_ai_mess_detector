# Roadmap: AI Mess Detector

**Последнее обновление:** 2025-12-07

---

## Текущее состояние

Проект находится в стабильном рабочем состоянии:

- **796 тестов**, покрытие 87%
- **PHPStan level 8**, 0 ошибок
- **Deptrac**, 0 нарушений архитектуры
- Все основные метрики реализованы
- CLI полностью функционален

---

## Завершённые фазы

| Фаза | Описание | Статус |
|------|----------|--------|
| Core | Контракты и примитивы | ✅ |
| Metrics | CCN, LOC, Halstead, MI, LCOM, DIT, WMC | ✅ |
| Coupling | Ca, Ce, Instability, Abstractness, Distance | ✅ |
| Rules | Complexity, Size, Maintainability, LCOM, Inheritance, Coupling, Distance | ✅ |
| Analysis | 5-фазный pipeline с dependency graph | ✅ |
| Reporting | Text, JSON, Checkstyle форматтеры | ✅ |
| Configuration | YAML + CLI options | ✅ |
| Infrastructure | DI, кеширование, CLI | ✅ |

---

## Планируемые улучшения

### Приоритет 1: Новые форматтеры

| Форматтер | Описание | Сложность |
|-----------|----------|-----------|
| **XmlFormatter** | PHPMD-совместимый XML для IDE | Низкая |
| **GitLabCodeQualityFormatter** | Code Quality reports для GitLab MR | Средняя |
| **SarifFormatter** | SARIF для GitHub Security | Средняя |

### Приоритет 2: Новые метрики

| Метрика | Описание | Сложность |
|---------|----------|-----------|
| **Cognitive Complexity** | Более точная оценка сложности понимания кода | Средняя |
| **TCC/LCC** | Tight/Loose Class Cohesion | Средняя |
| **RFC** | Response for a Class | Низкая |

### Приоритет 3: Архитектурный анализ

| Функция | Описание | Сложность |
|---------|----------|-----------|
| **Circular Dependency Detection** | Поиск циклических зависимостей | Средняя |
| **Architectural Rules** | DSL для описания архитектурных ограничений | Высокая |
| **Dependency Graph Export** | Экспорт в DOT/Graphviz | Низкая |

### Приоритет 4: Производительность

| Улучшение | Описание | Сложность |
|-----------|----------|-----------|
| **Параллелизация Collection** | pcntl_fork или parallel ext | Высокая |
| **SQLite Repository** | Для очень больших проектов | Средняя |
| **Incremental Analysis** | Анализ только изменённых файлов | Высокая |

### Приоритет 5: DX улучшения

| Улучшение | Описание | Сложность |
|-----------|----------|-----------|
| **PSR Logger** | Детальное логирование | Низкая |
| **Progress Bar** | Прогресс анализа | Низкая |
| **--fix suggestions** | Предложения по исправлению | Средняя |
| **Watch mode** | Автоматический перезапуск | Средняя |

---

## Отложенные задачи

| Задача | Причина |
|--------|---------|
| ParseException логирование | Требует PSR Logger зависимости |
| ContainerFactory рефакторинг | Текущая реализация достаточно чистая |

---

## Как внести вклад

1. Выбери задачу из списка выше
2. Создай issue для обсуждения
3. Реализуй в feature branch
4. Убедись что `composer check` проходит
5. Создай PR с описанием изменений

---

## Принципы разработки

- **Граф зависимостей:** Infrastructure → Analysis → Metrics/Rules → Core
- **Stateless Rules, Stateful-per-file Collectors**
- **Immutable Value Objects** (MetricBag, Violation, etc.)
- **Atomic cache writes**
- **PHPStan level 8 обязателен**
