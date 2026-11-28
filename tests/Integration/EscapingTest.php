<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Compiler\CodeGenerator\HtmlCodeGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(HtmlCodeGenerator::class)]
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
        yield 'event handler'      => ['<button onclick="go({{ v }})">', "'); alert(1);//", '<button onclick="go("\u0027); alert(1);\/\/")">'];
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
    public function contextValuesAreNeverEvaluated(): void
    {
        self::assertSame('{{ 7 * 7 }}', $this->render('{{ v }}', ['v' => '{{ 7 * 7 }}']));
    }
}
