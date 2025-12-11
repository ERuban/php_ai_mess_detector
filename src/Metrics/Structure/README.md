# Structure Metrics

Метрики структуры измеряют связность, иерархию и организацию классов.

---

## TCC/LCC (Tight/Loose Class Cohesion)

**Collector:** `TccLccCollector`
**Provides:** `tcc`, `lcc`
**Level:** Class

### Формулы

**TCC (Tight Class Cohesion):**
```
TCC = NDC / NP

Где:
- NDC = Number of Direct Connections (пары методов с общим атрибутом)
- NP = Maximum Possible Pairs = N × (N - 1) / 2
- N = количество публичных методов
```

**LCC (Loose Class Cohesion):**
```
LCC = NIC / NP

Где:
- NIC = Number of Indirect Connections (транзитивно связанные пары)
```

### Отличия от LCOM

| Аспект | LCOM | TCC/LCC |
|--------|------|---------|
| Диапазон | 0 to ∞ | 0 to 1 |
| Интерпретация | Сложная (меньше = лучше) | Простая (1 = идеально) |
| Методы | Все методы | Только public |
| Транзитивность | Нет | LCC учитывает |

### Примеры

**Идеальная связность (TCC = 1.0):**

```php
class Rectangle
{
    private float $width;
    private float $height;

    public function getArea(): float {
        return $this->width * $this->height;  // uses both
    }

    public function getPerimeter(): float {
        return 2 * ($this->width + $this->height);  // uses both
    }
}
// NDC = 1, NP = 1, TCC = 1.0
```

**Нет связности (TCC = 0.0):**

```php
class GodClass
{
    private UserRepository $users;
    private OrderRepository $orders;

    public function findUser(int $id): User {
        return $this->users->find($id);  // only $users
    }

    public function createOrder(array $data): Order {
        return $this->orders->create($data);  // only $orders
    }
}
// NDC = 0, NP = 1, TCC = 0.0
```

### Интерпретация

| TCC | Качество |
|-----|----------|
| 1.0 | Идеальная связность |
| 0.5-1.0 | Хорошая связность |
| 0.3-0.5 | Средняя связность |
| < 0.3 | Низкая связность (SRP нарушен) |
| 0.0 | Класс нужно разделить |

---

## LCOM4 (Lack of Cohesion of Methods)

**Collector:** `LcomCollector`
**Provides:** `lcom`
**Level:** Class

### Алгоритм

LCOM4 = количество связных компонентов в графе методов.

**Граф строится так:**
1. Вершины = все методы класса
2. Рёбра = два метода обращаются к одному свойству (`$this->property`)
3. Подсчёт компонентов связности (BFS)

### Интерпретация

| LCOM | Описание |
|------|----------|
| 0 | Класс без методов |
| 1 | Идеально связный класс |
| 2+ | Класс можно разбить на N частей |

**Пример:**

```php
class Service
{
    private $a;
    private $b;

    public function m1() { return $this->a; }
    public function m2() { return $this->a; }
    public function m3() { return $this->b; }
    public function m4() { return $this->b; }
}
// m1-m2 связаны (share $a), m3-m4 связаны (share $b)
// LCOM = 2 (два компонента)
```

---

## RFC (Response For Class)

**Collector:** `RfcCollector`
**Provides:** `rfc`, `rfc_own`, `rfc_external`
**Level:** Class

### Формула

```
RFC = |RS|

Где RS (Response Set) включает:
- Все методы класса (public, protected, private)
- Все методы/функции, вызываемые из методов класса
```

### Компоненты

| Метрика | Описание |
|---------|----------|
| `rfc_own` | Собственные методы класса |
| `rfc_external` | Уникальные внешние вызовы |
| `rfc` | `rfc_own + rfc_external` |

### Пример

```php
class OrderProcessor
{
    public function process(Order $order): void
    {
        $user = $this->userRepo->find($order->userId);      // +1
        $this->validator->validate($order);                  // +1
        $this->priceCalculator->calculate($order);           // +1
        $payment = $this->paymentGateway->process($order);   // +1
    }
}
// rfc_own = 1 (process)
// rfc_external = 4 (find, validate, calculate, process)
// RFC = 5
```

### Интерпретация

| RFC | Качество |
|-----|----------|
| 0-20 | Простой класс |
| 20-50 | Средняя сложность |
| 50-100 | Много зависимостей |
| 100+ | Очень сложный, трудно тестировать |

---

## WMC (Weighted Methods per Class)

**Collector:** `WmcCollector`
**Provides:** `wmc`
**Level:** Class

### Формула

```
WMC = Σ CCN(method_i)
```

Сумма цикломатической сложности всех методов класса.

### Интерпретация

| WMC | Качество |
|-----|----------|
| 0-20 | Простой класс |
| 20-50 | Средняя сложность |
| 50-100 | Сложный класс |
| 100+ | Очень сложный, рефакторинг необходим |

---

## DIT (Depth of Inheritance Tree)

**Collector:** `InheritanceDepthCollector`
**Provides:** `dit`
**Level:** Class

### Алгоритм

DIT = глубина класса в иерархии наследования.

- Классы без родителей: DIT = 0
- Наследники стандартных PHP классов (Exception, DateTime, и т.д.): DIT = 1
- Для других: рекурсивный подсчёт через цепочку наследования

### Интерпретация

| DIT | Качество |
|-----|----------|
| 0-2 | Нормально |
| 3-4 | Внимание |
| 5+ | Слишком глубокая иерархия |

---

## NOC (Number of Children)

**Collector:** `NocCollector`
**Type:** `GlobalContextCollectorInterface`
**Provides:** `noc`
**Level:** Class

### Формула

```
NOC = количество прямых наследников (extends/implements)
```

**Важно:** Только прямые наследники, не транзитивные (внуки не считаются).

### Пример

```php
interface PaymentGateway { }

class StripeGateway implements PaymentGateway { }  // +1
class PayPalGateway implements PaymentGateway { }  // +1

// NOC(PaymentGateway) = 2
```

### Интерпретация

| NOC | Качество |
|-----|----------|
| 0 | Leaf-класс |
| 1-5 | Нормально |
| 6-10 | Широкая иерархия |
| 10+ | Слишком много наследников |

**Высокий NOC — это нормально для:**
- Интерфейсов стратегий
- Abstract factory patterns
- Plugin architectures

**Высокий NOC — проблема для:**
- God classes
- Fragile Base Class Problem
- LSP нарушения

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
| `getterCount` | Методы `get*`, `is*`, `has*` |
| `setterCount` | Методы `set*` |

---

## Aggregation

Все метрики класс-уровня агрегируются вверх:

```php
new MetricDefinition(
    name: 'lcom', // 'tcc', 'lcc', 'rfc', 'wmc', 'dit', 'noc', 'methodCount'
    collectedAt: SymbolLevel::Class_,
    aggregations: [
        SymbolLevel::Namespace_->value => [Sum, Average, Max],
        SymbolLevel::Project->value => [Sum, Average, Max],
    ],
)
```

**Агрегированные имена:** `lcom.avg`, `tcc.max`, `rfc.sum`, `wmc.avg`, и т.д.
