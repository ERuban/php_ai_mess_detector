#!/bin/bash
set -euo pipefail

# ============================================================================
# Claude Code Web Environment Initialization Script
# ============================================================================
# Автоматически устанавливает инструменты и зависимости для работы ИИ агента
# с PHP проектом AI Mess Detector.
#
# Выполняется автоматически при старте сессии в Claude Code on the Web
# через SessionStart hook (.claude/settings.json).
# ============================================================================

# Цвета для логирования
readonly RED='\033[0;31m'
readonly GREEN='\033[0;32m'
readonly YELLOW='\033[1;33m'
readonly BLUE='\033[0;34m'
readonly NC='\033[0m' # No Color

# Логирование
log_info() {
    echo -e "${BLUE}[INFO]${NC} $*"
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $*"
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $*"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $*"
}

# ============================================================================
# 1. Проверка окружения
# ============================================================================

# Работать ТОЛЬКО в удалённом окружении (Claude Code on the Web)
if [ "${CLAUDE_CODE_REMOTE:-}" != "true" ]; then
    log_info "Скрипт запущен локально. Пропускаем инициализацию."
    exit 0
fi

log_info "Инициализация окружения для Claude Code on the Web..."

# ============================================================================
# 2. Установка системных утилит
# ============================================================================

log_info "Проверка системных утилит..."

# Список необходимых пакетов
REQUIRED_TOOLS=(
    "apt-utils"     # Утилиты APT (устраняет предупреждения debconf)
    "tree"          # Визуализация структуры директорий
    "shellcheck"    # Линтер bash скриптов
    "gh"            # GitHub CLI
    "bat"           # cat с syntax highlighting
    "fd-find"       # Быстрый поиск файлов
    "git-delta"     # Улучшенный git diff
)

# Проверка какие пакеты нужно установить
MISSING_TOOLS=()
for tool in "${REQUIRED_TOOLS[@]}"; do
    # apt-utils не предоставляет команду, проверяем через dpkg
    if [ "$tool" = "apt-utils" ]; then
        if ! dpkg -l | grep -q "^ii  apt-utils"; then
            MISSING_TOOLS+=("$tool")
        fi
        continue
    fi

    # Некоторые пакеты в Debian/Ubuntu имеют команды с другими именами
    CMD_NAME="$tool"
    if [ "$tool" = "fd-find" ]; then
        CMD_NAME="fdfind"
    elif [ "$tool" = "bat" ]; then
        CMD_NAME="batcat"
    elif [ "$tool" = "git-delta" ]; then
        CMD_NAME="delta"
    fi

    if ! command -v "$CMD_NAME" &> /dev/null; then
        MISSING_TOOLS+=("$tool")
    fi
done

# Установка недостающих пакетов
if [ ${#MISSING_TOOLS[@]} -gt 0 ]; then
    log_info "Установка: ${MISSING_TOOLS[*]}"

    # Создаём временную директорию с правильными правами для apt
    APT_TMP_DIR=$(mktemp -d)
    chmod 1777 "$APT_TMP_DIR"

    # Обновление списка пакетов (тихо)
    TMPDIR="$APT_TMP_DIR" apt-get update -qq || {
        log_error "Не удалось обновить список пакетов"
        rm -rf "$APT_TMP_DIR"
        exit 1
    }

    # Установка apt-utils в первую очередь
    APT_UTILS_IN_LIST=false
    for tool in "${MISSING_TOOLS[@]}"; do
        if [ "$tool" = "apt-utils" ]; then
            APT_UTILS_IN_LIST=true
            break
        fi
    done

    if [ "$APT_UTILS_IN_LIST" = true ]; then
        log_info "Установка apt-utils..."
        TMPDIR="$APT_TMP_DIR" DEBIAN_FRONTEND=noninteractive apt-get install -y -qq apt-utils || {
            log_error "Не удалось установить apt-utils"
            rm -rf "$APT_TMP_DIR"
            exit 1
        }
        # Удаляем apt-utils из списка для установки
        REMAINING_TOOLS=()
        for tool in "${MISSING_TOOLS[@]}"; do
            if [ "$tool" != "apt-utils" ]; then
                REMAINING_TOOLS+=("$tool")
            fi
        done
        MISSING_TOOLS=("${REMAINING_TOOLS[@]}")
    fi

    # Установка остальных пакетов
    if [ ${#MISSING_TOOLS[@]} -gt 0 ]; then
        TMPDIR="$APT_TMP_DIR" DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "${MISSING_TOOLS[@]}" || {
            log_error "Не удалось установить пакеты: ${MISSING_TOOLS[*]}"
            rm -rf "$APT_TMP_DIR"
            exit 1
        }
    fi

    rm -rf "$APT_TMP_DIR"
    log_success "Все необходимые пакеты установлены"
else
    log_success "Все системные утилиты уже установлены"
fi

# ============================================================================
# 3. Настройка git для использования delta
# ============================================================================

if command -v delta &> /dev/null; then
    log_info "Настройка git для использования delta..."

    git config --global core.pager delta 2>/dev/null || true
    git config --global interactive.diffFilter "delta --color-only" 2>/dev/null || true
    git config --global delta.navigate true 2>/dev/null || true
    git config --global delta.light false 2>/dev/null || true
    git config --global delta.line-numbers true 2>/dev/null || true

    log_success "Git настроен для использования delta"
fi

# ============================================================================
# 4. Установка PHP расширений
# ============================================================================

log_info "Проверка PHP расширений..."

# Проверка PHP
if ! command -v php &> /dev/null; then
    log_error "PHP не найден в системе!"
    exit 1
fi

# Определяем версию PHP для путей
PHP_VERSION=$(php -r "echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;")
PHP_INI_DIR="/etc/php/${PHP_VERSION}/cli/conf.d"
PHP_MODS_DIR="/etc/php/${PHP_VERSION}/mods-available"

# Шаг 1: Удаляем сломанные конфигурации pcov (которые вызывают warnings)
log_info "Проверка конфигурации PHP расширений..."

# Ищем и удаляем все конфигурации pcov которые ссылаются на несуществующий .so
# Проверяем только если pcov НЕ загружается (значит конфиг сломан)
if ! php -m 2>/dev/null | grep -q "^pcov$"; then
    # Используем find для поиска ini файлов с pcov
    while IFS= read -r ini_file; do
        if [ -n "$ini_file" ] && [ -f "$ini_file" ]; then
            log_info "Удаление сломанной конфигурации: $ini_file"
            rm -f "$ini_file" 2>/dev/null || true
        fi
    done < <(find /etc/php -name "*pcov*.ini" -type f 2>/dev/null || true)
fi

# Шаг 2: Установка PCOV (быстрый драйвер code coverage)
if ! php -m 2>/dev/null | grep -q "^pcov$"; then
    log_info "Установка PCOV для code coverage..."

    APT_TMP_DIR=$(mktemp -d)
    chmod 1777 "$APT_TMP_DIR"

    # Метод 1: Попытка установить через apt пакет php-pcov (наиболее надёжный)
    PCOV_INSTALLED=false

    # Обновляем apt если ещё не обновляли
    TMPDIR="$APT_TMP_DIR" apt-get update -qq 2>/dev/null || true

    # Пробуем установить php{version}-pcov или php-pcov
    for pkg in "php${PHP_VERSION}-pcov" "php-pcov"; do
        if apt-cache show "$pkg" &>/dev/null; then
            log_info "Установка $pkg через apt..."
            if TMPDIR="$APT_TMP_DIR" DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "$pkg" 2>/dev/null; then
                PCOV_INSTALLED=true
                log_success "PCOV установлен через apt ($pkg)"
                break
            fi
        fi
    done

    # Метод 2: Если apt пакет недоступен, пробуем PECL
    if [ "$PCOV_INSTALLED" = false ]; then
        log_info "apt пакет недоступен, пробуем PECL..."

        # Установка зависимостей для сборки
        TMPDIR="$APT_TMP_DIR" DEBIAN_FRONTEND=noninteractive apt-get install -y -qq \
            "php${PHP_VERSION}-dev" \
            php-pear \
            build-essential \
            2>/dev/null || true

        # Установка PCOV через PECL
        if command -v pecl &> /dev/null; then
            # Отвечаем "no" на вопрос про включение (мы включим вручную)
            echo "" | pecl install pcov 2>/dev/null && PCOV_INSTALLED=true || true
        fi

        # Включение расширения если установлено через PECL
        if [ "$PCOV_INSTALLED" = true ] && [ -d "$PHP_INI_DIR" ]; then
            echo "extension=pcov.so" > "${PHP_INI_DIR}/99-pcov.ini" 2>/dev/null || true
        fi
    fi

    rm -rf "$APT_TMP_DIR"

    # Финальная проверка
    if php -m 2>/dev/null | grep -q "^pcov$"; then
        log_success "PCOV установлен и активирован"
    else
        log_warning "PCOV не удалось установить. Code coverage будет использовать fallback-драйвер"
    fi
else
    log_success "PCOV уже установлен"
fi

# Проверка Composer
if ! command -v composer &> /dev/null; then
    log_error "Composer не найден в системе!"
    exit 1
fi

# ============================================================================
# 5. Установка composer зависимостей
# ============================================================================

log_info "Проверка composer зависимостей..."

# Проверка наличия vendor директории
if [ ! -d "vendor" ]; then
    log_info "Установка composer зависимостей..."

    composer install --no-interaction --prefer-dist || {
        log_error "Не удалось установить composer зависимости"
        exit 1
    }

    log_success "Composer зависимости установлены"
else
    log_success "Composer зависимости уже установлены"
fi

# ============================================================================
# 6. Проверка критических файлов и директорий
# ============================================================================

log_info "Проверка структуры проекта..."

CRITICAL_DIRS=(
    "src/Core"
    "src/Analysis"
    "src/Metrics"
    "src/Rules"
    "src/Reporting"
    "src/Configuration"
    "src/Infrastructure"
    "tests"
    "docs"
)

for dir in "${CRITICAL_DIRS[@]}"; do
    if [ ! -d "$dir" ]; then
        log_warning "Директория $dir не найдена"
    fi
done

CRITICAL_FILES=(
    "composer.json"
    "phpunit.xml.dist"
    "phpstan.neon"
    "deptrac.yaml"
    "CLAUDE.md"
)

for file in "${CRITICAL_FILES[@]}"; do
    if [ ! -f "$file" ]; then
        log_warning "Файл $file не найден"
    fi
done

# ============================================================================
# 7. Настройка git hooks
# ============================================================================

if [ -d ".githooks" ]; then
    log_info "Настройка git hooks..."
    git config core.hooksPath .githooks 2>/dev/null || true
    log_success "Git hooks настроены"
fi

# ============================================================================
# 8. Финализация
# ============================================================================

log_success "Окружение готово к работе!"

# Вывод версий установленных инструментов
log_info ""
log_info "Установленные инструменты:"
log_info "  PHP: $(php --version | head -n1)"
log_info "  PHP extensions: $(php -m | grep -E '^(pcov|xdebug)$' | tr '\n' ' ' || echo 'none')"
log_info "  Composer: $(composer --version | cut -d' ' -f3)"
log_info "  Git: $(git --version | cut -d' ' -f3)"
log_info "  tree: $(tree --version | head -n1)"
log_info "  shellcheck: $(shellcheck --version | grep version | cut -d' ' -f2)"
log_info "  gh: $(gh --version | head -n1 | cut -d' ' -f3)"
log_info "  bat: $(batcat --version 2>/dev/null | cut -d' ' -f2 || bat --version 2>/dev/null | cut -d' ' -f2 || echo 'N/A')"
log_info "  fd: $(fdfind --version | cut -d' ' -f2)"
log_info "  delta: $(delta --version | cut -d' ' -f2)"
log_info ""

# Вывод доступных composer команд
log_info "Доступные composer команды:"
log_info "  composer test         - Запуск PHPUnit тестов"
log_info "  composer test:coverage - Тесты с HTML coverage"
log_info "  composer phpstan      - Статический анализ (level 8)"
log_info "  composer deptrac      - Проверка архитектурных слоёв"
log_info "  composer check        - Все проверки (test + phpstan + deptrac)"
log_info "  composer cs-fix       - Исправление code style"
log_info ""

exit 0
