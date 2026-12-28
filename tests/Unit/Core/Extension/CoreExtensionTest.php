<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Extension;

use KaririCode\Template\Core\Extension\CoreExtension;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoreExtension::class)]
final class CoreExtensionTest extends TestCase
{
    private static function filter(string $name, mixed ...$args): mixed
    {
        return (new CoreExtension())->filters[$name](...$args);
    }

    /** @return iterable<string, array{0: string, 1: list<mixed>, 2: mixed}> */
    public static function filters(): iterable
    {
        yield 'upper mb'         => ['upper', ['ação'], 'AÇÃO'];
        yield 'title mb'         => ['title', ['olá mundo'], 'Olá Mundo'];
        yield 'capitalize'       => ['capitalize', ['éCOLE'], 'École'];
        yield 'truncate words'   => ['truncate', ['the quick brown fox', 12], 'the quick…'];
        yield 'truncate short'   => ['truncate', ['short', 10], 'short'];
        yield 'kebab'            => ['kebab', ['helloWorld Foo'], 'hello-world-foo'];
        yield 'snake'            => ['snake', ['Hello World'], 'hello_world'];
        yield 'camel'            => ['camel', ['hello_world'], 'helloWorld'];
        yield 'pascal'           => ['pascal', ['hello-world'], 'HelloWorld'];
        yield 'length string mb' => ['length', ['ação'], 4];
        yield 'length array'     => ['length', [[1, 2]], 2];
        yield 'first/last'       => ['last', [[1, 2, 3]], 3];
        yield 'join'             => ['join', [[1, 2], '-'], '1-2'];
        yield 'reverse string'   => ['reverse', ['ação'], 'oãça'];
        yield 'default empty'    => ['default', ['', 'd'], 'd'];
        yield 'default zero'     => ['default', [0, 'd'], 0];
        yield 'number_format'    => ['number_format', [1234.5, 2, ',', '.'], '1.234,50'];
        yield 'json'             => ['json', [['a' => 'ç']], '{"a":"ç"}'];
        yield 'batch'            => ['batch', [[1, 2, 3], 2], [[1, 2], [3]]];
        yield 'date'             => ['date', ['2026-09-29', 'd/m/Y'], '29/09/2026'];
    }

    /** @param list<mixed> $args */
    #[Test]
    #[DataProvider('filters')]
    public function filtersBehave(string $name, array $args, mixed $expected): void
    {
        self::assertSame($expected, self::filter($name, ...$args));
    }

    /** @return iterable<string, array{0: string}> */
    public static function stringFilters(): iterable
    {
        foreach (['upper', 'lower', 'title', 'capitalize', 'trim', 'ucfirst', 'lcfirst', 'striptags', 'truncate',
            'kebab', 'snake', 'camel', 'pascal', 'url_encode', 'date', 'join', 'length'] as $name) {
            yield $name => [$name];
        }
    }

    #[Test]
    #[DataProvider('stringFilters')]
    public function filtersTolerateNull(string $name): void
    {
        $result = self::filter($name, null);

        self::assertTrue($result === '' || $result === 0, "{$name}(null) returned " . var_export($result, true));
    }

    #[Test]
    public function markupFiltersReturnSafeStrings(): void
    {
        $nl2br = self::filter('nl2br', "a\n<b>");

        self::assertInstanceOf(SafeString::class, $nl2br);
        self::assertSame("a<br />\n&lt;b&gt;", (string) $nl2br);
        self::assertInstanceOf(SafeString::class, self::filter('raw', '<i>'));
        self::assertInstanceOf(SafeString::class, self::filter('e', '<i>'));
        self::assertSame('&lt;i&gt;', (string) self::filter('escape', '<i>'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function markdownNeverPassesRawHtmlThrough(): void
    {
        $html = (string) self::filter('markdown', "**bold**\n<script>x</script>");

        self::assertStringNotContainsString('<script>', $html);
    }

    #[Test]
    public function functionsAreRegistered(): void
    {
        $functions = (new CoreExtension())->functions;

        self::assertSame([1, 2, 3], $functions['range'](1, 3));
        self::assertSame('b', $functions['cycle'](['a', 'b'], 3));
        self::assertSame(9, $functions['max']([3, 9]));
        self::assertSame(9, $functions['max'](3, 9));
        self::assertNull($functions['max']([]));
        self::assertNull($functions['min']());
        self::assertInstanceOf(SafeString::class, $functions['dump']('x'));
        self::assertArrayNotHasKey('dd', $functions);
        self::assertArrayNotHasKey('trans', (new CoreExtension())->filters);
    }
}
