# Quick Start — Интеграция AI Mess Detector

Три способа быстро интегрировать AI Mess Detector в ваш проект:

1. **Pre-commit Hook** — проверка перед каждым коммитом
2. **GitHub Action** — автоматическая проверка в CI/CD
3. **Docker** — запуск без установки PHP локально

---

## 1. Pre-commit Hook

Автоматическая проверка staged файлов перед каждым коммитом.

### Установка

#### Вариант A: Символическая ссылка (рекомендуется)

```bash
# Создать симлинк на скрипт
ln -s ../../scripts/pre-commit-hook.sh .git/hooks/pre-commit
```

**Преимущества:**
- Автоматическое обновление при изменении скрипта
- Не нужно копировать при обновлении

#### Вариант B: Копирование

```bash
# Скопировать скрипт в .git/hooks
cp scripts/pre-commit-hook.sh .git/hooks/pre-commit
chmod +x .git/hooks/pre-commit
```

**Преимущества:**
- Работает если .git/hooks не поддерживает симлинки
- Можно модифицировать для конкретного проекта

### Использование

После установки hook будет автоматически запускаться при каждом `git commit`:

```bash
git add src/MyClass.php
git commit -m "Add new feature"

# Hook автоматически запустится:
# 🔍 Running AI Mess Detector on staged files...
# ✅ AI Mess Detector passed.
```

### Обход hook (когда нужно)

```bash
# Пропустить проверку для конкретного коммита
git commit --no-verify -m "WIP: work in progress"
```

### Настройка baseline

Если проект уже содержит legacy код с violations:

```bash
# Создать baseline для существующих проблем
bin/aimd analyze src/ --generate-baseline=baseline.json

# Теперь hook будет игнорировать проблемы из baseline
git commit -m "Add feature"
```

### Удаление hook

```bash
# Удалить hook
rm .git/hooks/pre-commit
```

---

## 2. GitHub Action

Автоматический запуск анализа при push и pull request.

### Установка

Workflow уже создан в `.github/workflows/aimd.yml` и автоматически запустится при:
- Push в ветки `main`, `master`, `develop`
- Создании pull request в эти ветки

### Настройка

Отредактируйте `.github/workflows/aimd.yml` под ваши нужды:

#### Изменить проверяемые ветки

```yaml
on:
  push:
    branches: [main, feature/*]  # Добавить свои ветки
  pull_request:
    branches: [main]
```

#### Изменить версию PHP

```yaml
strategy:
  matrix:
    php-version: ['8.4', '8.3']  # Тестировать на нескольких версиях
```

#### Добавить анализ дополнительных директорий

```yaml
- name: Run AI Mess Detector
  run: bin/aimd analyze src/ tests/
```

#### Настроить форматы вывода

```yaml
- name: Run AI Mess Detector
  run: |
    bin/aimd analyze src/ --format=json > aimd-results.json
    bin/aimd analyze src/ --format=text
```

### Просмотр результатов

1. Перейдите на вкладку **Actions** в вашем GitHub репозитории
2. Найдите workflow **AI Mess Detector**
3. Откройте конкретный run для просмотра логов

При ошибках результаты будут загружены как artifacts:

1. Откройте failed workflow run
2. Скачайте artifact `aimd-results`
3. Изучите `aimd-report.txt` или `aimd-results.json`

### Интеграция с baseline

Добавьте `baseline.json` в репозиторий:

```bash
# Создать baseline
bin/aimd analyze src/ --generate-baseline=baseline.json

# Закоммитить
git add baseline.json
git commit -m "chore: add aimd baseline"
git push
```

Workflow автоматически использует baseline если файл существует.

### Отключение workflow

Чтобы временно отключить:

```yaml
# Добавить в начало .github/workflows/aimd.yml
on:
  workflow_dispatch:  # Запуск только вручную
```

Или полностью удалить файл:

```bash
rm .github/workflows/aimd.yml
```

---

## 3. Docker

Запуск анализа в контейнере без установки PHP локально.

### Сборка образа

```bash
# Собрать локально
docker build -t aimd .

# Или использовать multi-platform build
docker buildx build --platform linux/amd64,linux/arm64 -t aimd .
```

### Использование

#### Базовый анализ

```bash
# Анализ текущей директории
docker run --rm -v $(pwd):/app aimd analyze src/

# Windows (PowerShell)
docker run --rm -v ${PWD}:/app aimd analyze src/
```

#### С baseline

```bash
# Использовать существующий baseline
docker run --rm -v $(pwd):/app aimd analyze src/ --baseline=baseline.json

# Создать новый baseline
docker run --rm -v $(pwd):/app aimd analyze src/ --generate-baseline=baseline.json
```

#### С конфигурацией

```bash
# Использовать кастомную конфигурацию
docker run --rm -v $(pwd):/app aimd analyze src/ --config=aimd.yaml
```

#### Разные форматы вывода

```bash
# JSON формат
docker run --rm -v $(pwd):/app aimd analyze src/ --format=json

# Checkstyle XML (для IDE)
docker run --rm -v $(pwd):/app aimd analyze src/ --format=checkstyle > checkstyle.xml
```

#### Интерактивный режим

```bash
# Войти в контейнер для отладки
docker run --rm -it -v $(pwd):/app aimd sh

# Внутри контейнера
/app $ aimd analyze src/
/app $ aimd analyze --help
/app $ exit
```

### Docker Compose

Создайте `docker-compose.yml` в корне проекта:

```yaml
version: '3.8'

services:
  aimd:
    image: aimd:latest
    volumes:
      - .:/app:ro
      - ./baseline.json:/app/baseline.json
    command: analyze src/ --baseline=baseline.json
```

Запуск:

```bash
# Собрать образ
docker-compose build

# Запустить анализ
docker-compose run --rm aimd

# С кастомными аргументами
docker-compose run --rm aimd analyze tests/
```

### CI/CD с Docker

#### GitLab CI

```yaml
# .gitlab-ci.yml
aimd:
  stage: test
  image: aimd:latest
  script:
    - aimd analyze src/ --baseline=baseline.json
  artifacts:
    when: on_failure
    paths:
      - aimd-results.json
```

#### Jenkins

```groovy
// Jenkinsfile
pipeline {
    agent any
    stages {
        stage('AIMD Analysis') {
            steps {
                script {
                    docker.image('aimd:latest').inside('-v $WORKSPACE:/app') {
                        sh 'aimd analyze src/ --baseline=baseline.json'
                    }
                }
            }
        }
    }
}
```

### Публикация образа

После тестирования можно опубликовать на Docker Hub:

```bash
# Login
docker login

# Tag
docker tag aimd:latest yourusername/aimd:latest
docker tag aimd:latest yourusername/aimd:1.0

# Push
docker push yourusername/aimd:latest
docker push yourusername/aimd:1.0
```

Затем другие могут использовать:

```bash
docker pull yourusername/aimd:latest
docker run --rm -v $(pwd):/app yourusername/aimd analyze src/
```

---

## Сравнение методов

| Метод | Когда использовать | Преимущества | Недостатки |
|-------|-------------------|-------------|-----------|
| **Pre-commit Hook** | Локальная разработка | • Быстрая обратная связь<br>• Предотвращает плохие коммиты<br>• Не требует CI/CD | • Можно обойти с --no-verify<br>• Нужна установка на каждой машине |
| **GitHub Action** | CI/CD pipeline | • Автоматическая проверка всех PR<br>• Невозможно обойти<br>• История результатов | • Медленнее чем локально<br>• Требует GitHub |
| **Docker** | Чистое окружение | • Не нужна локальная установка PHP<br>• Воспроизводимость<br>• Работает везде | • Требует Docker<br>• Медленнее из-за контейнера |

### Рекомендуемая стратегия

**Малые проекты (1-5 разработчиков):**
- Pre-commit Hook для локальной разработки
- GitHub Action для проверки PR

**Средние проекты (5-20 разработчиков):**
- Pre-commit Hook (опционально)
- GitHub Action (обязательно)
- Docker для разработчиков без PHP локально

**Большие проекты (20+ разработчиков):**
- GitHub Action (обязательно) с baseline
- Docker для CI/CD и разработчиков
- Pre-commit Hook (на усмотрение команды)

---

## Troubleshooting

### Pre-commit Hook не работает

**Проблема:** Hook не запускается при коммите

**Решение:**
```bash
# Проверить что hook существует и исполняемый
ls -la .git/hooks/pre-commit

# Если не исполняемый
chmod +x .git/hooks/pre-commit

# Проверить что это правильный файл
cat .git/hooks/pre-commit | head -n 5
```

**Проблема:** `aimd binary not found`

**Решение:**
```bash
# Установить зависимости
composer install

# Проверить что bin/aimd существует
ls -la bin/aimd
```

### GitHub Action падает

**Проблема:** Workflow fails на `composer install`

**Решение:**
```yaml
# Добавить в workflow:
- name: Validate composer
  run: composer validate

- name: Install dependencies
  run: composer install --no-dev --no-scripts
```

**Проблема:** Долгая установка зависимостей

**Решение:** Используйте кеширование (уже настроено в `.github/workflows/aimd.yml`)

### Docker проблемы

**Проблема:** `permission denied` при монтировании volume

**Решение:**
```bash
# Linux: добавить :z флаг для SELinux
docker run --rm -v $(pwd):/app:z aimd analyze src/

# Или изменить права
chmod -R 755 src/
```

**Проблема:** Медленная сборка образа

**Решение:**
```bash
# Использовать BuildKit
DOCKER_BUILDKIT=1 docker build -t aimd .

# Или добавить .dockerignore
echo "vendor/" >> .dockerignore
echo "tests/" >> .dockerignore
echo ".git/" >> .dockerignore
```

---

## Дополнительные ресурсы

- **Документация:** [docs/](.)
- **Конфигурация:** [CONFIGURATION.md](CONFIGURATION.md)
- **Baseline:** [docs/plans/1.4_BASELINE.md](plans/1.4_BASELINE.md)
- **Кеширование:** [CACHING.md](CACHING.md)

---

## Обратная связь

Нашли баг или есть предложение? Создайте issue в GitHub репозитории!
