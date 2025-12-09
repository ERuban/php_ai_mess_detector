<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Integration\Metrics;

use AiMessDetector\Analysis\Analyzer;
use AiMessDetector\Analysis\Collection\Metric\CompositeCollector;
use AiMessDetector\Analysis\Discovery\FinderFileDiscovery;
use AiMessDetector\Analysis\RuleExecution\RuleExecutor;
use AiMessDetector\Configuration\AnalysisConfiguration;
use AiMessDetector\Configuration\ConfigurationHolder;
use AiMessDetector\Core\Violation\SymbolPath;
use AiMessDetector\Infrastructure\Ast\PhpFileParser;
use AiMessDetector\Metrics\Complexity\CyclomaticComplexityCollector;
use AiMessDetector\Metrics\Halstead\HalsteadCollector;
use AiMessDetector\Metrics\Maintainability\MaintainabilityIndexCollector;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\LocCollector;
use AiMessDetector\Metrics\Structure\InheritanceDepthCollector;
use AiMessDetector\Metrics\Structure\LcomCollector;
use AiMessDetector\Metrics\Structure\MethodCountCollector;
use AiMessDetector\Rules\Maintainability\MaintainabilityRule;
use AiMessDetector\Rules\Structure\InheritanceOptions;
use AiMessDetector\Rules\Structure\InheritanceRule;
use AiMessDetector\Rules\Structure\LcomOptions;
use AiMessDetector\Rules\Structure\LcomRule;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * E2E tests for quality metrics (PLAN-001).
 *
 * Tests the full pipeline: collection → aggregation → rule analysis.
 */
#[CoversClass(MethodCountCollector::class)]
#[CoversClass(LcomCollector::class)]
#[CoversClass(InheritanceDepthCollector::class)]
#[CoversClass(MaintainabilityIndexCollector::class)]
#[CoversClass(MaintainabilityRule::class)]
#[CoversClass(LcomRule::class)]
#[CoversClass(InheritanceRule::class)]
final class QualityMetricsE2ETest extends TestCase
{
    private string $fixturesDir;

    protected function setUp(): void
    {
        $this->fixturesDir = sys_get_temp_dir() . '/aimd-quality-metrics-test-' . uniqid();
        mkdir($this->fixturesDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->fixturesDir);
    }

    #[Test]
    public function itCollectsMethodCountMetrics(): void
    {
        $this->createFile(
            'Service.php',
            <<<'PHP'
<?php
namespace App\Service;

class UserService
{
    private $data;

    public function getName(): string { return ''; }
    public function setName(string $name): void {}
    public function isActive(): bool { return true; }

    public function process(): void {}
    protected function validate(): bool { return true; }
    private function doSomething(): void {}
}
PHP
        );

        $result = $this->analyze();

        $classMetrics = $result->metrics->get(
            SymbolPath::forClass('App\Service', 'UserService'),
        );

        // Total methods: 6
        self::assertSame(6, $classMetrics->get('methodCountTotal'));

        // Getters: getName, isActive = 2
        self::assertSame(2, $classMetrics->get('getterCount'));

        // Setters: setName = 1
        self::assertSame(1, $classMetrics->get('setterCount'));

        // Methods excluding getters/setters: process, validate, doSomething = 3
        self::assertSame(3, $classMetrics->get('methodCount'));

        // By visibility (excluding getters/setters):
        self::assertSame(1, $classMetrics->get('methodCountPublic'));
        self::assertSame(1, $classMetrics->get('methodCountProtected'));
        self::assertSame(1, $classMetrics->get('methodCountPrivate'));
    }

    #[Test]
    public function itCollectsLcomMetrics(): void
    {
        // Perfectly cohesive class - all methods share $data
        $this->createFile(
            'Cohesive.php',
            <<<'PHP'
<?php
namespace App;

class CohesiveClass
{
    private $data;

    public function setData($value): void { $this->data = $value; }
    public function getData() { return $this->data; }
    public function processData() { return strtoupper($this->data); }
}
PHP
        );

        // Non-cohesive class - two independent groups
        $this->createFile(
            'NonCohesive.php',
            <<<'PHP'
<?php
namespace App;

class NonCohesiveClass
{
    private $db;
    private $cache;

    public function findInDb() { return $this->db; }
    public function saveToDb() { $this->db = 1; }

    public function getFromCache() { return $this->cache; }
    public function setCache() { $this->cache = 1; }
}
PHP
        );

        $result = $this->analyze();

        // Cohesive class: LCOM = 1
        $cohesiveMetrics = $result->metrics->get(
            SymbolPath::forClass('App', 'CohesiveClass'),
        );
        self::assertSame(1, $cohesiveMetrics->get('lcom'));

        // Non-cohesive class: LCOM = 2 (two groups)
        $nonCohesiveMetrics = $result->metrics->get(
            SymbolPath::forClass('App', 'NonCohesiveClass'),
        );
        self::assertSame(2, $nonCohesiveMetrics->get('lcom'));
    }

    #[Test]
    public function itCollectsInheritanceDepthMetrics(): void
    {
        $this->createFile(
            'Hierarchy.php',
            <<<'PHP'
<?php
namespace App;

class Base {}
class Level1 extends Base {}
class Level2 extends Level1 {}
class Level3 extends Level2 {}
PHP
        );

        $result = $this->analyze();

        // DIT values
        self::assertSame(0, $result->metrics->get(SymbolPath::forClass('App', 'Base'))->get('dit'));
        self::assertSame(1, $result->metrics->get(SymbolPath::forClass('App', 'Level1'))->get('dit'));
        self::assertSame(2, $result->metrics->get(SymbolPath::forClass('App', 'Level2'))->get('dit'));
        self::assertSame(3, $result->metrics->get(SymbolPath::forClass('App', 'Level3'))->get('dit'));
    }

    #[Test]
    public function itCollectsMaintainabilityIndex(): void
    {
        // Simple method - should have high MI
        $this->createFile(
            'Simple.php',
            <<<'PHP'
<?php
namespace App;

class Simple
{
    public function getValue(): int
    {
        return 42;
    }
}
PHP
        );

        // Complex method - should have lower MI
        $this->createFile(
            'Complex.php',
            <<<'PHP'
<?php
namespace App;

class Complex
{
    public function process(array $items, bool $validate): array
    {
        $result = [];
        foreach ($items as $key => $item) {
            if ($validate && $this->isValid($item)) {
                $value = $item['value'] ?? 0;
                if ($value > 50) {
                    $result[$key] = 'high';
                } elseif ($value > 25) {
                    $result[$key] = 'medium';
                } else {
                    $result[$key] = 'low';
                }
            }
        }
        return $result;
    }

    private function isValid($item): bool
    {
        return isset($item['value']) && $item['value'] >= 0;
    }
}
PHP
        );

        $result = $this->analyze();

        // Simple method should have high MI (> 85)
        $simpleMetrics = $result->metrics->get(
            SymbolPath::forMethod('App', 'Simple', 'getValue'),
        );
        $simpleMi = $simpleMetrics->get('mi');
        self::assertNotNull($simpleMi);
        self::assertGreaterThan(85, $simpleMi, 'Simple method should have MI > 85');

        // Complex method should have lower MI
        $complexMetrics = $result->metrics->get(
            SymbolPath::forMethod('App', 'Complex', 'process'),
        );
        $complexMi = $complexMetrics->get('mi');
        self::assertNotNull($complexMi);
        self::assertLessThan($simpleMi, $complexMi, 'Complex method should have lower MI than simple');
    }

    #[Test]
    public function itGeneratesLcomViolations(): void
    {
        // God class with high LCOM
        $this->createFile(
            'GodClass.php',
            <<<'PHP'
<?php
namespace App;

class GodClass
{
    private $db;
    private $cache;
    private $logger;
    private $mailer;

    public function findUser() { return $this->db; }
    public function saveUser() { $this->db = 1; }

    public function cacheGet() { return $this->cache; }
    public function cacheSet() { $this->cache = 1; }

    public function log() { $this->logger = 1; }

    public function sendEmail() { $this->mailer = 1; }
}
PHP
        );

        $result = $this->analyzeWithRules([
            new LcomRule(new LcomOptions(
                enabled: true,
                warning: 2,
                error: 4,
            )),
        ]);

        // Should have LCOM violation (LCOM = 4)
        self::assertCount(1, $result->violations);
        self::assertSame('lcom', $result->violations[0]->ruleName);
        self::assertTrue($result->hasErrors());
    }

    #[Test]
    public function itGeneratesInheritanceViolations(): void
    {
        // Deep hierarchy
        $this->createFile(
            'DeepHierarchy.php',
            <<<'PHP'
<?php
namespace App;

class A {}
class B extends A {}
class C extends B {}
class D extends C {}
class E extends D {}
class F extends E {}
class G extends F {}
PHP
        );

        $result = $this->analyzeWithRules([
            new InheritanceRule(new InheritanceOptions(
                enabled: true,
                warning: 3,
                error: 5,
            )),
        ]);

        // Classes D, E, F, G should have violations
        // D (DIT=3) - warning
        // E (DIT=4) - warning
        // F (DIT=5) - error
        // G (DIT=6) - error
        self::assertCount(4, $result->violations);
        self::assertTrue($result->hasErrors());
        self::assertTrue($result->hasWarnings());
    }

    #[Test]
    public function itAggregatesQualityMetricsToNamespace(): void
    {
        $this->createFile(
            'Service1.php',
            <<<'PHP'
<?php
namespace App\Service;

class Service1
{
    private $data;
    public function a() { $this->data; }
    public function b() { $this->data; }
}
PHP
        );

        $this->createFile(
            'Service2.php',
            <<<'PHP'
<?php
namespace App\Service;

class Service2
{
    private $x;
    private $y;
    public function methodX() { return $this->x; }
    public function methodY() { return $this->y; }
}
PHP
        );

        $result = $this->analyze();

        $nsMetrics = $result->metrics->get(SymbolPath::forNamespace('App\Service'));

        // methodCount aggregation
        // Service1: 2 methods, Service2: 2 methods
        self::assertSame(4, (int) $nsMetrics->get('methodCount.sum'));
        self::assertSame(2, (int) $nsMetrics->get('methodCount.max'));

        // LCOM aggregation
        // Service1: LCOM=1, Service2: LCOM=2
        self::assertSame(2, (int) $nsMetrics->get('lcom.max'));
    }

    private function analyze(): \AiMessDetector\Analysis\Pipeline\AnalysisResult
    {
        return $this->analyzeWithRules([]);
    }

    /**
     * @param list<\AiMessDetector\Core\Rule\RuleInterface> $rules
     */
    private function analyzeWithRules(array $rules): \AiMessDetector\Analysis\Pipeline\AnalysisResult
    {
        $configurationProvider = new ConfigurationHolder();
        $configurationProvider->setConfiguration(new AnalysisConfiguration());
        $configurationProvider->setRuleOptions([]);

        $ruleExecutor = new RuleExecutor($rules, $configurationProvider);

        $baseCollectors = [
            new CyclomaticComplexityCollector(),
            new ClassCountCollector(),
            new LocCollector(),
            new HalsteadCollector(),
            new MethodCountCollector(),
            new LcomCollector(),
            new InheritanceDepthCollector(),
        ];

        $derivedCollectors = [
            new MaintainabilityIndexCollector(),
        ];

        $analyzer = new Analyzer(
            fileDiscovery: new FinderFileDiscovery(),
            fileParser: new PhpFileParser(),
            compositeCollector: new CompositeCollector($baseCollectors, $derivedCollectors),
            ruleExecutor: $ruleExecutor,
            configurationProvider: $configurationProvider,
        );

        return $analyzer->analyze($this->fixturesDir);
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
