<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

final class EscapingTest extends EngineTestCase
{
    private const string PAYLOAD = '"><script>alert(1)</script>';

    /** @return iterable<string, array{0: string, 1: string, 2: string}> template, value, expected */
    public static function contexts(): iterable
    {
        yield 'text'               => ['<p>{{ v }}</p>', self::PAYLOAD, '<p>&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;</p>'];
        yield 'quoted attribute'   => ['<p title="{{ v }}">', '" onmouseover="x', '<p title="&quot; onmouseover=&quot;x">'];
        yield 'single quoted attr' => ["<p title='{{ v }}'>", "' onmouseover='x", "<p title='&apos; onmouseover=&apos;x'>"];
        yield 'unquoted attribute' => ['<p title={{ v }}>', 'a onmouseover=x', '<p title=a&#x20;onmouseover&#x3d;x>'];
        yield 'url javascript'     => ['<a href="{{ v }}">', 'javascript:alert(1)', '<a href="">'];
        yield 'url https'          => ['<a href="{{ v }}">', 'https://kariricode.org/?a=1&b=2', '<a href="https://kariricode.org/?a=1&amp;b=2">'];
        yield 'url relative'       => ['<a href="{{ v }}">', '/docs?q=a b', '<a href="/docs?q=a b">'];
        yield 'url mid value'      => ['<a href="/u/{{ v }}">', 'javascript:x', '<a href="/u/javascript:x">'];
        yield 'url unquoted'       => ['<a href={{ v }}>', '/a b onclick=x', '<a href=&#x2f;a&#x20;b&#x20;onclick&#x3d;x>'];
        yield 'url split name'     => ['<a href{# c #}="{{ v }}">', 'javascript:alert(1)', '<a href="">'];
        yield 'script'             => ['<script>let v = {{ v }};</script>', '</script><b>', '<script>let v = "\u003C\/script\u003E\u003Cb\u003E";</script>'];
        yield 'event handler'      => ['<button onclick="go({{ v }})">', "'); alert(1);//", '<button onclick="go(&quot;\u0027); alert(1);\/\/&quot;)">'];
        yield 'handler attribute'  => ['<button onclick="go({{ v }})">', ' onmouseover=alert(1) x', '<button onclick="go(&quot; onmouseover=alert(1) x&quot;)">'];
        yield 'unquoted handler'   => ['<button onclick=go({{ v }})>', ' onmouseover=x', '<button onclick=go(&#x22;&#x20;onmouseover&#x3d;x&#x22;)>'];
        yield 'template substitution' => ['<script>let s = `a ${ {{ v }} }`;</script>', '${x}', '<script>let s = `a ${ "${x}" }`;</script>'];
        yield 'data block script'  => ['<script type="text/template"><p>Don\'t {{ v }}</p></script>', '<b>', '<script type="text/template"><p>Don\'t "\u003Cb\u003E"</p></script>'];
        yield 'division after an output' => ['<script>let x = {{ v }} / {{ v }};</script>', '2', '<script>let x = "2" / "2";</script>'];
        yield 'macro inside a script' => ['<script>{% if v %}{% macro m() %}<b>{{ v }}</b>{% endmacro %}{% endif %} let y = {{ v }};</script>', 'x', '<script> let y = "x";</script>'];
        yield 'url after an output' => ['<a href="{{ v }}{{ v }}">', 'javascript:x', '<a href="">'];
        yield 'url after whitespace' => ['<a href=" {{ v }}">', 'javascript:x', '<a href=" ">'];
        yield 'srcdoc'             => ['<iframe srcdoc="{{ v }}">', '<script>x</script>', '<iframe srcdoc="&#x26;lt&#x3b;script&#x26;gt&#x3b;x&#x26;lt&#x3b;&#x2f;script&#x26;gt&#x3b;">'];
        yield 'style attribute'    => ['<p style="color: {{ v }}">', 'red;background:url(x)', '<p style="color: red\00003Bbackground\00003Aurl\000028x\000029">'];
        yield 'style element'      => ['<style>p { color: {{ v }} }</style>', '</style>', '<style>p { color: \00003C\00002Fstyle\00003E }</style>'];
        yield 'utf8 text intact'   => ['<p>{{ v }}</p>', 'Olá, ação ✓', '<p>Olá, ação ✓</p>'];
    }

    #[Test]
    #[DataProvider('contexts')]
    public function outputIsEscapedForItsContext(string $template, string $value, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['v' => $value]));
    }

    /** @return iterable<string, array{string}> */
    public static function hostileUrls(): iterable
    {
        yield 'javascript'                     => ['javascript:alert(1)'];
        yield 'mixed case'                     => ['JaVaScRiPt:alert(1)'];
        yield 'space before'                   => [' javascript:alert(1)'];
        yield 'tab inside'                     => ["java\tscript:alert(1)"];
        yield 'line break inside'              => ["java\nscript:alert(1)"];
        yield 'control character before'       => ["\x01javascript:alert(1)"];
        yield 'data'                           => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript'                       => ['vbscript:msgbox(1)'];
        yield 'file'                           => ['file:///etc/passwd'];
        yield 'scheme no browser knows'        => ['x-app:open'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('hostileUrls')]
    public function aUrlWithASchemeOutsideTheListIsLeftOut(string $url): void
    {
        self::assertSame('<a href="">', $this->render('<a href="{{ v }}">', ['v' => $url]));
        self::assertSame('<a href="">', $this->render('<a href="{{ v }}">', ['v' => new SafeString($url)]));
        self::assertSame('<form action="">', $this->render('<form action="{{ v }}">', ['v' => $url]));
    }

    /** @return iterable<string, array{0: string, 1: string}> the two parts of a script URL */
    public static function splitUrls(): iterable
    {
        yield 'before the colon'       => ['javascript', ':alert(1)'];
        yield 'inside the scheme'      => ['java', 'script:alert(1)'];
        yield 'space before the colon' => ['javascript', ' :alert(1)'];
        yield 'tab before the colon'   => ['javascript', "\t:alert(1)"];
        yield 'data'                   => ['data', ':text/html,<script>alert(1)</script>'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('splitUrls')]
    public function aSchemeSplitOverTwoOutputsIsLeftOut(string $first, string $second): void
    {
        $data = ['a' => $first, 'b' => $second, 'parts' => [$first, $second]];

        self::assertSame("<a href=\"{$first}\">", $this->render('<a href="{{ a }}{{ b }}">', $data));
        self::assertSame("<a href={$first}>", $this->render('<a href={{ a }}{{ b }}>', $data));
        self::assertSame("<a href=\"{$first}\">", $this->render('<a href="{% for p in parts %}{{ p }}{% endfor %}">', $data));
    }

    /** @return iterable<string, array{0: string, 1: string}> template, enclosure named in the message */
    public static function javaScriptLiterals(): iterable
    {
        yield 'double-quoted string'  => ['<script>let s = "{{ v }}";</script>', 'string'];
        yield 'single-quoted string'  => ["<script>let s = '{{ v }}';</script>", 'string'];
        yield 'template literal'      => ['<script>let s = `a {{ v }}`;</script>', 'template literal'];
        yield 'regular expression'    => ['<script>let r = /{{ v }}/;</script>', 'regular expression'];
        yield 'json string'           => ['<script type="application/ld+json">{"name": "{{ v }}"}</script>', 'string'];
        yield 'handler string'        => ["<button onclick=\"go('{{ v }}')\">", 'string'];
        yield 'handler reference'     => ['<button onclick="go(&quot;{{ v }}&quot;)">', 'string'];
        yield 'second line'           => ["<script>\nlet s = '{{ v }}';</script>", 'string'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('javaScriptLiterals')]
    public function anOutputInsideAJavaScriptLiteralFailsCompilation(string $template, string $enclosure): void
    {
        try {
            $this->render($template, ['v' => 'x']);
            self::fail("Compiled: {$template}");
        } catch (CompilationException $exception) {
            self::assertSame(TmCode::UnsafeOutputPosition, $exception->errorCode);
            self::assertStringContainsString("inside a JavaScript {$enclosure} ", $exception->getMessage());
            self::assertSame(str_starts_with($template, "<script>\n") ? 2 : 1, $exception->position?->line);
        }
    }

    #[Test]
    public function rawOutputInsideAJavaScriptLiteralIsTheAuthorsChoice(): void
    {
        self::assertSame('<script>let s = "ok";</script>', $this->render('<script>let s = "{!! v !!}";</script>', ['v' => 'ok']));
    }

    #[Test]
    public function htmlProducingFiltersAreNotDoubleEscaped(): void
    {
        self::assertSame(
            "a<br />\n&lt;b&gt;|&lt;i&gt;|<i>",
            $this->render('{{ t|nl2br }}|{{ h|e }}|{{ h|raw }}', ['t' => "a\n<b>", 'h' => '<i>']),
        );
    }

    #[Test]
    public function safeStringsAreStillEscapedInsideAttributes(): void
    {
        self::assertSame(
            '<p title="&lt;i&gt;">',
            $this->render('<p title="{{ h|raw }}">', ['h' => '<i>']),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function templateCodeInjectionIsImpossible(): void
    {
        foreach (['{{ system("id") }}', '{{ `id` }}', '{{ a; phpinfo() }}', '{{ constant("PHP_VERSION") }}'] as $template) {
            try {
                $this->render($template);
                self::fail("Compiled: {$template}");
            } catch (\KaririCode\Template\Exception\SyntaxException $exception) {
                self::assertContains($exception->getCode(), [7014, 7018]);
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function contextValuesAreNeverEvaluated(): void
    {
        self::assertSame('{{ 7 * 7 }}', $this->render('{{ v }}', ['v' => '{{ 7 * 7 }}']));
    }
}
