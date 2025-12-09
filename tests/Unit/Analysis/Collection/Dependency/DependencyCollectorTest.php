<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Analysis\Collection\Dependency;

use AiMessDetector\Analysis\Collection\Dependency\DependencyCollector;
use AiMessDetector\Core\Dependency\DependencyType;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SplFileInfo;

#[CoversClass(DependencyCollector::class)]
final class DependencyCollectorTest extends TestCase
{
    private DependencyCollector $collector;

    protected function setUp(): void
    {
        $this->collector = new DependencyCollector();
    }

    #[Test]
    public function collectFromFile_collectsDependencies(): void
    {
        $code = <<<'PHP'
<?php
namespace App\Service;

use App\Repository\UserRepository;
use App\Entity\User;

class UserService {
    public function __construct(private UserRepository $repo) {}

    public function create(): User {
        return new User();
    }
}
PHP;
        $this->collectFromCode($code, '/app/Service/UserService.php');

        $deps = $this->collector->getAllDependencies();

        self::assertCount(3, $deps);

        // Property type
        self::assertSame('App\\Service\\UserService', $deps[0]->sourceClass);
        self::assertSame('App\\Repository\\UserRepository', $deps[0]->targetClass);

        // Return type
        self::assertSame('App\\Entity\\User', $deps[1]->targetClass);
        self::assertSame(DependencyType::TypeHint, $deps[1]->type);

        // new
        self::assertSame('App\\Entity\\User', $deps[2]->targetClass);
        self::assertSame(DependencyType::New_, $deps[2]->type);
    }

    #[Test]
    public function collectFromFile_accumulatesAcrossFiles(): void
    {
        $code1 = <<<'PHP'
<?php
namespace App;

use Vendor\ClassA;

class Foo extends ClassA {}
PHP;

        $code2 = <<<'PHP'
<?php
namespace App;

use Vendor\ClassB;

class Bar extends ClassB {}
PHP;

        $this->collectFromCode($code1, '/app/Foo.php');
        $this->collectFromCode($code2, '/app/Bar.php');

        $deps = $this->collector->getAllDependencies();

        self::assertCount(2, $deps);
        self::assertSame('App\\Foo', $deps[0]->sourceClass);
        self::assertSame('Vendor\\ClassA', $deps[0]->targetClass);
        self::assertSame('App\\Bar', $deps[1]->sourceClass);
        self::assertSame('Vendor\\ClassB', $deps[1]->targetClass);
    }

    #[Test]
    public function reset_clearsDependencies(): void
    {
        $code = <<<'PHP'
<?php
namespace App;

use Vendor\ClassA;

class Foo extends ClassA {}
PHP;

        $this->collectFromCode($code, '/app/Foo.php');
        self::assertCount(1, $this->collector->getAllDependencies());

        $this->collector->reset();

        self::assertCount(0, $this->collector->getAllDependencies());
    }

    #[Test]
    public function collectFromFile_capturesFileLocation(): void
    {
        $code = <<<'PHP'
<?php
namespace App;

use Vendor\ClassA;

class Foo extends ClassA {}
PHP;

        $this->collectFromCode($code, '/project/src/Foo.php');

        $deps = $this->collector->getAllDependencies();

        self::assertCount(1, $deps);
        self::assertSame('/project/src/Foo.php', $deps[0]->location->file);
    }

    #[Test]
    public function collectFromFile_handlesComplexDependencies(): void
    {
        $code = <<<'PHP'
<?php
namespace App;

use Vendor\BaseClass;
use Vendor\InterfaceA;
use Vendor\InterfaceB;
use Vendor\TraitA;
use Vendor\Service;
use Vendor\Exception;
use Vendor\Logger;

class MyClass extends BaseClass implements InterfaceA, InterfaceB {
    use TraitA;

    private Logger $logger;

    public function process(Service $service): void {
        try {
            $result = Service::process();
        } catch (Exception $e) {
        }
    }
}
PHP;

        $this->collectFromCode($code, '/app/MyClass.php');

        $deps = $this->collector->getAllDependencies();
        $types = array_map(fn($d) => $d->type, $deps);
        $targets = array_map(fn($d) => $d->targetClass, $deps);

        // Extends
        self::assertContains(DependencyType::Extends, $types);
        self::assertContains('Vendor\\BaseClass', $targets);

        // Implements (2)
        $implementsCount = \count(array_filter($types, fn($t) => $t === DependencyType::Implements));
        self::assertSame(2, $implementsCount);

        // Trait use
        self::assertContains(DependencyType::TraitUse, $types);

        // Property type
        self::assertContains(DependencyType::PropertyType, $types);

        // Type hint (Service parameter)
        self::assertContains(DependencyType::TypeHint, $types);

        // Static call
        self::assertContains(DependencyType::StaticCall, $types);

        // Catch
        self::assertContains(DependencyType::Catch_, $types);
    }

    private function collectFromCode(string $code, string $path): void
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $ast = $parser->parse($code);

        if ($ast !== null) {
            $this->collector->collectFromFile(new SplFileInfo($path), $ast);
        }
    }
}
