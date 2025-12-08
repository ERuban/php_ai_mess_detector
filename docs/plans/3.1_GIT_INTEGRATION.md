# Git Integration

**Этап:** 3 (Практическая ценность)
**ID:** 3.1
**Сложность:** Средняя
**Зависимости:** Нет

---

## Обзор

Git интеграция позволяет анализировать только изменённый код, что критично для:

1. **CI/CD** — анализ только diff в PR
2. **Pre-commit hooks** — быстрая проверка перед коммитом
3. **Code review** — фокус на новых проблемах, а не legacy

### Use Cases

| Команда | Что анализируем |
|---------|-----------------|
| `--diff=main` | Все файлы, изменённые относительно main |
| `--diff=HEAD~3` | Файлы в последних 3 коммитах |
| `--staged` | Только staged файлы |
| `--uncommitted` | Working directory changes |

---

## Архитектура

### Файловая структура

```
src/Infrastructure/Git/
├── GitClient.php                 # Обёртка над git commands
├── DiffParser.php                # Парсинг git diff output
├── ChangedFile.php               # Value object
├── GitFileDiscovery.php          # FileDiscovery на основе git
└── BlameInfo.php                 # Информация о blame (future)
```

### GitClient

```php
final class GitClient
{
    public function __construct(
        private readonly string $repoRoot,
    ) {}

    /**
     * Проверяет, является ли директория git репозиторием.
     */
    public function isRepository(): bool
    {
        return is_dir($this->repoRoot . '/.git');
    }

    /**
     * Получает корень репозитория.
     */
    public function getRoot(): string
    {
        $output = $this->exec('git rev-parse --show-toplevel');
        return trim($output);
    }

    /**
     * Файлы, изменённые относительно base branch.
     *
     * @return list<ChangedFile>
     */
    public function getChangedFiles(string $base = 'main'): array
    {
        // Файлы изменённые в ветке
        $committed = $this->exec(
            "git diff --name-status $base...HEAD"
        );

        // Uncommitted changes
        $uncommitted = $this->exec('git diff --name-status');

        // Staged changes
        $staged = $this->exec('git diff --cached --name-status');

        return $this->parseNameStatus(
            $committed . "\n" . $uncommitted . "\n" . $staged
        );
    }

    /**
     * Только staged файлы.
     */
    public function getStagedFiles(): array
    {
        $output = $this->exec('git diff --cached --name-status');
        return $this->parseNameStatus($output);
    }

    /**
     * Только uncommitted changes.
     */
    public function getUncommittedFiles(): array
    {
        $output = $this->exec('git diff --name-status');
        return $this->parseNameStatus($output);
    }

    /**
     * Получает diff с контекстом для показа в violations.
     */
    public function getDiff(string $file, string $base = 'main'): string
    {
        return $this->exec("git diff $base...HEAD -- " . escapeshellarg($file));
    }

    /**
     * Парсит git diff --name-status output.
     *
     * @return list<ChangedFile>
     */
    private function parseNameStatus(string $output): array
    {
        $files = [];
        $lines = array_filter(explode("\n", trim($output)));

        foreach ($lines as $line) {
            if (preg_match('/^([AMDRC])\t(.+)$/', $line, $matches)) {
                $files[] = new ChangedFile(
                    path: $matches[2],
                    status: ChangeStatus::from($matches[1]),
                );
            }
            // Handle renames: R100\told\tnew
            if (preg_match('/^R\d+\t(.+)\t(.+)$/', $line, $matches)) {
                $files[] = new ChangedFile(
                    path: $matches[2],
                    status: ChangeStatus::Renamed,
                    oldPath: $matches[1],
                );
            }
        }

        return array_unique($files, SORT_REGULAR);
    }

    private function exec(string $command): string
    {
        $cwd = getcwd();
        chdir($this->repoRoot);

        $output = shell_exec($command . ' 2>/dev/null') ?? '';

        chdir($cwd);

        return $output;
    }
}
```

### ChangedFile Value Object

```php
final readonly class ChangedFile
{
    public function __construct(
        public string $path,
        public ChangeStatus $status,
        public ?string $oldPath = null, // Для rename
    ) {}

    public function isPhp(): bool
    {
        return str_ends_with($this->path, '.php');
    }

    public function isDeleted(): bool
    {
        return $this->status === ChangeStatus::Deleted;
    }
}

enum ChangeStatus: string
{
    case Added = 'A';
    case Modified = 'M';
    case Deleted = 'D';
    case Renamed = 'R';
    case Copied = 'C';
}
```

### GitFileDiscovery

```php
final class GitFileDiscovery implements FileDiscoveryInterface
{
    public function __construct(
        private readonly GitClient $git,
        private readonly string $baseBranch = 'main',
        private readonly bool $stagedOnly = false,
    ) {}

    public function discover(array $paths): array
    {
        if ($this->stagedOnly) {
            $changedFiles = $this->git->getStagedFiles();
        } else {
            $changedFiles = $this->git->getChangedFiles($this->baseBranch);
        }

        // Filter by paths and PHP extension
        $files = [];
        foreach ($changedFiles as $changed) {
            if ($changed->isDeleted()) {
                continue; // Skip deleted files
            }

            if (!$changed->isPhp()) {
                continue;
            }

            if (!$this->isInPaths($changed->path, $paths)) {
                continue;
            }

            $fullPath = $this->git->getRoot() . '/' . $changed->path;
            if (file_exists($fullPath)) {
                $files[] = new SplFileInfo($fullPath);
            }
        }

        return $files;
    }

    private function isInPaths(string $file, array $paths): bool
    {
        if (empty($paths)) {
            return true;
        }

        foreach ($paths as $path) {
            if (str_starts_with($file, $path)) {
                return true;
            }
        }

        return false;
    }
}
```

---

## Интеграция в CLI

### AnalyzeCommand

```php
protected function configure(): void
{
    $this
        // ... existing options
        ->addOption(
            'diff',
            null,
            InputOption::VALUE_OPTIONAL,
            'Analyze only files changed since branch (default: main)',
            false // false = not set, null = set without value
        )
        ->addOption(
            'staged',
            null,
            InputOption::VALUE_NONE,
            'Analyze only staged files'
        )
        ->addOption(
            'uncommitted',
            null,
            InputOption::VALUE_NONE,
            'Analyze only uncommitted changes'
        );
}

protected function execute(InputInterface $input, OutputInterface $output): int
{
    $discovery = $this->createDiscovery($input);

    // ... rest of analysis
}

private function createDiscovery(InputInterface $input): FileDiscoveryInterface
{
    $diff = $input->getOption('diff');

    if ($input->getOption('staged')) {
        return new GitFileDiscovery($this->git, stagedOnly: true);
    }

    if ($input->getOption('uncommitted')) {
        return new GitFileDiscovery(
            $this->git,
            baseBranch: 'HEAD', // Compare with HEAD
        );
    }

    if ($diff !== false) {
        $baseBranch = $diff ?? 'main'; // null = default to main
        return new GitFileDiscovery($this->git, $baseBranch);
    }

    // Default: analyze all files
    return $this->defaultDiscovery;
}
```

---

## Конфигурация

### YAML

```yaml
git:
  enabled: true
  base_branch: main  # Default branch for --diff
```

### CLI Examples

```bash
# Анализ изменений относительно main
bin/aimd analyze src/ --diff

# Относительно другой ветки
bin/aimd analyze src/ --diff=develop

# Только staged (для pre-commit hook)
bin/aimd analyze src/ --staged

# Только uncommitted
bin/aimd analyze src/ --uncommitted

# Комбинация с другими опциями
bin/aimd analyze src/ --diff=main --only-rule=complexity
```

---

## Pre-commit Hook Integration

### .pre-commit-config.yaml

```yaml
repos:
  - repo: local
    hooks:
      - id: aimd
        name: AI Mess Detector
        entry: bin/aimd analyze --staged
        language: system
        types: [php]
        pass_filenames: false
```

### Git hook script

```bash
#!/bin/bash
# .git/hooks/pre-commit

bin/aimd analyze --staged --format=text

if [ $? -ne 0 ]; then
    echo "AI Mess Detector found issues in staged files"
    exit 1
fi
```

---

## GitHub Actions Integration

```yaml
name: Code Quality

on:
  pull_request:
    branches: [main]

jobs:
  aimd:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
        with:
          fetch-depth: 0  # Full history for diff

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'

      - name: Install dependencies
        run: composer install

      - name: Run AI Mess Detector
        run: |
          bin/aimd analyze src/ \
            --diff=origin/main \
            --format=checkstyle \
            > aimd-report.xml

      - name: Report results
        uses: jwgmeligmeyling/checkstyle-github-action@v1
        with:
          path: aimd-report.xml
```

---

## Вывод изменённых строк

При использовании `--diff` violations могут показывать контекст:

```
src/Service/UserService.php
  Line 45: Cyclomatic complexity 15 exceeds threshold 10
    + public function calculate() {  // Added in this PR
    +     if ($a) {
    +         if ($b) {
```

### DiffContextEnricher

```php
final class DiffContextEnricher
{
    public function __construct(
        private readonly GitClient $git,
        private readonly string $baseBranch,
    ) {}

    public function enrich(Violation $violation): Violation
    {
        $file = $violation->symbolPath->getFilePath();
        $line = $violation->location?->line;

        if ($file === null || $line === null) {
            return $violation;
        }

        $diff = $this->git->getDiff($file, $this->baseBranch);
        $context = $this->extractContext($diff, $line);

        if ($context === null) {
            return $violation;
        }

        return $violation->withContext([
            ...$violation->context ?? [],
            'diff_context' => $context,
        ]);
    }

    private function extractContext(string $diff, int $line): ?string
    {
        // Parse unified diff and find relevant hunk
        // Return 3 lines of context around the violation
    }
}
```

---

## Тестовые случаи

```php
class GitClientTest extends TestCase
{
    private string $tempRepo;

    protected function setUp(): void
    {
        // Create temp git repository
        $this->tempRepo = sys_get_temp_dir() . '/aimd_test_' . uniqid();
        mkdir($this->tempRepo);
        chdir($this->tempRepo);
        exec('git init');
        exec('git config user.email "test@test.com"');
        exec('git config user.name "Test"');
    }

    public function testDetectsAddedFile(): void
    {
        // Create and commit initial file
        file_put_contents('Foo.php', '<?php class Foo {}');
        exec('git add . && git commit -m "initial"');

        // Create new file
        file_put_contents('Bar.php', '<?php class Bar {}');
        exec('git add Bar.php');

        $client = new GitClient($this->tempRepo);
        $files = $client->getStagedFiles();

        $this->assertCount(1, $files);
        $this->assertSame('Bar.php', $files[0]->path);
        $this->assertSame(ChangeStatus::Added, $files[0]->status);
    }

    public function testDetectsModifiedFile(): void
    {
        file_put_contents('Foo.php', '<?php class Foo {}');
        exec('git add . && git commit -m "initial"');

        file_put_contents('Foo.php', '<?php class Foo { public function bar() {} }');

        $client = new GitClient($this->tempRepo);
        $files = $client->getUncommittedFiles();

        $this->assertCount(1, $files);
        $this->assertSame(ChangeStatus::Modified, $files[0]->status);
    }

    public function testDetectsDeletedFile(): void
    {
        file_put_contents('Foo.php', '<?php class Foo {}');
        exec('git add . && git commit -m "initial"');

        unlink('Foo.php');

        $client = new GitClient($this->tempRepo);
        $files = $client->getUncommittedFiles();

        $this->assertSame(ChangeStatus::Deleted, $files[0]->status);
    }

    public function testDetectsRenamedFile(): void
    {
        file_put_contents('Foo.php', '<?php class Foo {}');
        exec('git add . && git commit -m "initial"');

        exec('git mv Foo.php Bar.php');

        $client = new GitClient($this->tempRepo);
        $files = $client->getStagedFiles();

        $this->assertSame(ChangeStatus::Renamed, $files[0]->status);
        $this->assertSame('Bar.php', $files[0]->path);
        $this->assertSame('Foo.php', $files[0]->oldPath);
    }
}

class GitFileDiscoveryTest extends TestCase
{
    public function testFiltersPhpFiles(): void
    {
        // Only .php files should be returned
    }

    public function testExcludesDeletedFiles(): void
    {
        // Deleted files should not be analyzed
    }

    public function testRespectsPathFilter(): void
    {
        // Only files in specified paths
    }
}
```

---

## Definition of Done

- [ ] `GitClient` с поддержкой diff, staged, uncommitted
- [ ] `ChangedFile` и `ChangeStatus` value objects
- [ ] `GitFileDiscovery` реализует `FileDiscoveryInterface`
- [ ] CLI опции `--diff`, `--staged`, `--uncommitted`
- [ ] YAML конфигурация `git.base_branch`
- [ ] Integration с pre-commit hooks
- [ ] Unit-тесты с реальным git repo
- [ ] Integration-тест end-to-end
- [ ] `composer check` проходит
- [ ] Документация с примерами CI/CD

---

## Будущие улучшения

- [ ] Blame информация (кто добавил проблемный код)
- [ ] Diff context в violations
- [ ] PR comment integration (GitHub, GitLab)
- [ ] Trend analysis между коммитами
- [ ] Automatic baseline generation on merge to main
