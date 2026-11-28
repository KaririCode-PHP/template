<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Security;

use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\Security\EscaperService;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
}
