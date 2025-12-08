#!/bin/bash
# ============================================================================
# AI Mess Detector pre-commit hook
# ============================================================================
# Анализирует staged PHP файлы перед коммитом.
# Блокирует коммит при наличии violations.
#
# Установка:
#   ln -s ../../scripts/pre-commit-hook.sh .git/hooks/pre-commit
#
# Или копирование:
#   cp scripts/pre-commit-hook.sh .git/hooks/pre-commit
#   chmod +x .git/hooks/pre-commit
# ============================================================================

set -e

# Получаем список staged PHP файлов (исключаем удалённые)
STAGED_FILES=$(git diff --cached --name-only --diff-filter=ACM -- '*.php')

# Если нет staged PHP файлов, выходим успешно
if [ -z "$STAGED_FILES" ]; then
    exit 0
fi

echo "🔍 Running AI Mess Detector on staged files..."
echo ""

# Преобразуем список файлов в аргументы для команды
FILES_ARGS=$(echo "$STAGED_FILES" | tr '\n' ' ')

# Определяем путь к aimd (vendor/bin или bin/)
if [ -f "vendor/bin/aimd" ]; then
    AIMD_BIN="vendor/bin/aimd"
elif [ -f "bin/aimd" ]; then
    AIMD_BIN="bin/aimd"
else
    echo "❌ Error: aimd binary not found!"
    echo "Run 'composer install' first."
    exit 1
fi

# Запускаем анализ
# Используем baseline если он есть
BASELINE_ARG=""
if [ -f "baseline.json" ]; then
    BASELINE_ARG="--baseline=baseline.json"
fi

# Запускаем aimd
if $AIMD_BIN analyze $FILES_ARGS $BASELINE_ARG; then
    echo ""
    echo "✅ AI Mess Detector passed."
    exit 0
else
    EXIT_CODE=$?
    echo ""
    echo "❌ AI Mess Detector found issues."
    echo ""
    echo "Options:"
    echo "  - Fix the issues and try again"
    echo "  - Update baseline: $AIMD_BIN analyze src/ --generate-baseline=baseline.json"
    echo "  - Skip this check: git commit --no-verify"
    exit $EXIT_CODE
fi
