<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use Dom\HTMLDocument;
use Dom\Node;
use Dom\XPath;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\Core\Security\EscaperService;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EscaperService::class)]
final class EscaperServiceTest extends TestCase
{
    private static function inline(mixed $value, HtmlContext $context): string
    {
        $code = (new EscaperService())->phpEscapeExpression('$value', $context);

        return eval('return ' . $code . ';');
    }

    #[Test]
    public function textContextEscapesMarkup(): void
    {
        self::assertSame('&lt;b&gt;&quot;x&quot;&amp;&#039;', self::inline('<b>"x"&\'', HtmlContext::Text));
    }

    #[Test]
    public function safeStringBypassesEscapingOnlyInTextContext(): void
    {
        $safe = new SafeString('<b>ok</b>');

        self::assertSame('<b>ok</b>', self::inline($safe, HtmlContext::Text));
        self::assertSame('&lt;b&gt;ok&lt;/b&gt;', self::inline($safe, HtmlContext::Attribute));
        self::assertSame('"\u003Cb\u003Eok\u003C\/b\u003E"', self::inline($safe, HtmlContext::Script));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function urls(): iterable
    {
        yield 'https kept'            => ['https://kariricode.org/a?b=1&c=2', 'https://kariricode.org/a?b=1&amp;c=2'];
        yield 'relative kept'         => ['/docs/intro#top', '/docs/intro#top'];
        yield 'mailto kept'           => ['mailto:dev@kariricode.org', 'mailto:dev@kariricode.org'];
        yield 'javascript blocked'    => ['javascript:alert(1)', ''];
        yield 'obfuscated blocked'    => ["  JaVa\tScRiPt:alert(1)", ''];
        yield 'data blocked'          => ['data:text/html;base64,PHNjcmlwdD4=', ''];
        yield 'vbscript blocked'      => ['vbscript:msgbox(1)', ''];
        yield 'quote breakout escaped' => ['/a" onclick="x', '/a&quot; onclick=&quot;x'];
    }

    #[Test]
    #[DataProvider('urls')]
    public function urlContextAllowsOnlySafeSchemes(string $url, string $expected): void
    {
        self::assertSame($expected, self::inline($url, HtmlContext::Url));
    }

    #[Test]
    public function unquotedUrlsGetSchemeCheckAndUnquotedEscaping(): void
    {
        self::assertSame('&#x2f;a&#x20;onclick&#x3d;x', self::inline('/a onclick=x', HtmlContext::UrlUnquoted));
        self::assertSame('', self::inline('javascript:alert(1)', HtmlContext::UrlUnquoted));
    }

    #[Test]
    public function scriptContextProducesAJavaScriptLiteral(): void
    {
        self::assertSame('"\u003C\/script\u003E\u0027"', self::inline("</script>'", HtmlContext::Script));
        self::assertSame('[1,"a"]', self::inline([1, 'a'], HtmlContext::Script));
    }

    #[Test]
    public function cssAndUnquotedEscapingAreUtf8Safe(): void
    {
        self::assertSame('a\\0000E7\\000020b', self::inline('aç b', HtmlContext::Style));
        self::assertSame('a&#xe7;&#x20;b', self::inline('aç b', HtmlContext::AttrUnquoted));
    }

    #[Test]
    public function runtimeStrategiesMatch(): void
    {
        $escaper = new EscaperService();

        self::assertSame('&lt;x&gt;', $escaper->escape('<x>', EscapeStrategy::Html));
        self::assertSame('a%20b%2Fc', $escaper->escape('a b/c', EscapeStrategy::Url));
        self::assertSame('"x"', $escaper->escape('x', EscapeStrategy::Js));
        self::assertSame('', $escaper->escape(null, EscapeStrategy::Html));
        self::assertSame('&lt;i&gt;', $escaper->escapeForContext('<i>', HtmlContext::Attribute));
    }

    /** @return iterable<string, array{0: EscapeStrategy, 1: string}> */
    public static function strategies(): iterable
    {
        yield 'html'            => [EscapeStrategy::Html, "&lt;&#039;&quot;&amp;é\u{FFFD} b"];
        yield 'html attribute'  => [EscapeStrategy::HtmlAttr, "&lt;&apos;&quot;&amp;é\u{FFFD} b"];
        yield 'unquoted'        => [EscapeStrategy::HtmlAttrUnquoted, '&#x3c;&#x27;&#x22;&#x26;&#xe9;'];
        yield 'javascript'      => [EscapeStrategy::Js, '"\u003C\u0027\u0022\u0026é' . "\u{FFFD}" . ' b"'];
        yield 'css'             => [EscapeStrategy::Css, '\00003C\000027\000022\000026\0000E9'];
        yield 'url'             => [EscapeStrategy::Url, '%3C%27%22%26%C3%A9%80%20b'];
        yield 'none'            => [EscapeStrategy::None, "<'\"&é\x80 b"];
    }

    #[Test]
    #[DataProvider('strategies')]
    public function everyStrategyEscapesItsOwnSpecials(EscapeStrategy $strategy, string $expected): void
    {
        $value = $strategy === EscapeStrategy::HtmlAttrUnquoted || $strategy === EscapeStrategy::Css
            ? "<'\"&é"
            : "<'\"&é\x80 b";

        self::assertSame($expected, (new EscaperService())->escape($value, $strategy));
    }

    #[Test]
    public function onlyStringableAndScalarValuesAreWritten(): void
    {
        $escaper    = new EscaperService();
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'x<';
            }
        };

        self::assertSame('x&lt;', $escaper->escape($stringable, EscapeStrategy::Html));
        self::assertSame('1', $escaper->escape(true, EscapeStrategy::Html));
        self::assertSame('', $escaper->escape([1], EscapeStrategy::Html));
        self::assertSame('', $escaper->escape(new \stdClass(), EscapeStrategy::Html));
    }

    /** @return iterable<string, array{0: HtmlContext, 1: string}> */
    public static function contexts(): iterable
    {
        yield 'text'                   => [HtmlContext::Text, 'a b&lt;&#039;'];
        yield 'comment'                => [HtmlContext::HtmlComment, 'a b&lt;&#039;'];
        yield 'attribute'              => [HtmlContext::Attribute, 'a b&lt;&apos;'];
        yield 'url'                    => [HtmlContext::Url, 'a b&lt;&apos;'];
        yield 'unquoted'               => [HtmlContext::AttrUnquoted, 'a&#x20;b&#x3c;&#x27;'];
        yield 'unquoted url'           => [HtmlContext::UrlUnquoted, 'a&#x20;b&#x3c;&#x27;'];
        yield 'script'                 => [HtmlContext::Script, '"a b\u003C\u0027"'];
        yield 'event handler'          => [HtmlContext::EventHandler, '&quot;a b\u003C\u0027&quot;'];
        yield 'unquoted event handler' => [HtmlContext::EventHandlerUnquoted, '&#x22;a&#x20;b&#x5c;u003C&#x5c;u0027&#x22;'];
        yield 'style'                  => [HtmlContext::Style, 'a\000020b\00003C\000027'];
        yield 'srcdoc'                 => [HtmlContext::SrcDoc, 'a&#x20;b&#x26;lt&#x3b;&#x26;&#x23;039&#x3b;'];
    }

    #[Test]
    #[DataProvider('contexts')]
    public function everyContextPicksItsStrategy(HtmlContext $context, string $expected): void
    {
        self::assertSame($expected, (new EscaperService())->escapeForContext("a b<'", $context));
    }

    #[Test]
    #[DataProvider('contexts')]
    public function compiledEscapingMatchesTheRuntimeOne(HtmlContext $context, string $expected): void
    {
        self::assertSame($expected, self::inline("a b<'", $context));
    }

    /** @return iterable<string, array{0: mixed, 1: HtmlContext, 2: string}> */
    public static function values(): iterable
    {
        yield 'decimal' => ['33.3', HtmlContext::Style, '33.3'];
        yield 'negative' => ['-0.5', HtmlContext::Style, '-0.5'];
        yield 'color' => ['#a0F', HtmlContext::Style, '#a0F'];
        yield 'partial color' => ['#abcd;', HtmlContext::Style, '\000023abcd\00003B'];
        yield 'invalid byte in CSS' => ["a\xff<b", HtmlContext::Style, 'a\00003F\00003Cb'];
        yield 'invalid byte in attribute' => ["a\xff<b", HtmlContext::AttrUnquoted, 'a&#x3f;&#x3c;b'];
        yield 'invalid byte in URL' => ["a\xff<b", HtmlContext::UrlUnquoted, 'a&#x3f;&#x3c;b'];
        yield 'safe string in text'        => [new SafeString('<b>'), HtmlContext::Text, '<b>'];
        yield 'safe string in srcdoc'     => [new SafeString('<b>'), HtmlContext::SrcDoc, '&#x3c;b&#x3e;'];
        yield 'safe string in handler'    => [new SafeString('<b>'), HtmlContext::EventHandler, '&quot;\u003Cb\u003E&quot;'];
        yield 'javascript url'            => ['javascript:alert(1)', HtmlContext::Url, ''];
        yield 'javascript unquoted url'   => ['javascript:alert(1)', HtmlContext::UrlUnquoted, ''];
        yield 'mixed-case scheme'         => ['JaVaScRiPt:alert(1)', HtmlContext::Url, ''];
        yield 'colon first'               => [':alert(1)', HtmlContext::Url, ''];
        yield 'colon first, unquoted'     => [" \t:alert(1)", HtmlContext::UrlUnquoted, ''];
        yield 'end of a scheme'           => ['-word:x', HtmlContext::Url, ''];
        yield 'end of a scheme, unquoted' => ['10:30', HtmlContext::UrlUnquoted, ''];
        yield 'colon after a path'        => ['/a?b=c:d', HtmlContext::Url, '/a?b=c:d'];
        yield 'colon after a dot segment' => ['./10:30', HtmlContext::Url, './10:30'];
        yield 'colon after another sign'  => ['a_b:c', HtmlContext::Url, 'a_b:c'];
        yield 'allowed scheme later'      => ["javascript:alert('https:')", HtmlContext::Url, ''];
        yield 'list in script'            => [[1, 'a'], HtmlContext::Script, '[1,"a"]'];
        yield 'zero in script'            => [0, HtmlContext::Script, '0'];
        yield 'infinity in script'        => [INF, HtmlContext::Script, 'null'];
        yield 'no number in a list'       => [[1, NAN, '<'], HtmlContext::Script, '[1,null,"\u003C"]'];
        yield 'no number in a handler'    => [['a' => NAN], HtmlContext::EventHandler, '{&quot;a&quot;:null}'];
        yield 'resource in a handler'     => [STDERR, HtmlContext::EventHandlerUnquoted, 'null'];
        yield 'handler breakout'          => ['" onmouseover="x', HtmlContext::EventHandler, '&quot;\u0022 onmouseover=\u0022x&quot;'];
        yield 'unquoted handler breakout' => [' onmouseover=x', HtmlContext::EventHandlerUnquoted, '&#x22;&#x20;onmouseover&#x3d;x&#x22;'];

        foreach (HtmlContext::cases() as $context) {
            yield "array in {$context->name}" => [['a'], $context, match ($context) {
                HtmlContext::Script               => '["a"]',
                HtmlContext::EventHandler         => '[&quot;a&quot;]',
                HtmlContext::EventHandlerUnquoted => '&#x5b;&#x22;a&#x22;&#x5d;',
                default                           => '',
            }];
        }
    }

    #[Test]
    #[DataProvider('values')]
    public function runtimeAndCompiledEscapingAgreeOnEveryValue(mixed $value, HtmlContext $context, string $expected): void
    {
        self::assertSame($expected, (new EscaperService())->escapeForContext($value, $context));
        self::assertSame($expected, self::inline($value, $context));
    }

    /** @return iterable<string, array{0: HtmlContext, 1: HtmlContext}> the escaping, the place */
    public static function escapingsAndPlaces(): iterable
    {
        foreach (HtmlContext::cases() as $context) {
            foreach (HtmlContext::cases() as $place) {
                yield "{$context->name} at {$place->name}" => [$context, $place];
            }
        }
    }

    /** The answer is what the HTML parser of PHP finds, not what this package thinks. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('escapingsAndPlaces')]
    public function anEscapingIsSafeAtThePlacesWhereEveryValueStaysOneValue(HtmlContext $context, HtmlContext $place): void
    {
        $escaper = new EscaperService();
        $values  = ['a', '', '<b>', '"', "'", 'a b=c', '>', '-->', '</script>', '</style>', 'javascript:x', '&lt;b&gt;', ');x(', '}', '\\', 1, null, [' "<b>']];
        $isSafe  = array_all($values, static fn(mixed $value): bool => self::isOneValue($escaper->escapeForContext($value, $context), $place));
        $markup  = $escaper->escapeForContext(new SafeString('<b title="c d">'), $context);

        // Markup that the author vouches for may be markup where text stands, and nowhere else.
        $isSafe = $isSafe && (in_array($place, [HtmlContext::Text, HtmlContext::HtmlComment, HtmlContext::SrcDoc], true) || self::isOneValue($markup, $place));

        self::assertSame($isSafe, EscaperService::isSafeAt($context, $place));
    }

    private static function isOneValue(string $escaped, HtmlContext $place): bool
    {
        $markup = match ($place) {
            HtmlContext::Text                 => '<p>%s</p>',
            HtmlContext::HtmlComment          => '<!-- %s -->',
            HtmlContext::Attribute            => '<p title="%s"></p>',
            HtmlContext::AttrUnquoted         => '<p title=%s></p>',
            HtmlContext::Url                  => '<a href="%s"></a>',
            HtmlContext::UrlUnquoted          => '<a href=%s></a>',
            HtmlContext::SrcDoc               => '<iframe srcdoc="%s"></iframe>',
            HtmlContext::EventHandler         => '<p onclick="f(%s)"></p>',
            HtmlContext::EventHandlerUnquoted => '<p onclick=f(%s)></p>',
            HtmlContext::Script               => '<script>f(%s)</script>',
            HtmlContext::Style                => '<style>a{b:%s}</style>',
        };
        $written = (string) self::read(sprintf($markup, $escaped))->evaluate(
            'string(//@href | //@srcdoc | //@onclick | //*[local-name() = "script" or local-name() = "style"])',
        );

        return self::names(sprintf($markup, $escaped)) === self::names(sprintf($markup, 'a')) && match ($place) {
            HtmlContext::Url, HtmlContext::UrlUnquoted => !str_starts_with($written, 'javascript:'),
            HtmlContext::SrcDoc                        => self::names($written) === self::names('a'),
            HtmlContext::Style                         => preg_match('/^a\{b:(?:[a-zA-Z0-9]|\\\\[0-9A-F]{6})*+\}$/', $written) === 1,
            HtmlContext::Script,
            HtmlContext::EventHandler,
            HtmlContext::EventHandlerUnquoted          => preg_match('/^f\((.*)\)$/s', $written, $m) === 1 && json_validate($m[1]),
            default                                    => true,
        };
    }

    private static function read(string $markup): XPath
    {
        return new XPath(HTMLDocument::createFromString("<!DOCTYPE html><body>{$markup}", LIBXML_NOERROR));
    }

    /** @return list<string> the names of the elements, the attributes and the comments */
    private static function names(string $markup): array
    {
        return array_map(static fn(Node $node): string => $node->nodeName, iterator_to_array(self::read($markup)->query('//* | //@* | //comment()'), false));
    }

    #[Test]
    public function anEscapingIsSafeAtSeveralPlacesWhenItIsSafeAtEachOfThem(): void
    {
        self::assertTrue(EscaperService::isSafeAt(HtmlContext::Url, HtmlContext::Attribute, HtmlContext::Url, HtmlContext::Text));
        self::assertFalse(EscaperService::isSafeAt(HtmlContext::Url, HtmlContext::Attribute, HtmlContext::UrlUnquoted));
        self::assertFalse(EscaperService::isSafeAt(HtmlContext::Url, HtmlContext::UrlUnquoted, HtmlContext::Attribute));
    }
}
