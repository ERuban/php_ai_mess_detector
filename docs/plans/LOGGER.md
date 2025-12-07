# PSR-3 Logger Integration

**Этап:** 4 (Интеграции и DX)
**ID:** 4.4
**Сложность:** Низкая
**Зависимости:** Нет

---

## Обзор

Интеграция PSR-3 логгера для:

1. **Отладка** — понимание внутренней работы анализатора
2. **Мониторинг** — интеграция с observability tools
3. **Parse errors** — логирование ошибок парсинга без остановки анализа

### Log Levels

| Level | Использование |
|-------|---------------|
| DEBUG | Детали парсинга каждого файла |
| INFO | Прогресс анализа (N files processed) |
| WARNING | Parse errors, deprecated features |
| ERROR | Critical failures |

---

## Архитектура

### Файловая структура

```
src/Infrastructure/Logging/
├── LoggerFactory.php            # Создание логгеров
├── ConsoleLogger.php            # Вывод в консоль
├── FileLogger.php               # Вывод в файл
└── NullLogger.php               # No-op (default)
```

### Зависимость

```json
{
  "require": {
    "psr/log": "^3.0"
  },
  "require-dev": {
    "monolog/monolog": "^3.0"
  }
}
```

---

## Интеграция

### Analyzer

```php
final class Analyzer
{
    public function __construct(
        // ... existing deps
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function analyze(array $paths): AnalysisResult
    {
        $this->logger->info('Starting analysis', [
            'paths' => $paths,
        ]);

        $files = $this->discovery->discover($paths);

        $this->logger->info('Discovered files', [
            'count' => count($files),
        ]);

        $collected = [];
        foreach ($files as $i => $file) {
            $this->logger->debug('Parsing file', [
                'file' => $file->getPathname(),
                'index' => $i + 1,
                'total' => count($files),
            ]);

            try {
                $ast = $this->parser->parse($file);
                $collected[] = $this->collector->collect($file, $ast);
            } catch (ParseException $e) {
                $this->logger->warning('Failed to parse file', [
                    'file' => $file->getPathname(),
                    'error' => $e->getMessage(),
                ]);
                // Continue with other files
            }
        }

        $this->logger->info('Collection complete', [
            'processed' => count($collected),
            'errors' => count($files) - count($collected),
        ]);

        // ... aggregation and analysis

        $this->logger->info('Analysis complete', [
            'violations' => count($violations),
        ]);

        return new AnalysisResult($violations);
    }
}
```

### PhpFileParser

```php
final class PhpFileParser implements FileParserInterface
{
    public function __construct(
        private readonly Parser $parser,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    public function parse(SplFileInfo $file): array
    {
        $content = file_get_contents($file->getPathname());

        $this->logger->debug('Parsing', [
            'file' => $file->getPathname(),
            'size' => strlen($content),
        ]);

        try {
            $ast = $this->parser->parse($content);

            $this->logger->debug('Parsed successfully', [
                'file' => $file->getPathname(),
                'nodes' => $this->countNodes($ast),
            ]);

            return $ast ?? [];
        } catch (Error $e) {
            $this->logger->warning('Parse error', [
                'file' => $file->getPathname(),
                'line' => $e->getStartLine(),
                'message' => $e->getMessage(),
            ]);

            throw new ParseException(
                $file->getPathname(),
                $e->getMessage(),
                $e
            );
        }
    }
}
```

---

## ConsoleLogger

```php
final class ConsoleLogger extends AbstractLogger
{
    public function __construct(
        private readonly OutputInterface $output,
        private readonly string $minLevel = LogLevel::INFO,
    ) {}

    public function log($level, $message, array $context = []): void
    {
        if (!$this->shouldLog($level)) {
            return;
        }

        $formatted = $this->format($level, $message, $context);

        match ($level) {
            LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::EMERGENCY
                => $this->output->writeln("<error>$formatted</error>"),
            LogLevel::WARNING
                => $this->output->writeln("<comment>$formatted</comment>"),
            LogLevel::INFO
                => $this->output->writeln("<info>$formatted</info>"),
            default
                => $this->output->writeln($formatted, OutputInterface::VERBOSITY_VERBOSE),
        };
    }

    private function format(string $level, string $message, array $context): string
    {
        $timestamp = date('H:i:s');
        $levelUpper = strtoupper($level);

        $contextStr = '';
        if (!empty($context)) {
            $contextStr = ' ' . json_encode($context, JSON_UNESCAPED_SLASHES);
        }

        return "[$timestamp] [$levelUpper] $message$contextStr";
    }

    private function shouldLog(string $level): bool
    {
        $levels = [
            LogLevel::DEBUG => 0,
            LogLevel::INFO => 1,
            LogLevel::NOTICE => 2,
            LogLevel::WARNING => 3,
            LogLevel::ERROR => 4,
            LogLevel::CRITICAL => 5,
            LogLevel::ALERT => 6,
            LogLevel::EMERGENCY => 7,
        ];

        return $levels[$level] >= $levels[$this->minLevel];
    }
}
```

---

## FileLogger

```php
final class FileLogger extends AbstractLogger
{
    private $handle;

    public function __construct(
        string $path,
        private readonly string $minLevel = LogLevel::DEBUG,
    ) {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $this->handle = fopen($path, 'a');
        if ($this->handle === false) {
            throw new RuntimeException("Cannot open log file: $path");
        }
    }

    public function log($level, $message, array $context = []): void
    {
        if (!$this->shouldLog($level)) {
            return;
        }

        $line = json_encode([
            'timestamp' => date('c'),
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ], JSON_UNESCAPED_SLASHES) . "\n";

        fwrite($this->handle, $line);
    }

    public function __destruct()
    {
        if ($this->handle) {
            fclose($this->handle);
        }
    }
}
```

---

## LoggerFactory

```php
final class LoggerFactory
{
    public function create(
        OutputInterface $output,
        ?string $logFile = null,
        string $level = LogLevel::INFO,
    ): LoggerInterface {
        $loggers = [];

        // Console logger (respects verbosity)
        if ($output->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE) {
            $loggers[] = new ConsoleLogger($output, $level);
        }

        // File logger
        if ($logFile !== null) {
            $loggers[] = new FileLogger($logFile, LogLevel::DEBUG);
        }

        if (empty($loggers)) {
            return new NullLogger();
        }

        if (count($loggers) === 1) {
            return $loggers[0];
        }

        // Composite logger
        return new class($loggers) extends AbstractLogger {
            public function __construct(private readonly array $loggers) {}

            public function log($level, $message, array $context = []): void
            {
                foreach ($this->loggers as $logger) {
                    $logger->log($level, $message, $context);
                }
            }
        };
    }
}
```

---

## CLI Integration

```php
// AnalyzeCommand
protected function configure(): void
{
    $this
        // ... existing options
        ->addOption(
            'log-file',
            null,
            InputOption::VALUE_REQUIRED,
            'Write debug log to file'
        )
        ->addOption(
            'log-level',
            null,
            InputOption::VALUE_REQUIRED,
            'Minimum log level (debug, info, warning, error)',
            'info'
        );
}

protected function execute(InputInterface $input, OutputInterface $output): int
{
    $logger = $this->loggerFactory->create(
        $output,
        $input->getOption('log-file'),
        $input->getOption('log-level'),
    );

    // Inject logger into components
    $analyzer = $this->createAnalyzer($logger);

    // ...
}
```

### Usage

```bash
# Normal output (no debug)
bin/aimd analyze src/

# Verbose console output
bin/aimd analyze src/ -v

# Very verbose (debug level)
bin/aimd analyze src/ -vvv

# Log to file
bin/aimd analyze src/ --log-file=/tmp/aimd.log

# Set log level
bin/aimd analyze src/ --log-level=debug -v
```

---

## Конфигурация

### YAML

```yaml
logging:
  level: info
  file: null  # or path to log file
```

---

## Log Output Examples

### Console (-v)

```
[10:15:30] [INFO] Starting analysis
[10:15:30] [INFO] Discovered files {"count":150}
[10:15:31] [WARNING] Failed to parse file {"file":"src/Legacy.php","error":"Syntax error"}
[10:15:45] [INFO] Collection complete {"processed":149,"errors":1}
[10:15:46] [INFO] Analysis complete {"violations":23}
```

### File (JSON Lines)

```json
{"timestamp":"2025-12-07T10:15:30+00:00","level":"info","message":"Starting analysis","context":{"paths":["src/"]}}
{"timestamp":"2025-12-07T10:15:30+00:00","level":"debug","message":"Parsing file","context":{"file":"src/Foo.php","index":1,"total":150}}
```

---

## Тестовые случаи

```php
class ConsoleLoggerTest extends TestCase
{
    public function testLogsToOutput(): void
    {
        $output = new BufferedOutput();
        $logger = new ConsoleLogger($output);

        $logger->info('Test message');

        $this->assertStringContainsString('Test message', $output->fetch());
    }

    public function testRespectsMinLevel(): void
    {
        $output = new BufferedOutput();
        $logger = new ConsoleLogger($output, LogLevel::WARNING);

        $logger->info('Should not appear');
        $logger->warning('Should appear');

        $content = $output->fetch();
        $this->assertStringNotContainsString('Should not appear', $content);
        $this->assertStringContainsString('Should appear', $content);
    }

    public function testFormatsContext(): void
    {
        $output = new BufferedOutput();
        $logger = new ConsoleLogger($output);

        $logger->info('Processing', ['file' => 'test.php']);

        $this->assertStringContainsString('"file":"test.php"', $output->fetch());
    }
}

class FileLoggerTest extends TestCase
{
    public function testWritesToFile(): void
    {
        $path = sys_get_temp_dir() . '/aimd_test_' . uniqid() . '.log';
        $logger = new FileLogger($path);

        $logger->info('Test');

        $this->assertFileExists($path);
        $this->assertStringContainsString('Test', file_get_contents($path));

        unlink($path);
    }

    public function testCreatesDirectory(): void
    {
        $path = sys_get_temp_dir() . '/aimd_' . uniqid() . '/nested/log.log';
        $logger = new FileLogger($path);

        $logger->info('Test');

        $this->assertFileExists($path);

        // Cleanup
        unlink($path);
        rmdir(dirname($path));
        rmdir(dirname(dirname($path)));
    }

    public function testWritesJsonLines(): void
    {
        $path = sys_get_temp_dir() . '/aimd_test.log';
        $logger = new FileLogger($path);

        $logger->info('Test', ['key' => 'value']);

        $line = file_get_contents($path);
        $data = json_decode($line, true);

        $this->assertSame('info', $data['level']);
        $this->assertSame('Test', $data['message']);
        $this->assertSame(['key' => 'value'], $data['context']);

        unlink($path);
    }
}

class LoggerFactoryTest extends TestCase
{
    public function testCreatesNullLoggerByDefault(): void;
    public function testCreatesConsoleLoggerWithVerbosity(): void;
    public function testCreatesFileLoggerWhenPathProvided(): void;
    public function testCreatesCompositeLogger(): void;
}
```

---

## Definition of Done

- [ ] `ConsoleLogger` реализован с PSR-3 интерфейсом
- [ ] `FileLogger` реализован с JSON Lines форматом
- [ ] `LoggerFactory` создаёт appropriate logger
- [ ] Logger интегрирован в `Analyzer`
- [ ] Logger интегрирован в `PhpFileParser`
- [ ] CLI опции `--log-file`, `--log-level`
- [ ] `-v` флаг включает console logging
- [ ] YAML конфигурация
- [ ] Unit-тесты
- [ ] `composer check` проходит
- [ ] Документация обновлена

---

## Будущие улучшения

- [ ] Monolog integration (для production)
- [ ] Structured logging (JSON to stdout for k8s)
- [ ] Performance metrics logging
- [ ] Log rotation for file logger
