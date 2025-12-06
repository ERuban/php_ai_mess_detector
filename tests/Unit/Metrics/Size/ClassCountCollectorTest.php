<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Metrics\Size;

use AiMessDetector\Core\Metric\AggregationStrategy;
use AiMessDetector\Core\Metric\SymbolLevel;
use AiMessDetector\Metrics\Size\ClassCountCollector;
use AiMessDetector\Metrics\Size\ClassCountVisitor;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SplFileInfo;

#[CoversClass(ClassCountCollector::class)]
#[CoversClass(ClassCountVisitor::class)]
final class ClassCountCollectorTest extends TestCase
{
    private ClassCountCollector $collector;
    private string $testFilePath;

    protected function setUp(): void
    {
        $this->collector = new ClassCountCollector();
        $this->testFilePath = '/test/file.php';
    }

    public function testGetName(): void
    {
        self::assertSame('class-count', $this->collector->getName());
    }

    public function testProvides(): void
    {
        self::assertSame(
            ['classCount', 'interfaceCount', 'traitCount', 'enumCount'],
            $this->collector->provides(),
        );
    }

    public function testEmptyFile(): void
    {
        $code = '<?php';

        $metrics = $this->collectMetrics($code);

        self::assertSame(0, $metrics->get('classCount:' . $this->testFilePath));
        self::assertSame(0, $metrics->get('interfaceCount:' . $this->testFilePath));
        self::assertSame(0, $metrics->get('traitCount:' . $this->testFilePath));
        self::assertSame(0, $metrics->get('enumCount:' . $this->testFilePath));
    }

    public function testSingleClass(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

class UserService
{
    public function getUser(): void {}
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(1, $metrics->get('classCount:' . $this->testFilePath));
        self::assertSame(0, $metrics->get('interfaceCount:' . $this->testFilePath));
        self::assertSame(0, $metrics->get('traitCount:' . $this->testFilePath));
        self::assertSame(0, $metrics->get('enumCount:' . $this->testFilePath));
    }

    public function testMultipleClasses(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

class FirstClass {}
class SecondClass {}
class ThirdClass {}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(3, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testInterface(): void
    {
        $code = <<<'PHP'
<?php

namespace App\Contracts;

interface UserRepositoryInterface
{
    public function find(int $id): ?object;
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(0, $metrics->get('classCount:' . $this->testFilePath));
        self::assertSame(1, $metrics->get('interfaceCount:' . $this->testFilePath));
    }

    public function testMultipleInterfaces(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

interface Readable {}
interface Writable {}
interface Closable {}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(3, $metrics->get('interfaceCount:' . $this->testFilePath));
    }

    public function testTrait(): void
    {
        $code = <<<'PHP'
<?php

namespace App\Traits;

trait LoggableTrait
{
    public function log(string $message): void
    {
        echo $message;
    }
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(0, $metrics->get('classCount:' . $this->testFilePath));
        self::assertSame(1, $metrics->get('traitCount:' . $this->testFilePath));
    }

    public function testMultipleTraits(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

trait FirstTrait {}
trait SecondTrait {}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(2, $metrics->get('traitCount:' . $this->testFilePath));
    }

    public function testEnum(): void
    {
        $code = <<<'PHP'
<?php

namespace App\Enums;

enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(0, $metrics->get('classCount:' . $this->testFilePath));
        self::assertSame(1, $metrics->get('enumCount:' . $this->testFilePath));
    }

    public function testMultipleEnums(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

enum Color { case Red; case Green; }
enum Size { case Small; case Large; }
enum Status { case Active; }
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(3, $metrics->get('enumCount:' . $this->testFilePath));
    }

    public function testMixedTypes(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

class Service {}
interface Contract {}
trait Helper {}
enum Status { case Active; }

class AnotherService {}
interface AnotherContract {}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(2, $metrics->get('classCount:' . $this->testFilePath));
        self::assertSame(2, $metrics->get('interfaceCount:' . $this->testFilePath));
        self::assertSame(1, $metrics->get('traitCount:' . $this->testFilePath));
        self::assertSame(1, $metrics->get('enumCount:' . $this->testFilePath));
    }

    public function testAnonymousClassIsIgnored(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

class Factory
{
    public function create(): object
    {
        return new class {
            public function doSomething(): void {}
        };
    }
}
PHP;

        $metrics = $this->collectMetrics($code);

        // Only the named class is counted, anonymous class is ignored
        self::assertSame(1, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testMultipleAnonymousClassesIgnored(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

class Container
{
    public function getServices(): array
    {
        return [
            new class implements \Stringable {
                public function __toString(): string { return 'a'; }
            },
            new class implements \Stringable {
                public function __toString(): string { return 'b'; }
            },
            new class implements \Stringable {
                public function __toString(): string { return 'c'; }
            },
        ];
    }
}
PHP;

        $metrics = $this->collectMetrics($code);

        // Only the named class Container is counted
        self::assertSame(1, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testNestedNamedClassInAnonymousClass(): void
    {
        // This is a rare edge case in PHP
        $code = <<<'PHP'
<?php

namespace App;

class Outer
{
    public function create(): object
    {
        return new class {
            // Anonymous classes cannot contain nested named classes in PHP
        };
    }
}

class AnotherOuter {}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(2, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testReset(): void
    {
        $code1 = <<<'PHP'
<?php

class A {}
class B {}
PHP;

        $code2 = <<<'PHP'
<?php

class C {}
PHP;

        // Collect first file
        $this->collectMetrics($code1);

        // Reset collector
        $this->collector->reset();

        // Collect second file
        $metrics = $this->collectMetrics($code2);

        // Should only reflect second file
        self::assertSame(1, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testAbstractClass(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

abstract class AbstractService
{
    abstract public function execute(): void;
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(1, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testFinalClass(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

final class FinalService
{
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(1, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testReadonlyClass(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

readonly class ValueObject
{
    public function __construct(
        public string $value,
    ) {}
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(1, $metrics->get('classCount:' . $this->testFilePath));
    }

    public function testBackedEnum(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

enum Priority: int
{
    case Low = 1;
    case Medium = 2;
    case High = 3;
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(1, $metrics->get('enumCount:' . $this->testFilePath));
    }

    public function testUnitEnum(): void
    {
        $code = <<<'PHP'
<?php

namespace App;

enum Direction
{
    case North;
    case South;
    case East;
    case West;
}
PHP;

        $metrics = $this->collectMetrics($code);

        self::assertSame(1, $metrics->get('enumCount:' . $this->testFilePath));
    }

    public function testGetMetricDefinitions(): void
    {
        $definitions = $this->collector->getMetricDefinitions();

        self::assertCount(4, $definitions);

        $metricNames = array_map(fn($d) => $d->name, $definitions);
        self::assertContains('classCount', $metricNames);
        self::assertContains('interfaceCount', $metricNames);
        self::assertContains('traitCount', $metricNames);
        self::assertContains('enumCount', $metricNames);

        foreach ($definitions as $definition) {
            self::assertSame(SymbolLevel::File, $definition->collectedAt);

            // Check Namespace_ level aggregations - only Sum
            $namespaceStrategies = $definition->getStrategiesForLevel(SymbolLevel::Namespace_);
            self::assertCount(1, $namespaceStrategies);
            self::assertContains(AggregationStrategy::Sum, $namespaceStrategies);

            // Check Project level aggregations - only Sum
            $projectStrategies = $definition->getStrategiesForLevel(SymbolLevel::Project);
            self::assertCount(1, $projectStrategies);
            self::assertContains(AggregationStrategy::Sum, $projectStrategies);

            // Should not have Class_ level aggregations
            self::assertEmpty($definition->getStrategiesForLevel(SymbolLevel::Class_));
        }
    }

    private function collectMetrics(string $code): \AiMessDetector\Core\Metric\MetricBag
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $ast = $parser->parse($code) ?? [];

        $traverser = new NodeTraverser();
        $traverser->addVisitor($this->collector->getVisitor());
        $traverser->traverse($ast);

        // Create a mock file info with our test path
        $file = new class ($this->testFilePath) extends SplFileInfo {
            public function __construct(private readonly string $path)
            {
                parent::__construct($path);
            }

            public function getPathname(): string
            {
                return $this->path;
            }
        };

        return $this->collector->collect($file, $ast);
    }
}
