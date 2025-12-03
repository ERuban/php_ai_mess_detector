<?php

declare(strict_types=1);

namespace AiMessDetector\Tests\Unit\Core\Violation;

use AiMessDetector\Core\Violation\SymbolPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SymbolPath::class)]
final class SymbolPathTest extends TestCase
{
    #[DataProvider('canonicalDataProvider')]
    public function testToCanonical(SymbolPath $symbolPath, string $expected): void
    {
        self::assertSame($expected, $symbolPath->toCanonical());
    }

    /**
     * @return iterable<string, array{SymbolPath, string}>
     */
    public static function canonicalDataProvider(): iterable
    {
        yield 'method with namespace' => [
            SymbolPath::forMethod('App\Service', 'UserService', 'calculateTotal'),
            'App\Service\UserService::calculateTotal',
        ];

        yield 'method without namespace' => [
            SymbolPath::forMethod('', 'UserService', 'calculate'),
            'UserService::calculate',
        ];

        yield 'class with namespace' => [
            SymbolPath::forClass('App\Service', 'UserService'),
            'App\Service\UserService',
        ];

        yield 'class without namespace' => [
            SymbolPath::forClass('', 'UserService'),
            'UserService',
        ];

        yield 'namespace' => [
            SymbolPath::forNamespace('App\Service'),
            'App\Service',
        ];

        yield 'empty namespace' => [
            SymbolPath::forNamespace(''),
            '',
        ];

        yield 'file' => [
            SymbolPath::forFile('src/Service/UserService.php'),
            'file:src/Service/UserService.php',
        ];

        yield 'global function' => [
            SymbolPath::forGlobalFunction('', 'globalFunction'),
            '::globalFunction',
        ];
    }

    public function testForMethodCreatesCorrectSymbolPath(): void
    {
        $symbolPath = SymbolPath::forMethod('App\Service', 'UserService', 'calculate');

        self::assertSame('App\Service', $symbolPath->namespace);
        self::assertSame('UserService', $symbolPath->type);
        self::assertSame('calculate', $symbolPath->member);
    }

    public function testForClassCreatesCorrectSymbolPath(): void
    {
        $symbolPath = SymbolPath::forClass('App\Service', 'UserService');

        self::assertSame('App\Service', $symbolPath->namespace);
        self::assertSame('UserService', $symbolPath->type);
        self::assertNull($symbolPath->member);
    }

    public function testForNamespaceCreatesCorrectSymbolPath(): void
    {
        $symbolPath = SymbolPath::forNamespace('App\Service');

        self::assertSame('App\Service', $symbolPath->namespace);
        self::assertNull($symbolPath->type);
        self::assertNull($symbolPath->member);
    }

    public function testForFileCreatesCorrectSymbolPath(): void
    {
        $symbolPath = SymbolPath::forFile('src/test.php');

        self::assertNull($symbolPath->namespace);
        self::assertNull($symbolPath->type);
        self::assertNull($symbolPath->member);
    }

    public function testForGlobalFunctionCreatesCorrectSymbolPath(): void
    {
        $symbolPath = SymbolPath::forGlobalFunction('', 'myFunction');

        self::assertNull($symbolPath->namespace);
        self::assertNull($symbolPath->type);
        self::assertSame('myFunction', $symbolPath->member);
    }
}
