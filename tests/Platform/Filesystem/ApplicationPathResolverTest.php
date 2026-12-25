<?php

declare(strict_types=1);

namespace App\Tests\Platform\Filesystem;

use App\Platform\Filesystem\ApplicationPathResolver;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApplicationPathResolverTest extends TestCase
{
    private ApplicationPathResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new ApplicationPathResolver('/application/root');
    }

    public function testResolvesRelativeUnixPath(): void
    {
        self::assertSame('/application/root/var/data/sites.json', $this->resolver->resolve('var/data/sites.json'));
    }

    public function testResolvesRelativeWindowsPathOnCurrentPlatform(): void
    {
        self::assertSame('/application/root' . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sites.json', $this->resolver->resolve('var\\data\\sites.json'));
    }

    public function testNormalizesCurrentDirectorySegments(): void
    {
        self::assertSame('/application/root/var/data', $this->resolver->resolve('./var/./data'));
    }

    #[DataProvider('absolutePaths')]
    public function testPreservesAbsolutePaths(string $path): void
    {
        self::assertSame($path, $this->resolver->resolve($path));
    }

    public static function absolutePaths(): iterable
    {
        yield 'Unix' => ['/var/lib/example'];
        yield 'Windows' => ['C:\\Apps\\Example'];
        yield 'Windows slash' => ['D:/Apps/Example'];
        yield 'UNC' => ['\\\\server\\share\\example'];
    }

    #[DataProvider('invalidPaths')]
    public function testRejectsInvalidPaths(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->resolver->resolve($path);
    }

    public static function invalidPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'parent Unix' => ['../outside'];
        yield 'parent Windows' => ['var\\..\\outside'];
        yield 'drive relative' => ['C:relative'];
        yield 'root relative Windows' => ['\\relative'];
        yield 'null byte' => ["var\0data"];
    }
}
