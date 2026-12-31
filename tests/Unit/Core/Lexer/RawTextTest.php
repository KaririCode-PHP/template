<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use Dom\HTMLDocument;
use KaririCode\Template\Core\Lexer\RawText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The text of a script or a style sheet ends where a browser ends it. */
#[CoversClass(RawText::class)]
#[Group('fail-closed')]
final class RawTextTest extends TestCase
{
    /** @return iterable<string, array{0: 'script'|'style', 1: string, 2: string|null}> element, what follows its opening tag, its text; null when it never ends */
    public static function texts(): iterable
    {
        yield 'script'                      => ['script', 'f("</div>")</script>a', 'f("</div>")'];
        yield 'script in upper case'        => ['script', 'a</SCRIPT>b</script>', 'a'];
        yield 'space in the end tag'        => ['script', "a</script\n>b</script>", 'a'];
        yield 'slash in the end tag'        => ['script', 'a</script/>b</script>', 'a'];
        yield 'longer name'                 => ['script', 'a</scripts>b</script>', 'a</scripts>b'];
        yield 'end tag of a style'          => ['script', 'a</style>b</script>', 'a</style>b'];
        yield 'script without an end'       => ['script', 'a</script', null];
        yield 'empty script'                => ['script', '</script>', ''];
        yield 'escape'                      => ['script', '<!-- a </script>b', '<!-- a '];
        yield 'script in an escape'         => ['script', '<!-- <script></script> --></script>a', '<!-- <script></script> -->'];
        yield 'the same without its end'    => ['script', '<!-- <script></script> </script>a', '<!-- <script></script> '];
        yield 'two scripts in an escape'    => ['script', '<!-- <script></script><SCRIPT></script> </script>a', '<!-- <script></script><SCRIPT></script> '];
        yield 'escape that ends'            => ['script', '<!-- <script> --></script>a', '<!-- <script> -->'];
        yield 'escape that ends at once'    => ['script', '<!--><script></script>a', '<!--><script>'];
        yield 'escape with one more dash'   => ['script', '<!---><script></script>a', '<!---><script>'];
        yield 'escape that starts again'    => ['script', '<!-- --><!-- <script></script></script>a', '<!-- --><!-- <script></script>'];
        yield 'escape in a script in one'   => ['script', '<!-- <script><!-- </script></script>a', '<!-- <script><!-- </script>'];
        yield 'script outside an escape'    => ['script', '<script></script>a</script>', '<script>'];
        yield 'longer name in an escape'    => ['script', '<!-- <scripts></script>a', '<!-- <scripts>'];
        yield 'style'                       => ['style', 'a</div></style>b', 'a</div>'];
        yield 'style without an escape'     => ['style', '<!-- <style></style>a</style>', '<!-- <style>'];
        yield 'script in a style'           => ['style', '<!-- <script></script></style>', '<!-- <script></script>'];
    }

    /** @param 'script'|'style' $element */
    #[Test]
    #[DataProvider('texts')]
    public function theTextEndsAtTheEndTag(string $element, string $source, ?string $text): void
    {
        self::assertSame($text === null ? null : strlen($text), (new RawText($element))->endIn($source));
        self::assertSame($text === null ? null : strlen($text) + 3, (new RawText($element))->endIn("abc{$source}", 3));
    }

    /** @param 'script'|'style' $element */
    #[Test]
    #[DataProvider('texts')]
    public function theHtmlParserOfPhpFindsTheSameText(string $element, string $source, ?string $text): void
    {
        $page = HTMLDocument::createFromString("<!DOCTYPE html><body><{$element}>{$source}", LIBXML_NOERROR);

        self::assertSame($text ?? $source, $page->querySelector("body > {$element}")?->textContent);
    }

    #[Test]
    public function aTextGoesOnWhereTheOneBeforeItEnded(): void
    {
        $script = new RawText('script');

        self::assertNull($script->endIn('a <!-- b'));
        self::assertSame(1, $script->escaped);
        self::assertNull($script->endIn('<script> c'));
        self::assertSame(2, $script->escaped);
        self::assertNull($script->endIn('</script> d'));
        self::assertSame(1, $script->escaped);
        self::assertNull($script->endIn('--> e'));
        self::assertSame(0, $script->escaped);
        self::assertSame(2, $script->endIn('f </script>'));
    }
}
