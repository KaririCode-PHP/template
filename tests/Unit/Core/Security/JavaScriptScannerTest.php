<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Core\Security\JavaScriptScanner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(JavaScriptScanner::class)]
final class JavaScriptScannerTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: ?string}> source, enclosure at its end */
    public static function sources(): iterable
    {
        yield 'nothing'                       => ['', null];
        yield 'code'                          => ['let a = ', null];
        yield 'double-quoted string'          => ['let a = "', 'string'];
        yield 'single-quoted string'          => ["let a = '", 'string'];
        yield 'other quote inside'            => ['let a = "it\'s', 'string'];
        yield 'escaped quote'                 => ['let a = "x\"', 'string'];
        yield 'escaped backslash'             => ['let a = "x\\\\"; ', null];
        yield 'closed string'                 => ['let a = "x"; let b = ', null];
        yield 'line end closes a string'      => ["let a = \"x\nlet b = ", null];
        yield 'line continuation'             => ["let a = \"x\\\nlet b = ", 'string'];
        yield 'crlf continuation'             => ["let a = \"x\\\r\nlet b = ", 'string'];
        yield 'line separator in a string'    => ["let a = \"x\u{2028}y", 'string'];
        yield 'template literal'              => ['let a = `x', 'template literal'];
        yield 'escaped backtick'              => ['let a = `x\`', 'template literal'];
        yield 'escaped substitution'          => ['let a = `\${', 'template literal'];
        yield 'substitution'                  => ['let a = `x ${', null];
        yield 'braces in a substitution'      => ['let a = `x ${ {a: 1} ', null];
        yield 'substitution closed'           => ['let a = `x ${ {a: 1} } y', 'template literal'];
        yield 'nested template'               => ['let a = `x ${ `y ${ 1 } z', 'template literal'];
        yield 'nested template closed'        => ['let a = `x ${ `y` ', null];
        yield 'template literal closed'       => ['let a = `x`; let b = ', null];
        yield 'brace outside a template'      => ['if (a) { b } ', null];
        yield 'line comment'                  => ['// it\'s "', null];
        yield 'line comment ended'            => ["// it's\nlet a = \"", 'string'];
        yield 'line separator ends a comment' => ["// x\u{2028}let a = '", 'string'];
        yield 'block comment'                 => ['/* it\'s "', null];
        yield 'block comment ended'           => ['/* " */ let a = "', 'string'];
        yield 'html open comment'             => ['<!-- it\'s', null];
        yield 'html close comment'            => ["\n--> it's", null];
        yield 'close comment after a comment' => ["x\n/* a */ --> it's", null];
        yield 'decrement, not a comment'      => ["x-->'", 'string'];
        yield 'regex after ='                 => ['let r = /', 'regular expression'];
        yield 'regex body'                    => ['let r = /a', 'regular expression'];
        yield 'regex with a quote'            => ['let r = /"/; let s = "', 'string'];
        yield 'regex class with slash'        => ['let r = /["/]/; let s = "', 'string'];
        yield 'regex class open'              => ['let r = /[/', 'regular expression'];
        yield 'regex escaped slash'           => ['let r = /a\/"/; let s = "', 'string'];
        yield 'regex ends at a line end'      => ["let r = /a\nlet s = \"", 'string'];
        yield 'regex flags'                   => ['let r = /a/g; let n = ', null];
        yield 'division'                      => ['let d = a / 2; let s = "', 'string'];
        yield 'division at the end'           => ['let d = a /', null];
        yield 'division after a paren'        => ['let d = (a) / "', 'string'];
        yield 'division after a bracket'      => ['let d = a[0] / "', 'string'];
        yield 'division after a string'       => ['let d = "6" / "', 'string'];
        yield 'division after a number dot'   => ['let d = 42. / "', 'string'];
        yield 'regex after a dot'             => ['x. / "', 'regular expression'];
        yield 'regex after a dot alone'       => ['. /', 'regular expression'];
        yield 'regex after +'                 => ['let d = a + / "', 'regular expression'];
        yield 'division after ++'             => ['let d = a++ / "', 'string'];
        yield 'regex after ---'               => ['let d = a --- / "', 'regular expression'];
        yield 'regex after a keyword'         => ['return /"', 'regular expression'];
        yield 'regex after typeof'            => ['x = typeof /"', 'regular expression'];
        yield 'division after a property'     => ['x.return / "', 'string'];
        yield 'division after an identifier'  => ['areturn / "', 'string'];
        yield 'division after $identifier'    => ['$return / "', 'string'];
        yield 'division after non-ascii'      => ['çreturn / "', 'string'];
        yield 'regex after a brace'           => ['} /"', 'regular expression'];
        yield 'regex at the start'            => ['/"', 'regular expression'];
        yield 'regex after a division'        => ['a / /"', 'regular expression'];
        yield 'keyword after a space'         => ['x = a in /"', 'regular expression'];
        yield 'block comment opened by /*/'   => ['/*/ "', null];
        yield 'empty line comment'            => ["//\nlet a = \"", 'string'];
        yield 'spaced decrement'              => ["x --> '", 'string'];
        yield 'regex starting a line'         => ["x\n/a/ --> '", 'string'];
        yield 'escaped cr'                    => ["\"a\\\r\" + 1", null];
        yield 'escaped crlf'                  => ["\"a\\\r\n\" + 1", null];
        yield 'escape inside a template'      => ['let a = `\`x` + 1', null];
        yield 'escaped backtick, then close'  => ['let a = `\`` + 1', null];
        yield 'dollar without a brace'        => ['let a = `$x', 'template literal'];
        yield 'regex opening a substitution'  => ['x = a`${/"', 'regular expression'];
        yield 'string opening a substitution' => ['`${"', 'string'];
        yield 'close comment after a comment line' => ["// x\n--> '", null];
        yield 'line comment between tokens'   => ["a// c\nin /\"", 'regular expression'];
        yield 'backtick ending a comment'     => ["// `\nx", null];
        yield 'star inside a block comment'   => ['/* 2 * 3 " */ x', null];
        yield 'block comment between tokens'  => ['a/* c */in /"', 'regular expression'];
        yield 'quote after a block comment'   => ['/* c */"', 'string'];
        yield 'comment does not start a line' => ['x /* c */ --> "', 'string'];
        yield 'line end ends a regex'         => ["/a\n--> '", null];
        yield 'line separator ends a regex'   => ["/a\u{2028}--> '", null];
        yield 'backtick ending a regex'       => ["/`\nx", null];
        yield 'escape at a regex line end'    => ["x = /a\\\n'' y", null];
        yield 'almost an html comment'        => ["x <!-y '", 'string'];
        yield 'decrement at a line start'     => ["\n--x '", 'string'];
        yield 'brace after a substitution'    => ['`${1}`; if (a) { b } x = "', 'string'];
        yield 'quote mark in a comment'       => ["// a\u{2019}'", null];
        yield 'separator, then close comment' => ["// x\u{2028}--> '", null];
        yield 'quote after a separator'       => ["//x\u{2028}'", 'string'];
        yield 'paragraph separator'           => ["// x\u{2029}'", 'string'];
        yield 'carriage return'               => ["// x\r'", 'string'];
    }

    #[Test]
    #[DataProvider('sources')]
    public function itTellsWhatTheNextPositionSitsInside(string $source, ?string $expected): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed($source);

        self::assertSame($expected, $scanner->enclosure());
    }

    #[Test]
    public function stateSpansFragments(): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed('let a = "x');
        $scanner->feed('"; let b = /');
        $scanner->feed('/ comment');

        self::assertNull($scanner->enclosure());

        $scanner->feed("\nlet c = '");

        self::assertSame('string', $scanner->enclosure());
    }

    #[Test]
    public function anEmittedValueIsFollowedByDivision(): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed('let a = ');
        $scanner->valueEmitted();
        $scanner->feed(' / "');

        self::assertSame('string', $scanner->enclosure());
    }

    #[Test]
    public function aValueAfterADivisionSlashKeepsTheDivision(): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed('let a = b /');
        $scanner->valueEmitted();
        $scanner->feed(' / "');

        self::assertSame('string', $scanner->enclosure());
    }

    #[Test]
    public function aValueInsideAStringLeavesTheString(): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed('let a = "');
        $scanner->valueEmitted();

        self::assertSame('string', $scanner->enclosure());
    }

    #[Test]
    public function resetClearsAPendingEscape(): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed('"\\');
        $scanner->reset();
        $scanner->feed('"" x');

        self::assertNull($scanner->enclosure());
    }

    #[Test]
    public function resetReturnsToALineStart(): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed('x');
        $scanner->reset();
        $scanner->feed('--> "');

        self::assertNull($scanner->enclosure());
    }

    #[Test]
    public function resetStartsOverInCode(): void
    {
        $scanner = new JavaScriptScanner();
        $scanner->feed('let a = `${ "');
        $scanner->reset();

        self::assertNull($scanner->enclosure());

        $scanner->feed('}');

        self::assertNull($scanner->enclosure());
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string|null}> two sources, what goes on differently after them; null when nothing does */
    public static function places(): iterable
    {
        yield 'same end of other code'     => ['let a = (1)', '{ f(b, "c")', null];
        yield 'same comment, other text'   => ['f(); // a', 'b(); // "', null];
        yield 'same string, other text'    => ['f(); "a', "let b = 'c'; \"d", null];
        yield 'same class of a character'  => ['/[a', '/b[c', null];
        yield 'space after the same word'  => ["(a \t", '[a  ', null];
        yield 'two words'                  => ['f(abc', '[x1y', null];
        yield 'two numbers'                => ['a = 1', '(42', null];
        yield 'code or a string'           => ['(', '("', ''];
        yield 'one string or the other'    => ["'", '"', '"'];
        yield 'escaped or not'             => ['"\\', '"', '"'];
        yield 'word or keyword'            => ['a', 'return', '/"/ + "'];
        yield 'part of a keyword or not'   => ['re', 'xre', 'turn /"/ + "'];
        yield 'property or keyword'        => ['.in', ';in', ' /"/ + "'];
        yield 'number or property'         => ['1.', 'a.', '/"'];
        yield 'digit or letter at the end' => ['a1', 'ab', './"'];
        yield 'one sign or two'            => ['a +', 'a ++', '/"/ + "'];
        yield 'brace of a block or a part' => ['`${', '`${{', '}'];
        yield 'a part, or code'            => ['`${', '{', '}'];
        yield 'one part or two'            => ['`${`${', '`${', '}`}'];
        yield 'start of a line or not'     => ["a;\n", 'a; ', '--> "'];
    }

    #[Test]
    #[DataProvider('places')]
    public function twoSourcesAreAtTheSamePlaceWhenAllThatFollowsReadsAlike(string $first, string $second, ?string $other): void
    {
        $one = new JavaScriptScanner();
        $one->feed($first);
        $two = new JavaScriptScanner();
        $two->feed($second);

        self::assertSame($other === null, $one->place() === $two->place());

        $one->feed($other ?? ' /"/ + "');
        $two->feed($other ?? ' /"/ + "');

        self::assertSame($other === null, $one->enclosure() === $two->enclosure());
    }

    /** Two sources at the same place put an output inside the same thing, whatever part follows them and a `/` after it. */
    #[Test]
    public function sourcesAtTheSamePlaceGoOnAlike(): void
    {
        $parts   = ['', ' ', 'in', 'x', 'return', '1', '.', '+', '-', ')', '/', '"', "\n"];
        $sources = $parts;

        foreach (['second part', 'third part'] as $_) {
            $sources = array_unique(array_merge(...array_map(
                static fn(string $source): array => array_map(static fn(string $part): string => $source . $part, $parts),
                $sources,
            )));
        }

        $places = [];

        foreach ($sources as $source) {
            $scanner = new JavaScriptScanner();
            $scanner->feed($source);
            $places[serialize($scanner->place())][$source] = array_map(static fn(string $part): ?string => self::after($scanner, $part . '/"/ + "'), $parts);
        }

        self::assertGreaterThan(40, count($places));

        foreach ($places as $alike) {
            self::assertCount(1, array_unique($alike, SORT_REGULAR), implode(' | ', array_keys($alike)));
        }
    }

    private static function after(JavaScriptScanner $scanner, string $source): ?string
    {
        $next = clone $scanner;
        $next->feed($source);

        return $next->enclosure();
    }
}
