# Coupling Metrics

Метрики связанности измеряют зависимости между компонентами. Все коллекторы в этой категории используют `GlobalContextCollectorInterface` и работают с графом зависимостей.

---

## Coupling (Ca, Ce, Instability)

**Collector:** `CouplingCollector`
**Type:** `GlobalContextCollectorInterface`
**Provides:** `ca`, `ce`, `instability`
**Level:** Class

### Метрики

| Метрика | Описание | Формула |
|---------|----------|---------|
| `ca` | Afferent Coupling — входящие зависимости | count(dependents) |
| `ce` | Efferent Coupling — исходящие зависимости | count(dependencies) |
| `instability` | Нестабильность класса | Ce / (Ca + Ce) |

### Интерпретация Instability

| Значение | Описание |
|----------|----------|
| 0.0 | Максимально стабильный (только входящие зависимости) |
| 0.5 | Сбалансированный |
| 1.0 | Максимально нестабильный (только исходящие зависимости) |

**Стабильные классы (I ≈ 0):** Используются многими, сами зависят от немногих. Изменять сложно.

**Нестабильные классы (I ≈ 1):** Используются немногими, зависят от многих. Изменять легко.

---

## Abstractness

**Collector:** `AbstractnessCollector`
**Type:** `GlobalContextCollectorInterface`
**Requires:** `classCount.sum`, `abstractClassCount.sum`, `interfaceCount.sum`
**Provides:** `abstractness`
**Level:** Namespace

### Формула

```
A = (abstractClassCount + interfaceCount) / classCount
```

### Интерпретация

| Значение | Описание |
|----------|----------|
| 0.0 | Все классы конкретные |
| 0.5 | Сбалансированная абстракция |
| 1.0 | Все классы абстрактные/интерфейсы |

---

## Distance from Main Sequence

**Collector:** `DistanceCollector`
**Type:** `GlobalContextCollectorInterface`
**Requires:** `instability`, `abstractness`
**Provides:** `distance`
**Level:** Namespace

### Формула

```
D = |A + I - 1|
```

### Главная последовательность

Идеальные пакеты лежат на линии `A + I = 1`:
- **Высокая абстракция (A=1) + Стабильность (I=0)** = абстрактные интерфейсы
- **Низкая абстракция (A=0) + Нестабильность (I=1)** = конкретные детали реализации

### Интерпретация Distance

| Значение | Описание |
|----------|----------|
| 0.0 | На главной последовательности (идеально) |
| 0.1-0.3 | Приемлемо |
| 0.3-0.5 | Требует внимания |
| 0.5+ | Проблемная зона |

### Зоны проблем

**Zone of Pain (A≈0, I≈0):**
- Конкретные и стабильные классы
- Много зависимостей, сложно изменять
- Пример: God classes, legacy code

**Zone of Uselessness (A≈1, I≈1):**
- Абстрактные, но нестабильные
- Бесполезные абстракции без реального использования
- Пример: Over-engineering

---

## Aggregation

### CouplingCollector

```php
new MetricDefinition(
    name: 'instability',
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Average],
    ],
)
```

### AbstractnessCollector

```php
new MetricDefinition(
    name: 'abstractness',
    collectedAt: SymbolLevel::Namespace_,
    aggregations: [], // Вычисляется глобально
)
```

### DistanceCollector

```php
new MetricDefinition(
    name: 'distance',
    collectedAt: SymbolLevel::Namespace_,
    aggregations: [], // Derived метрика
)
```

---

## Пример

```php
// Стабильный интерфейс (I = 0.0, A = 1.0, D = 0.0)
interface PaymentGateway  // Ca = 10, Ce = 0
{
    public function process(Payment $p): Result;
}

// Нестабильная реализация (I = 1.0, A = 0.0, D = 0.0)
class StripeGateway implements PaymentGateway  // Ca = 0, Ce = 5
{
    public function __construct(
        private HttpClient $client,
        private Logger $logger,
        private Config $config,
    ) {}
}

// Проблемный класс в Zone of Pain (I ≈ 0, A ≈ 0, D ≈ 1)
class GodClass  // Ca = 20, Ce = 0 — все зависят от него
{
    // 1000+ строк конкретной логики
}
```
