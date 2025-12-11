# Halstead Metrics

**См. [Maintainability/README.md](../Maintainability/README.md)** для полной документации по Halstead метрикам.

Halstead метрики являются частью категории Maintainability и тесно связаны с Maintainability Index.

---

## Краткая справка

**Collector:** `HalsteadCollector`
**Provides:** `halstead.volume`, `halstead.difficulty`, `halstead.effort`, `halstead.bugs`, `halstead.time`
**Level:** Method

### Базовые компоненты

- **n1** — Уникальные операторы
- **n2** — Уникальные операнды
- **N1** — Всего операторов
- **N2** — Всего операндов

### Производные метрики

| Метрика | Формула |
|---------|---------|
| Volume | Length × log₂(Vocabulary) |
| Difficulty | (n1/2) × (N2/n2) |
| Effort | Volume × Difficulty |
| Bugs | Volume / 3000 |
| Time | Effort / 18 |

**Детали:** См. [Maintainability/README.md](../Maintainability/README.md)
