<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Extension;

use KaririCode\Template\Core\Extension\CoreExtension;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every built-in filter and function on its documented edge: boundaries,
 * defaults, key preservation and the conversions of mixed input.
 */
#[CoversClass(CoreExtension::class)]
final class CoreFiltersTest extends TestCase
{
    private static function filter(string $name, mixed ...$args): mixed
    {
        $result = (new CoreExtension())->filters[$name](...$args);

        return $result instanceof SafeString ? (string) $result : $result;
    }

    /** @return iterable<string, array{0: string, 1: list<mixed>, 2: mixed}> */
    public static function cases(): iterable
    {
        // Strings
        yield 'lower mb'                 => ['lower', ['AÇÃO'], 'ação'];
        yield 'upper of null'            => ['upper', [null], ''];
        yield 'text of true'             => ['upper', [true], '1'];
        yield 'text of false'            => ['upper', [false], ''];
        yield 'text of a number'         => ['upper', [1.5], '1.5'];
        yield 'text of a list'           => ['upper', [['a', ['b', null], true]], 'A, B, , 1'];
        yield 'text of a stringable'     => ['upper', [new SafeString('<b>')], '<B>'];
        yield 'text of another object'   => ['upper', [new \stdClass()], ''];
        yield 'title mb'                 => ['title', ['ação é'], 'Ação É'];
        yield 'trim default set'         => ['trim', ["  x \n"], 'x'];
        yield 'trim given characters'    => ['trim', ['xxaxx', 'x'], 'a'];
        yield 'ucfirst mb'               => ['ucfirst', ['ação'], 'Ação'];
        yield 'lcfirst mb'               => ['lcfirst', ['ÁRVORE'], 'áRVORE'];
        yield 'striptags'                => ['striptags', ['<b>a</b>c'], 'ac'];
        yield 'url_encode'               => ['url_encode', ['a b&c/é'], 'a%20b%26c%2F%C3%A9'];
        yield 'replace pairs'            => ['replace', ['hello world', ['world' => 'there']], 'hello there'];
        yield 'replace casts pairs'      => ['replace', ['a1', [1 => 2]], 'a2'];
        yield 'truncate at the length'   => ['truncate', ['abcde', 5], 'abcde'];
        yield 'truncate without a space' => ['truncate', ['abcdef', 5], 'abcde…'];
        yield 'truncate custom suffix'   => ['truncate', ['the quick brown', 9, '...'], 'the...'];
        yield 'truncate at a word'       => ['truncate', ['abc def', 4], 'abc…'];
        yield 'raw keeps markup'         => ['raw', ['<i>'], '<i>'];

        // Naming conventions
        yield 'camel mb'                 => ['camel', ['olá mundo'], 'oláMundo'];
        yield 'kebab acronym'            => ['kebab', ['XMLHttpRequest'], 'xmlhttp-request'];
        yield 'snake idempotent'         => ['snake', ['already_snake'], 'already_snake'];
        yield 'kebab of broken UTF-8'    => ['kebab', ["caf\xE9 au lait"], ''];
        yield 'pascal of broken UTF-8'   => ['pascal', ["caf\xE9 au lait"], ''];
        yield 'kebab without a word'     => ['kebab', [' - '], ''];

        // Numbers
        yield 'number_format defaults'   => ['number_format', [1234.5], '1,235'];
        yield 'number_format decimals'   => ['number_format', [1234.56, 1], '1,234.6'];
        yield 'abs keeps an int'         => ['abs', [-3], 3];
        yield 'abs of a numeric string'  => ['abs', ['-2.5'], 2.5];
        yield 'abs of a non-number'      => ['abs', ['x'], 0.0];
        yield 'round precision'          => ['round', [2.567, 2], 2.57];
        yield 'round half up'            => ['round', ['2.5'], 3.0];
        yield 'round down'               => ['round', [2.4], 2.0];

        // Dates
        yield 'date of null'             => ['date', [null], ''];
        yield 'date of empty'            => ['date', [''], ''];
        yield 'date of a DateTime'       => ['date', [new \DateTimeImmutable('2026-01-02 03:04:05', new \DateTimeZone('UTC')), 'Y-m-d H:i'], '2026-01-02 03:04'];
        yield 'date of a timestamp'      => ['date', [86400, 'Y'], '1970'];
        yield 'date default format'      => ['date', ['2026-09-29'], '2026-09-29'];

        // Size and access
        yield 'length of null'           => ['length', [null], 0];
        yield 'length of an int'         => ['length', [12345], 5];
        yield 'length of a countable'    => ['length', [new \ArrayObject([1, 2, 3])], 3];
        yield 'length of true'           => ['length', [true], 1];
        yield 'first of a string'        => ['first', ['ação'], 'a'];
        yield 'first of a list'          => ['first', [[3, 4]], 3];
        yield 'first of a map'           => ['first', [['x' => 1, 'y' => 2]], 1];
        yield 'first of empty'           => ['first', [[]], null];
        yield 'first of null'            => ['first', [null], null];
        yield 'last of a string'         => ['last', ['ação'], 'o'];
        yield 'last of a map'            => ['last', [['x' => 1, 'y' => 2]], 2];
        yield 'last of empty'            => ['last', [[]], null];
        yield 'keys'                     => ['keys', [['a' => 1, 'b' => 2]], ['a', 'b']];
        yield 'keys of a traversable'    => ['keys', [new \ArrayIterator(['q' => 1])], ['q']];
        yield 'values'                   => ['values', [['a' => 1, 'b' => 2]], [1, 2]];
        yield 'values of a scalar'       => ['values', [7], [7]];

        // Collections
        yield 'sort'                     => ['sort', [[3, 1, 2]], [1, 2, 3]];
        yield 'rsort'                    => ['rsort', [[3, 1, 2]], [3, 2, 1]];
        yield 'unique reindexes'         => ['unique', [[1, 1, 2, 1]], [1, 2]];
        yield 'reverse keeps keys'       => ['reverse', [['a' => 1, 'b' => 2]], ['b' => 2, 'a' => 1]];
        yield 'reverse of an iterator'   => ['reverse', [new \ArrayIterator([1, 2])], [1 => 2, 0 => 1]];
        yield 'merge'                    => ['merge', [[1], [2]], [1, 2]];
        yield 'merge with null'          => ['merge', [null, ['x' => 1]], ['x' => 1]];
        yield 'join default glue'        => ['join', [[1, 2]], '12'];
        yield 'join null items'          => ['join', [[1, null, 'b'], ','], '1,,b'];
        yield 'join of a scalar'         => ['join', ['abc'], 'abc'];
        yield 'join converts values'     => ['join', [[[true, false, ['a', 'b'], new \stdClass(), 1.5]], '|'], '1, , a, b, , 1.5'];
        yield 'split'                    => ['split', ['a,b'], ['a', 'b']];
        yield 'split into characters'    => ['split', ['ação', ''], ['a', 'ç', 'ã', 'o']];
        yield 'split given delimiter'    => ['split', ['a-b-c', '-'], ['a', 'b', 'c']];
        yield 'slice a string'           => ['slice', ['hello', 1, 3], 'ell'];
        yield 'slice a list'             => ['slice', [[1, 2, 3, 4], 1, 2], [2, 3]];
        yield 'slice to the end'         => ['slice', [[1, 2, 3, 4], 1], [2, 3, 4]];
        yield 'slice a map'              => ['slice', [['a' => 1, 'b' => 2, 'c' => 3], 1], ['b' => 2, 'c' => 3]];
        yield 'batch size at least one'  => ['batch', [[1, 2], 0], [[1], [2]]];
        yield 'chunk keeps keys'         => ['chunk', [['a' => 1, 'b' => 2, 'c' => 3], 2], [['a' => 1, 'b' => 2], ['c' => 3]]];

        // Misc
        yield 'default of null'          => ['default', [null, 'd'], 'd'];
        yield 'default of empty array'   => ['default', [[], 'd'], 'd'];
        yield 'default keeps a value'    => ['default', ['x', 'd'], 'x'];
        yield 'default without fallback' => ['default', [null], ''];
        yield 'default keeps false'      => ['default', [false, 'd'], false];
        yield 'json pretty'              => ['json', [['a' => 1], true], "{\n    \"a\": 1\n}"];
        yield 'json unescaped slashes'   => ['json', ['a/b'], '"a/b"'];
        yield 'json list'                => ['json', [[1, 2]], '[1,2]'];
        yield 'json without a number'    => ['json', [['a' => NAN, 'b' => 'c/d']], '{"a":null,"b":"c/d"}'];
    }

    /** @param list<mixed> $args */
    #[Test]
    #[DataProvider('cases')]
    public function filterResult(string $name, array $args, mixed $expected): void
    {
        self::assertSame($expected, self::filter($name, ...$args));
    }

    #[Test]
    public function jsonWritesAStringableAsItsString(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 's';
            }
        };

        self::assertSame('"s"', self::filter('json', $stringable));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function strategies(): iterable
    {
        yield 'html'            => ['html', '&lt;a href=&quot;x&quot;&gt;&amp;&#039;'];
        yield 'html_attr'       => ['html_attr', '&lt;a href=&quot;x&quot;&gt;&amp;&apos;'];
        yield 'upper case name' => ['HTML_ATTR', '&lt;a href=&quot;x&quot;&gt;&amp;&apos;'];
        yield 'js'              => ['js', '"\u003Ca href=\u0022x\u0022\u003E\u0026\u0027"'];
        yield 'css'             => ['css', '\00003Ca\000020href\00003D\000022x\000022\00003E\000026\000027'];
        yield 'url'             => ['url', '%3Ca%20href%3D%22x%22%3E%26%27'];
        yield 'unknown is html' => ['nope', '&lt;a href=&quot;x&quot;&gt;&amp;&#039;'];
    }

    #[Test]
    #[DataProvider('strategies')]
    public function escapeFiltersUseTheNamedStrategy(string $strategy, string $expected): void
    {
        self::assertSame($expected, self::filter('e', '<a href="x">&\'', $strategy));
        self::assertSame($expected, self::filter('escape', '<a href="x">&\'', $strategy));
    }

    #[Test]
    public function markdownRendersAndEscapesInlineHtml(): void
    {
        self::assertSame("<p><strong>b</strong> &lt;i&gt;x&lt;/i&gt;</p>\n", self::filter('markdown', '**b** <i>x</i>'));
    }

    #[Test]
    public function functionsCoverTheirEdges(): void
    {
        $functions = (new CoreExtension())->functions;
        $object    = new \stdClass();
        $object->p = 'v';

        self::assertSame([0, 5, 10], $functions['range'](0, 10, 5));
        self::assertSame(5, $functions['random'](5, 5));
        self::assertSame(3, $functions['min']([3, 9]));
        self::assertSame(3, $functions['min'](3, 9));
        self::assertNull($functions['max']());
        self::assertNull($functions['cycle']([], 1));
        self::assertSame('a', $functions['cycle'](['a', 'b'], 0));
        self::assertSame('b', $functions['cycle'](['x' => 'a', 'y' => 'b'], 5));
        self::assertSame(['c', 'a', 'c'], array_map(static fn(int $position): mixed => $functions['cycle'](['a', 'b', 'c'], $position), [-1, -3, -4]));
        self::assertSame(1, $functions['attribute'](['k' => 1], 'k'));
        self::assertSame(2, $functions['attribute'](new \ArrayObject(['k' => 2]), 'k'));
        self::assertSame('v', $functions['attribute']($object, 'p'));
        self::assertNull($functions['attribute']($object, 'missing'));
        self::assertNull($functions['attribute'](5, 'k'));
        self::assertNull($functions['attribute'](['k' => 1], 'x'));
        self::assertSame(
            '<pre class="kariricode-dump">&#039;x&#039;</pre><pre class="kariricode-dump">1</pre>',
            (string) $functions['dump']('x', 1),
        );
        self::assertSame(date('Y'), $functions['date']('Y'));
    }
}
