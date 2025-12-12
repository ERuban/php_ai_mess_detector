# CodeSmell — Детекторы паттернов кода

## Обзор

CodeSmell коллектор обнаруживает распространённые антипаттерны и "запахи" кода за один проход AST.

## Детектируемые паттерны

| Тип | Описание | Пример |
|-----|----------|--------|
| `goto` | Использование `goto` | `goto label;` |
| `eval` | Использование `eval()` | `eval($code);` |
| `exit` | Использование `exit()`/`die()` | `exit(1);` |
| `empty_catch` | Пустые блоки catch | `catch (Exception $e) {}` |
| `debug_code` | Отладочный код | `var_dump($x);` |
| `error_suppression` | Оператор `@` | `@file_get_contents()` |
| `count_in_loop` | `count()` в условии цикла | `for ($i = 0; $i < count($arr); $i++)` |
| `superglobals` | Прямой доступ к superglobals | `$_GET['id']` |

## Метрики

Для каждого типа собираются две метрики:

- `codeSmell.{type}.count` — количество вхождений в файле
- `codeSmell.{type}.locations` — JSON с позициями `[{line, column, extra}]`

## Debug-функции

Детектируются следующие функции:
- `var_dump`, `print_r`, `var_export`
- `dd`, `dump` (Laravel/Symfony)
- `debug_backtrace`, `debug_print_backtrace`

## Superglobals

Детектируются:
- `$_GET`, `$_POST`, `$_REQUEST`
- `$_COOKIE`, `$_SESSION`
- `$_SERVER`, `$_FILES`, `$_ENV`

## Использование

Коллектор регистрируется автоматически. Правила в `src/Rules/CodeSmell/` используют его метрики для генерации violations.
