<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Integration\Analysis;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Analysis\Discovery\FinderFileDiscovery;
use AiMessDetector\Analysis\Pipeline\AnalysisResult;
use AiMessDetector\Analysis\RuleExecution\RuleExecutor;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationHolder;
use AiMessDetector\Core\Rule\RuleInterface;
use AiMessDetector\Core\Violation\Location;
use AiMessDetector\Core\Violation\Severity;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Core\Violation\Violation;
use AiMessDetector\Infrastructure\Ast\PhpFileParser;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[CoversClass(Analyzer::class)]
#[CoversClass(AnalysisResult::class)]
final class AnalyzerTest extends TestCase
{
    private string $fixturesDir;

    protected function setUp(): void
    {
        $this->fixturesDir = sys_get_temp_dir() . '/aimd-analyzer-test-' . uniqid();
        mkdir($this->fixturesDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->fixturesDir);
    }

    #[Test]
    public function itAnalyzesFilesAndCollectsMetrics(): void
    {
        $this->createFile(
            'Service.php',
            <<<'PHP'
<?php
namespace App\Service;

class UserService
{
    public function find(int $id): ?array
    {
        if ($id > 0) {
            return ['id' => $id];
        }
        return null;
    }
}
PHP
        );

        $analyzer = $this->createAnalyzer([]);

        $result = $analyzer->analyze($this->fixturesDir);

        self::assertSame(1, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);
        self::assertGreaterThan(0.0, $result->duration);
        self::assertInstanceOf(AnalysisResult::class, $result);
    }

    #[Test]
    public function itSkipsFilesWithParseErrors(): void
    {
        $this->createFile('Valid.php', '<?php class Valid {}');
        $this->createFile('Invalid.php', '<?php class { syntax error');

        $analyzer = $this->createAnalyzer([]);

        $result = $analyzer->analyze($this->fixturesDir);

        self::assertSame(1, $result->filesAnalyzed);
        self::assertSame(1, $result->filesSkipped);
    }

    #[Test]
    public function itExecutesRulesAndCollectsViolations(): void
    {
        $this->createFile('Test.php', '<?php class Test {}');

        $mockRule = $this->createMock(RuleInterface::class);
        $mockRule->method('getName')->willReturn('test-rule');
        $mockRule->method('analyze')->willReturn([
            new Violation(
                location: new Location($this->fixturesDir . '/Test.php', 1),
                symbolPath: SymbolPath::forClass('', 'Test'),
                ruleName: 'test-rule',
                message: 'Test violation',
                severity: Severity::Warning,
            ),
        ]);

        $analyzer = $this->createAnalyzer([$mockRule]);

        $result = $analyzer->analyze($this->fixturesDir);

        self::assertCount(1, $result->violations);
        self::assertTrue($result->hasWarnings());
        self::assertFalse($result->hasErrors());
        self::assertSame(1, $result->getExitCode());
    }

    #[Test]
    public function itReturnsExitCode2ForErrors(): void
    {
        $this->createFile('Test.php', '<?php class Test {}');

        $mockRule = $this->createMock(RuleInterface::class);
        $mockRule->method('getName')->willReturn('test-rule');
        $mockRule->method('analyze')->willReturn([
            new Violation(
                location: new Location($this->fixturesDir . '/Test.php', 1),
                symbolPath: SymbolPath::forClass('', 'Test'),
                ruleName: 'test-rule',
                message: 'Critical error',
                severity: Severity::Error,
            ),
        ]);

        $analyzer = $this->createAnalyzer([$mockRule]);

        $result = $analyzer->analyze($this->fixturesDir);

        self::assertTrue($result->hasErrors());
        self::assertSame(2, $result->getExitCode());
    }

    #[Test]
    public function itReturnsExitCode0ForNoViolations(): void
    {
        $this->createFile('Clean.php', '<?php class Clean {}');

        $mockRule = $this->createMock(RuleInterface::class);
        $mockRule->method('getName')->willReturn('test-rule');
        $mockRule->method('analyze')->willReturn([]);

        $analyzer = $this->createAnalyzer([$mockRule]);

        $result = $analyzer->analyze($this->fixturesDir);

        self::assertSame(0, $result->getExitCode());
        self::assertSame([], $result->violations);
    }

    #[Test]
    public function itHandlesEmptyDirectory(): void
    {
        $analyzer = $this->createAnalyzer([]);

        $result = $analyzer->analyze($this->fixturesDir);

        self::assertSame(0, $result->filesAnalyzed);
        self::assertSame(0, $result->filesSkipped);
        self::assertSame([], $result->violations);
    }

    #[Test]
    public function itAcceptsMultiplePaths(): void
    {
        mkdir($this->fixturesDir . '/src', 0755, true);
        mkdir($this->fixturesDir . '/lib', 0755, true);

        $this->createFile('src/Service.php', '<?php class Service {}');
        $this->createFile('lib/Helper.php', '<?php class Helper {}');

        $analyzer = $this->createAnalyzer([]);

        $result = $analyzer->analyze([
            $this->fixturesDir . '/src',
            $this->fixturesDir . '/lib',
        ]);

        self::assertSame(2, $result->filesAnalyzed);
    }


    #[Test]
    public function itAggregatesFileLevelMetricsToNamespace(): void
    {
        // Create two files in the same namespace
        $this->createFile(
            'Service1.php',
            <<<'PHP'
<?php
namespace App\Service;

class UserService
{
    public function find(): void {}
}
PHP
        );

        $this->createFile(
            'Service2.php',
            <<<'PHP'
<?php
namespace App\Service;

class OrderService
{
    public function create(): void {}
    public function update(): void {}
}

interface OrderRepositoryInterface {}
PHP
        );

        $analyzer = $this->createAnalyzer([]);
        $result = $analyzer->analyze($this->fixturesDir);

        self::assertSame(2, $result->filesAnalyzed);

        // Check namespace-level aggregation
        $nsMetrics = $result->metrics->get(SymbolPath::forNamespace('App\Service'));

        // classCount.sum should be 2 (UserService + OrderService, interface doesn't count as class)
        self::assertSame(2, (int) $nsMetrics->get('classCount.sum'));

        // interfaceCount.sum should be 1
        self::assertSame(1, (int) $nsMetrics->get('interfaceCount.sum'));

        // loc.sum should be sum of both files' LOC
        self::assertNotNull($nsMetrics->get('loc.sum'));
        self::assertGreaterThan(0, (int) $nsMetrics->get('loc.sum'));
    }

    #[Test]
    public function itAggregatesCcnMetricsToNamespaceAndProjectLevel(): void
    {
        // App\Service namespace with 2 classes
        $this->createFile(
            'UserService.php',
            <<<'PHP'
<?php
namespace App\Service;

class UserService
{
    public function find(bool $flag): int
    {
        if ($flag) {       // CCN = 2
            return 1;
        }
        return 0;
    }

    public function save(int $x): int
    {
        if ($x > 0) {      // CCN = 3
            return 1;
        }
        if ($x < 0) {
            return -1;
        }
        return 0;
    }
}
PHP
        );

        $this->createFile(
            'OrderService.php',
            <<<'PHP'
<?php
namespace App\Service;

class OrderService
{
    public function process(array $items): bool
    {
        if ($items === []) {    // CCN = 2
            return false;
        }
        return true;
    }
}
PHP
        );

        // App\Repository namespace with 1 class
        mkdir($this->fixturesDir . '/repo', 0755, true);
        $this->createFile(
            'repo/UserRepository.php',
            <<<'PHP'
<?php
namespace App\Repository;

class UserRepository
{
    public function findAll(): array  // CCN = 1
    {
        return [];
    }
}
PHP
        );

        $analyzer = $this->createAnalyzer([]);
        $result = $analyzer->analyze($this->fixturesDir);

        self::assertSame(3, $result->filesAnalyzed);

        // Check class-level aggregation for UserService
        $userServiceMetrics = $result->metrics->get(
            SymbolPath::forClass('App\Service', 'UserService'),
        );
        // CCN: method find=2, save=3 => sum=5, max=3, avg=2.5
        self::assertSame(5, (int) $userServiceMetrics->get('ccn.sum'));
        self::assertSame(3, (int) $userServiceMetrics->get('ccn.max'));
        self::assertEquals(2.5, $userServiceMetrics->get('ccn.avg'));
        self::assertSame(2, $userServiceMetrics->get('symbolMethodCount'));

        // Check class-level aggregation for OrderService
        $orderServiceMetrics = $result->metrics->get(
            SymbolPath::forClass('App\Service', 'OrderService'),
        );
        self::assertSame(2, (int) $orderServiceMetrics->get('ccn.sum'));
        self::assertSame(2, (int) $orderServiceMetrics->get('ccn.max'));
        self::assertSame(1, $orderServiceMetrics->get('symbolMethodCount'));

        // Check namespace-level aggregation for App\Service
        // Should sum class ccn.sum values: 5 + 2 = 7
        $nsServiceMetrics = $result->metrics->get(SymbolPath::forNamespace('App\Service'));

        self::assertSame(7, (int) $nsServiceMetrics->get('ccn.sum'));
        self::assertSame(5, (int) $nsServiceMetrics->get('ccn.max')); // max of class sums
        self::assertSame(3, $nsServiceMetrics->get('symbolMethodCount')); // 2 + 1
        self::assertSame(2, (int) $nsServiceMetrics->get('classCount.sum'));

        // Check namespace-level for App\Repository
        $nsRepoMetrics = $result->metrics->get(SymbolPath::forNamespace('App\Repository'));
        self::assertSame(1, (int) $nsRepoMetrics->get('ccn.sum'));
        self::assertSame(1, $nsRepoMetrics->get('symbolMethodCount'));
        self::assertSame(1, (int) $nsRepoMetrics->get('classCount.sum'));

        // Check project-level aggregation (empty namespace = project)
        // Uses FLAT aggregation from classes, not hierarchical from namespaces
        // ccn.sum = 5 + 2 + 1 = 8 (sum of all class ccn.sum)
        // ccn.max = max(5, 2, 1) = 5 (max of class ccn.sum, NOT namespace ccn.sum)
        $projectMetrics = $result->metrics->get(SymbolPath::forNamespace(''));
        self::assertSame(8, (int) $projectMetrics->get('ccn.sum'));
        self::assertSame(5, (int) $projectMetrics->get('ccn.max')); // max of class ccn.sum
        self::assertSame(4, $projectMetrics->get('symbolMethodCount')); // 3 + 1
    }

    /**
     * @param list<RuleInterface> $rules
     */
    private function createAnalyzer(array $rules): Analyzer
    {
        $configurationProvider = new ConfigurationHolder();
        $configurationProvider->setConfiguration(new AnalysisConfiguration());
        $configurationProvider->setRuleOptions([]);

        $ruleExecutor = new RuleExecutor($rules, $configurationProvider);

        return new Analyzer(
            fileDiscovery: new FinderFileDiscovery(),
            fileParser: new PhpFileParser(),
            compositeCollector: new CompositeCollector([
                new CyclomaticComplexityCollector(),
                new ClassCountCollector(),
                new LocCollector(),
            ]),
            ruleExecutor: $ruleExecutor,
            configurationProvider: $configurationProvider,
        );
    }

    private function createFile(string $path, string $content): void
    {
        $fullPath = $this->fixturesDir . '/' . $path;
        $dir = \dirname($fullPath);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($fullPath, $content);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
