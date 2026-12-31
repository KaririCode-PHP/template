<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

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
        yield 'before a dash'          => ['ms', '-word:ofe|u|https://example.org/a.docx'];
        yield 'before a plus sign'     => ['git', '+ssh://example.org'];
        yield 'before a dot'           => ['a', '.b:c'];
        yield 'before a digit'         => ['h', '323:example.org'];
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

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: string}> template, context, expected */
    public static function schemesThatTheTemplateWritesInPart(): iterable
    {
        yield 'dash between'    => ['<a href="{{ a }}-{{ b }}">', ['a' => 'ms', 'b' => 'word:x'], '<a href="ms-">'];
        yield 'letter between'  => ['<a href="{{ a }}s{{ b }}">', ['a' => 'java', 'b' => 'cript:alert(1)'], '<a href="javas">'];
        yield 'text before'     => ['<iframe src="data{{ b }}">', ['b' => ':text/html,<script>alert(1)</script>'], '<iframe src="data">'];
        yield 'without quotes'  => ['<a href=java{{ b }}>', ['b' => 'script:alert(1)'], '<a href=java>'];
        yield 'text of a part'  => ['<a href="{% if a %}java{% endif %}{{ b }}">', ['a' => true, 'b' => 'script:alert(1)'], '<a href="java">'];
        yield 'no colon'        => ['<a href="page{{ b }}.html">', ['b' => 2], '<a href="page2.html">'];
        yield 'behind a slash'  => ['<a href="a/{{ b }}">', ['b' => 'c:d'], '<a href="a/c:d">'];
        yield 'behind a query'  => ['<a href="a?{{ b }}">', ['b' => 'c:d'], '<a href="a?c:d">'];
    }

    /** @param array<string, mixed> $data */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('schemesThatTheTemplateWritesInPart')]
    public function aValueCompletesNoSchemeThatTheTemplateStarts(string $template, array $data, string $expected): void
    {
        self::assertSame($expected, $this->render($template, $data));
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: string}> template, context, expected */
    public static function urlsAfterUnwrittenText(): iterable
    {
        yield 'else'                   => ['<a href="{% if u %}/profile{% else %}{{ v }}{% endif %}">', [], '<a href="">'];
        yield 'elseif'                 => ['<a href="{% if u %}/profile{% elseif w %}{{ v }}{% endif %}">', ['w' => true], '<a href="">'];
        yield 'else of a loop'         => ['<a href="{% for s in list %}/{{ s }}{% else %}{{ v }}{% endfor %}">', [], '<a href="">'];
        yield 'after a condition'      => ['<a href="{% if u %}/x{% endif %}{{ v }}">', [], '<a href="">'];
        yield 'after a nested one'     => ['<a href="{% if w %}{% if u %}/x{% endif %}{% else %}/y{% endif %}{{ v }}">', ['w' => true], '<a href="">'];
        yield 'after an empty loop'    => ['<a href="{% for s in list %}/{{ s }}{% endfor %}{{ v }}">', [], '<a href="">'];
        yield 'first item of a loop'   => ['<a href="{% for s in list %}{{ s }}/{% endfor %}">', ['list' => ['javascript:alert(1)', 'b']], '<a href="/b/">'];
        yield 'only a space written'   => ['<a href="{% if w %} {% endif %}{{ v }}">', ['w' => true], '<a href=" ">'];
        yield 'after a capture'        => ['<a href="{% set x %}/{% endset %}{{ v }}">', [], '<a href="">'];
        yield 'in a capture after a condition' => ['<a href="{% if u %}/x{% endif %}{% set s %}{{ v }}{% endset %}{{ s }}">', [], '<a href="">'];
        yield 'in a capture, written raw' => ['<a href="{% if u %}/x{% endif %}{% set s %}{{ v }}{% endset %}{!! s !!}">', [], '<a href="">'];
        yield 'unquoted else'          => ['<a href={% if u %}/x{% else %}{{ v }}{% endif %}>', [], '<a href=>'];
        yield 'unquoted, after it'     => ['<a href={% if u %}/x{% endif %}{{ v }}>', [], '<a href=>'];
        yield 'value ends in branches' => ['<a href="{% if u %}/x"{% else %}{{ v }}"{% endif %}>', [], '<a href="">'];
        yield 'value opened in both'   => ['{% if u %}<a href="/a{% else %}<a href="{% endif %}{{ v }}">', [], '<a href="">'];
        yield 'name chosen, first'     => ['<a {% if w %}href{% else %}data-href{% endif %}="{{ v }}">', ['w' => true], '<a href="">'];
        yield 'name chosen, last'      => ['<a {% if u %}data-href{% else %}href{% endif %}="{{ v }}">', [], '<a href="">'];
        yield 'next attribute'         => ['<a title="{% if u %}/a{% endif %}" href="{{ v }}">', [], '<a title="" href="">'];
        yield 'next URL, in a branch'  => ['<a ping="{% if w %}/x{# c #}" href="{% endif %}{{ v }}">', ['w' => true], '<a ping="/x" href="">'];
        yield 'next URL, after an output' => ['<a ping="{% if w %}/x{{ u }}" href="{% else %}/y{% endif %}{{ v }}">', ['w' => true], '<a ping="/x" href="">'];
        yield 'text of the round before' => ['{% for i in [1, 2] %}<a href="{% if i == 1 %}/x{% endif %}{{ v }}">{% endfor %}', [], '<a href="/xjavascript:alert(1)"><a href="">'];
        yield 'second of two URLs'     => ['<a href="/x{% if w %}"><a href="{% endif %}{% if u %}/y/{% endif %}{{ v }}">', ['w' => true], '<a href="/x"><a href="">'];
        yield 'element with t:if'      => ["<a href=\"<b t:if='u'>/</b>{{ v }}\">", [], '<a href="">'];
        yield 'element with t:foreach' => ["<a href=\"<b t:foreach='list as s'>/</b>{{ v }}\">", [], '<a href="">'];
    }

    /** @param array<string, mixed> $context */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('urlsAfterUnwrittenText')]
    public function aBranchThatIsNotWrittenDoesNotCompleteAUrl(string $template, array $context, string $expected): void
    {
        $data = ['v' => 'javascript:alert(1)', 'u' => null, 'w' => null, 'list' => [], ...$context];

        self::assertSame($expected, $this->render($template, $data));
        self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', $data)->output);
    }

    /** @return iterable<string, array{0: string, 1: string}> the body of a loop that starts in a URL, what each round writes */
    public static function urlsThatALoopStartsAgain(): iterable
    {
        yield 'text'                      => ['{{ v }}">x</a><a href="', '">x</a><a href="'];
        yield 'raw output'                => ['{{ v }}">x</a>{!! next !!}', '">x</a><a href="'];
        yield 'raw output of a condition' => ['{{ v }}">x</a>{% if v %}{!! next !!}{% endif %}', '">x</a><a href="'];
        yield 'macro'                     => ['{{ v }}">x</a>{{ next() }}', '">x</a><a href="'];
        yield 'runtime include'           => ['{{ v }}">x</a>{% include file %}', '">x</a><a href="'];
        yield 'capture'                   => ['{{ v }}">x</a>{% set s %}<a href="{% endset %}{!! s !!}', '">x</a><a href="'];
        yield 'capture that ends the URL' => ['{{ v }}/x{% set s %}">x</a><a href="{% endset %}{!! s !!}', '/x">x</a><a href="'];
        yield 'URL that ends in a branch' => ['{{ v }}{% if v %}/x{% endif %}">x</a>{!! next !!}', '/x">x</a><a href="'];
        yield 'loop in a loop'            => ['{% for j in [1, 2] %}{{ v }}">x</a>{!! next !!}{% endfor %}', '">x</a><a href="">x</a><a href="'];
        yield 'text in the URL before it' => ['{{ v }}/x{{ v }}">x</a>{!! next !!}', '/xjavascript:alert(1)">x</a><a href="'];
        yield 'raw output in the URL'     => ['{{ v }}/x{!! other !!}', '/x">x</a><a href="'];
        yield 'printed after its text'    => ['{{ v }}{% if v %}/x{% endif %}{% if v %}{!! other !!}{% endif %}', '/x">x</a><a href="'];
    }

    /** Text counts as the start of a URL only while that URL is written: a later round may start another one. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('urlsThatALoopStartsAgain')]
    public function eachUrlThatALoopStartsIsChecked(string $body, string $round): void
    {
        $template = "{% macro next() %}<a href=\"{% endmacro %}<a href=\"{% for i in [1, 2, 3] %}{$body}{% endfor %}";
        $data     = ['v' => 'javascript:alert(1)', 'next' => '<a href="', 'other' => '">x</a><a href="', 'file' => 'next'];
        $engine   = $this->engine(['main' => $template, 'next' => '<a href="'], options: new EngineOptions(optimize: false));

        self::assertSame('<a href="' . str_repeat($round, 3), $this->render($template, $data, ['next' => '<a href="']));
        self::assertSame('<a href="' . str_repeat($round, 3), $engine->render('main', $data)->output);
    }

    /** @return iterable<string, array{0: string, 1: string}> quote, raw output that ends the value and starts another URL */
    public static function rawOutputsThatEndAUrl(): iterable
    {
        yield 'double quote'    => ['"', '" src="'];
        yield 'single quote'    => ["'", "' src='"];
        yield 'space'           => ['', ' src='];
        yield 'tab'             => ['', "\tsrc="];
        yield 'line feed'       => ['', "\nsrc="];
        yield 'carriage return' => ['', "\rsrc="];
        yield 'form feed'       => ['', "\fsrc="];
        yield 'end of the tag'  => ['', '><img/src='];
    }

    /** On some renders the loop stands between two attributes: there a raw output starts a URL without the end of a value. */
    #[Test]
    #[Group('fail-closed')]
    public function aRawOutputBetweenTwoAttributesInALoopMayStartAUrl(): void
    {
        $template = '<img {% if title %}title="a" src="{% endif %}{% for item in list %}{{ item }}/x {!! raw !!}{% endfor %}';
        $page     = $this->render($template, ['title' => false, 'list' => ['a', 'javascript:alert(1)'], 'raw' => 'src=']);

        self::assertSame('<img a/x src=/x src=', $page);
    }

    /** Nobody reads what a raw output writes, but only these characters end a value: after one of them another URL may start. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('rawOutputsThatEndAUrl')]
    public function aRawOutputThatEndsAUrlInALoopMayStartAnother(string $quote, string $raw): void
    {
        $template = "<img src={$quote}{% for item in list %}{{ item }}/x{!! raw !!}{% endfor %}/{$quote}>";
        $page     = $this->render($template, ['list' => ['a', 'javascript:alert(1)', 'b'], 'raw' => $raw]);

        self::assertSame("<img src={$quote}a/x{$raw}/x{$raw}b/x{$raw}/{$quote}>", $page);
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: string}> template, context, expected */
    public static function urlsAfterWrittenText(): iterable
    {
        yield 'after a condition'     => ['<a href="{% if u %}/x/{% endif %}{{ v }}">', ['u' => true], '<a href="/x/item:5">'];
        yield 'after a nested one'    => ['<a href="{% if w %}{% if u %}/x/{% endif %}{% else %}/y/{% endif %}{{ v }}">', [], '<a href="/y/item:5">'];
        yield 'after a loop'          => ['<a href="{% for s in list %}/{{ s }}{% endfor %}/{{ v }}">', ['list' => ['a']], '<a href="/a/item:5">'];
        yield 'raw output in a loop'  => ['<a href="{% for s in list %}/{!! s !!}{% endfor %}{{ v }}">', ['list' => ['a', 'b']], '<a href="/a/bitem:5">'];
        yield 'in a URL or a comment' => ['{% if w %}<!-- {% endif %}<a href="{% for s in list %}/{{ s }}{% endfor %} {{ v }}">', ['list' => ['a']], '<a href="/a item:5">'];
        yield 'in a URL or a text'    => ['{% if u %}<a href="{% endif %}{% for s in list %}/{{ s }}{% endfor %}{{ v }}', ['u' => true, 'list' => ['a']], '<a href="/aitem:5'];
        yield 'later item of a loop'  => ['<a href="{% for s in list %}{{ s }}/{% endfor %}">', ['list' => ['a', 'item:5']], '<a href="a/item:5/">'];
        yield 'written by loop.first' => ['<a href="{% for s in list %}{% if loop.first %}/{% endif %}{{ s }}{% endfor %}">', ['list' => ['a', 'item:5']], '<a href="/aitem:5">'];
        yield 'plain attribute'       => ['<a class="{% if u %}btn {% endif %}{{ v }}">', [], '<a class="item:5">'];
        yield 'after two nested ones' => ['<a href="{% if w %}{% if u %}/x/{% else %}/y/{% endif %}{% endif %}{{ v }}">', ['w' => true], '<a href="/y/item:5">'];
        yield 'beside a nested one'   => ['<a href="{% if u %}/x/{% else %}{% if w %}{% endif %}{% endif %}{{ v }}">', ['u' => true], '<a href="/x/item:5">'];
        yield 'second of two URLs'    => ['<a href="/x{% if u %}"><a href="{% endif %}{% if w %}/y/{% endif %}{{ v }}">', ['u' => true, 'w' => true], '<a href="/x"><a href="/y/item:5">'];
        yield 'spaces in a loop'      => ['<a href="{% for s in list %} {{ s }}/{% endfor %}">', ['list' => ['a', 'item:5']], '<a href=" a/ item:5/">'];
        yield 'without quotes'        => ['<a href={% if u %}/x/{% endif %}{{ v }}>', ['u' => true], '<a href=/x/item&#x3a;5>'];
        yield 'after a capture'       => ['{% set s %}<a href="{% endset %}{!! s !!}{% if u %}/x/{% endif %}{{ v }}">', ['u' => true], '<a href="/x/item:5">'];
        yield 'opened by a branch'    => ['{% if u %}<a href="/x/{% else %}<a href="{% endif %}{% if u %}{{ v }}">{% endif %}', ['u' => true], '<a href="/x/item:5">'];
        yield 'around a macro'        => ['{% if u %}<a href="{% endif %}{% for s in list %}/{{ s }}{% endfor %}{% macro m() %}<a href="">{% endmacro %}{{ v }}">', ['u' => true, 'list' => ['a']], '<a href="/aitem:5">'];
        yield 'element with t:if'     => ["<a href=\"<b t:if='u'>/</b>{{ v }}\">", ['u' => true], '<a href="<b>/</b>item:5">'];
        yield 'element with t:foreach' => ["<a href=\"<b t:foreach='list as s'>/</b>{{ v }}\">", ['list' => ['a']], '<a href="<b>/</b>item:5">'];
    }

    /** @param array<string, mixed> $context */
    #[Test]
    #[DataProvider('urlsAfterWrittenText')]
    public function aBranchThatIsWrittenCompletesTheUrl(string $template, array $context, string $expected): void
    {
        $data = ['v' => 'item:5', 'u' => null, 'w' => null, 'list' => [], ...$context];

        self::assertSame($expected, $this->render($template, $data));
        self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', $data)->output);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> template, value, expected */
    public static function markupThatABrowserReadsInItsOwnWay(): iterable
    {
        $url  = 'javascript:alert(1)';
        $more = 'a onmouseover=alert(1)';
        $code = "\nalert(1)//";

        yield 'comment that ends at once'          => ['<!--> <a href="{{ v }}">', $url, '<!--> <a href="">'];
        yield 'comment that ends after a dash'     => ['<!---> <p title={{ v }}>', $more, '<!---> <p title=a&#x20;onmouseover&#x3d;alert&#x28;1&#x29;>'];
        yield 'comment with another end'           => ['<!-- a --!> <a href="{{ v }}">', $url, '<!-- a --!> <a href="">'];
        yield 'declaration'                        => ['<!x "> <a href="{{ v }}">', $url, '<!x "> <a href="">'];
        yield 'instruction'                        => ["<?x '> <a href='{{ v }}'>", $url, "<?x '> <a href=''>"];
        yield 'end tag without a name'             => ['</ "> <a href="{{ v }}">', $url, '</ "> <a href="">'];
        yield 'script inside an escaped one'       => ['<script><!-- <script></script> {{ v }} </script>', $code, '<script><!-- <script></script> "\nalert(1)\/\/" </script>'];
        yield 'text area with an open comment'     => ['<textarea><!-- </textarea><a href="{{ v }}">', $url, '<textarea><!-- </textarea><a href="">'];
        yield 'title with an open value'           => ['<title>a <b c="</title><a href="{{ v }}">', $url, '<title>a <b c="</title><a href="">'];
        yield 'vertical tab in a value'            => ["<p title=x\v{{ v }}>", $more, "<p title=x\va&#x20;onmouseover&#x3d;alert&#x28;1&#x29;>"];
        yield 'control character before a URL'     => ['<a href="&#2;{{ v }}">', $url, '<a href="&#2;">'];
        yield 'name of the element in a condition' => ['<{% if v %}a href="{{ v }}"{% else %}b{% endif %}>', $url, '<a href="">'];
        yield 'element chosen by a condition'      => ['<{% if v %}a{% else %}area{% endif %} href="{{ v }}">', $url, '<a href="">'];
        yield 'dash before the end of a comment'   => ['<!-- a -{{ w }}-> <a href="{{ v }}">', $url, '<!-- a --> <a href="">'];
        yield 'element that an output names'       => ['<{{ e }} href="{{ v }}">', $url, '<a href="">'];
        yield 'element that a raw output names'    => ['<{!! e !!} title={{ v }}>', $more, '<a title=a&#x20;onmouseover&#x3d;alert&#x28;1&#x29;>'];
        yield 'start of a name in an output'       => ['<{{ e }}rea title={{ w }} alt={{ v }}>', $more, '<area title="" alt=a&#x20;onmouseover&#x3d;alert&#x28;1&#x29;>'];
        yield 'handler of such an element'         => ['<{{ e }} onclick="f({{ v }})">', ')', '<a onclick="f(&quot;)&quot;)">'];
        yield 'style of such an element'           => ['</{{ e }}><{{ e }} style="{{ v }}">', 'a;b', '</a><a style="a\\00003Bb">'];
        yield 'attribute that an output names'     => ['<p {{ e }}="1 > 2" {{ e }}={{ v }}>', $more, '<p a="1 > 2" a=a&#x20;onmouseover&#x3d;alert&#x28;1&#x29;>'];
        yield 'URL after such an attribute'        => ['<b {{ e }} = "1 > 2" href="{{ v }}">', $url, '<b a = "1 > 2" href="">'];
        yield 'output right before a name'         => ['<b {{ w }}href="{{ v }}">', $url, '<b href="">'];
        yield 'output after a less-than sign'      => ['1 <{{ n }} <a title="{{ v }}">, <{{ n }}> {{ v }}', '"', '1 <2 <a title="&quot;">, <2> &quot;'];
        yield 'output in the name of an element'   => ['<h{{ n }} title="{{ v }}<script>{{ v }}">', '"', '<h2 title="&quot;<script>&quot;">'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('markupThatABrowserReadsInItsOwnWay')]
    public function markupIsReadAsABrowserReadsIt(string $template, string $value, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['v' => $value, 'w' => '', 'e' => 'a', 'n' => 2]));
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> template, value, expected */
    public static function markupAfterPrintedAttributes(): iterable
    {
        $url = 'javascript:alert(1)';

        yield 'text of a script'             => ['<script{!! a !!}>f({{ v }});</script>', ')', '<script b="c" >f(")");</script>'];
        yield 'text of a style'              => ['<style{!! a !!}>p { color: {{ v }}; }</style>', 'a;b', '<style b="c" >p { color: a\\00003Bb; }</style>'];
        yield 'URL'                          => ['<a{!! a !!}href="{{ v }}">', $url, '<a b="c" href="">'];
        yield 'URL without quotes'           => ['<a{!! a !!}href={{ v }} id="d">', $url, '<a b="c" href="" id="d">'];
        yield 'handler'                      => ['<a{!! a !!}onclick="f({{ v }})">', ')', '<a b="c" onclick="f(&quot;)&quot;)">'];
        yield 'style'                        => ['<p{!! a !!}style="{{ v }}">', 'a;b', '<p b="c" style="a\\00003Bb">'];
        yield 'value without quotes'         => ['<p{!! a !!}title={{ v }}>', 'a onmouseover=alert(1)', '<p b="c" title=a&#x20;onmouseover&#x3d;alert&#x28;1&#x29;>'];
        yield 'two outputs'                  => ['<a{{ w }}{!! a !!}href="{{ v }}">', $url, '<a b="c" href="">'];
        yield 'element that an output names' => ['<{{ e }}{!! a !!}href="{{ v }}">', $url, '<a b="c" href="">'];
    }

    /** An output right after the name of an element writes attributes. The element stays the one that the template shows. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('markupAfterPrintedAttributes')]
    public function anOutputRightAfterTheNameOfAnElementWritesAttributes(string $template, string $value, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['v' => $value, 'a' => ' b="c" ', 'w' => '', 'e' => 'a']));
    }

    #[Test]
    #[Group('fail-closed')]
    #[TestWith([''])]
    #[TestWith(['a'])]
    #[TestWith(['a --'])]
    public function aValueMayOrMayNotEndAComment(string $value): void
    {
        $rest = '> <a href="{{ v }}"> <p title="--> <a href="{{ v }}">';
        $page = "<!-- {$value}> <a href=\"\"> <p title=\"--> <a href=\"\">";
        $data = ['v' => 'javascript:alert(1)', 'w' => $value, 'file' => 'part'];

        self::assertSame($page, $this->render("<!-- {{ w }}{$rest}", $data));
        self::assertSame($page, $this->render("<!-- {% include file %}{$rest}", $data, ['part' => $value]));
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: string}> template, value, expected with the condition, without it */
    public static function markupThatAConditionLeavesOpen(): iterable
    {
        $url  = 'javascript:alert(1)';
        $more = 'a onmouseover=alert(1)';
        $bare = 'a&#x20;onmouseover&#x3d;alert&#x28;1&#x29;';

        yield 'name of the element, in one branch' => ['<a{% if x %}{% else %} b="c"{% endif %}href="{{ v }}">', $url, '<ahref="">', '<a b="c"href="">'];
        yield 'space after it, in one branch'      => ['<a{% if x %}{% else %} {% endif %}href="{{ v }}">', $url, '<ahref="">', '<a href="">'];
        yield 'slash after it, in one branch'      => ['<a{% if x %}{% else %}/{% endif %}href="{{ v }}">', $url, '<ahref="">', '<a/href="">'];
        yield 'space after it, in an empty loop'   => ['<a{% for i in [] %}{% else %} {% endfor %}href="{{ v }}">', $url, '<a href="">', '<a href="">'];
        yield 'prefix of the attribute'            => ['<img {% if x %}data-{% endif %}src="{{ v }}">', $url, '<img data-src="">', '<img src="">'];
        yield 'prefix of the attribute, in else'   => ['<img {% if x %}{% else %}data-{% endif %}src="{{ v }}">', $url, '<img src="">', '<img data-src="">'];
        yield 'end of the attribute before'        => ['<a b="{% if x %}" {% endif %}href="{{ v }}">', $url, '<a b="" href="">', '<a b="href="">'];
        yield 'quote before the value'             => ['<p title={% if x %}"{% endif %}{{ v }}{% if x %}"{% endif %}>', $more, "<p title=\"{$bare}\">", "<p title={$bare}>"];
        yield 'quote before a URL'                 => ['<a href={% if x %}"{% endif %}{{ v }}{% if x %}"{% endif %}>', $url, '<a href="">', '<a href=>'];
        yield 'value or the text of the tag'       => ['<p {% if x %}title="{% endif %}{{ v }}">', $more, "<p title=\"{$bare}\">", "<p {$bare}\">"];
        yield 'start of a comment'                 => ['{% if x %}<!-- {% endif %}<a href="{{ v }}">', $url, '<!-- <a href="">', '<a href="">'];
        yield 'end of a comment'                   => ['<!-- {% if x %}-->{% endif %}<a href="{{ v }}">', $url, '<!-- --><a href="">', '<!-- <a href="">'];
        yield 'end of a text area'                 => ['<textarea>{% if x %}</textarea>{% endif %}<a href="{{ v }}">', $url, '<textarea></textarea><a href="">', '<textarea><a href="">'];
        yield 'handler or URL'                     => ['<a {% if x %}onclick{% else %}href{% endif %}="{{ v }}">', $url, '<a onclick="&quot;javascript:alert(1)&quot;">', '<a href="&quot;javascript:alert(1)&quot;">'];
        yield 'text of a script or not'            => ['{% if x %}<script>{% endif %}f({{ v }}){% if x %}</script>{% endif %}', ')', '<script>f(")")</script>', 'f(")")'];
        yield 'text of a style or not'             => ['{% if x %}<style>{% endif %}{{ v }}{% if x %}</style>{% endif %}', 'a}b', '<style>a\\00007Db</style>', 'a\\00007Db'];
        yield 'capture inside the style'           => ['{% if x %}<style>{% endif %}{% set b %}{% if y %}<p title="{% endif %}</style>{{ v }}{% endset %}{{ v }}', 'a}b', '<style>a\\00007Db', 'a\\00007Db'];
        yield 'capture that ends in a value'       => ['{% if x %}<style>{% endif %}{% set b %}</style>{% if y %}<p title="{% endif %}{{ v }}{% endset %}{{ v }}', 'a}b', '<style>a\\00007Db', 'a\\00007Db'];
        yield 'style after two branches'           => ['{% if x %}a{% else %}b{% endif %}{% if x %}<style>{% endif %}{{ v }}', 'c}d', 'a<style>c\\00007Dd', 'bc\\00007Dd'];
        yield 'style after them, without it'       => ['{% if x %}a{% else %}b{% endif %}{% if not x %}<style>{% endif %}{{ v }}', 'c}d', 'ac\\00007Dd', 'b<style>c\\00007Dd'];
        yield 'reference that the branch begins'   => ['<a href="{% if x %}&#x{% endif %}20;{{ v }}">', $url, '<a href="&#x20;">', '<a href="20;">'];
        yield 'tag that a branch begins'           => ['{% if y %}<a href="/{% elseif x %}<a href="{% else %}<{% endif %}a href="{{ v }}">', $url, '<a href="a href="">', '<a href="">'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('markupThatAConditionLeavesOpen')]
    public function anOutputIsSafeAtEveryPlaceThatAConditionLeavesItAt(string $template, string $value, string $with, string $without): void
    {
        foreach ([$with => true, $without => null] as $expected => $condition) {
            $data = ['v' => $value, 'x' => $condition, 'y' => null];

            self::assertSame($expected, $this->render($template, $data));
            self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', $data)->output);
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> template, value, expected */
    public static function markupThatACaptureLeavesOpen(): iterable
    {
        $url  = 'javascript:alert(1)';
        $more = 'a onmouseover=alert(1)';

        yield 'script'                     => ['{% set s %}<script>{% endset %}{!! s !!}f({{ v }});</script>{{ v }}', ')', '<script>f(")");</script>)'];
        yield 'script, not written raw'    => ['{% set s %}<script>{% endset %}{{ s|raw }}f({{ v }});</script>{{ v }}', ')', '"\\u003Cscript\\u003E"f(")");</script>)'];
        yield 'handler'                    => ['{% set s %}<a onclick="f({% endset %}{!! s !!}{{ v }})">', ')', '<a onclick="f(&quot;)&quot;)">'];
        yield 'style'                      => ['{% set s %}<p style="{% endset %}{!! s !!}{{ v }}">', 'a;b', '<p style="a\\00003Bb">'];
        yield 'URL'                        => ['{% set s %}<a href="{% endset %}{!! s !!}{{ v }}">', $url, '<a href="">'];
        yield 'URL in a branch'            => ['{% set s %}<a href="{% endset %}{% if v %}{!! s !!}{{ v }}">{% endif %}', $url, '<a href="">'];
        yield 'URL in a loop'              => ['{% set s %}<a href="{% endset %}{% for i in [1, 2] %}{!! s !!}{{ v }}">{% endfor %}', $url, '<a href=""><a href="">'];
        yield 'URL, joined to a text'      => ["{% set s %}<a href=\"{% endset %}{!! '<b>' ~ s !!}{{ v }}\">", $url, '<b><a href="">'];
        yield 'value without quotes'       => ['{% set s %}<p title={% endset %}{!! s !!}{{ v }}>', $more, '<p title=a&#x20;onmouseover&#x3d;alert&#x28;1&#x29;>'];
        yield 'text after a second capture' => ['{% set s %}<script>{% endset %}{% set e %}</script>{% endset %}{!! s !!}f(1);{!! e !!}{{ v }}', ')', '<script>f(1);</script>)'];
        yield 'script that is written later' => ['{% set e %}</script>{% endset %}<script>{% set s %}</script>{% endset %}f({{ v }});{!! s !!}', ')', '<script>f(")");</script>'];
        yield 'script after a later capture' => ['<script>{% set s %}</script><{{ v }}{% endset %}f(1 < 2, "<b title=\'", {% set e %}/*\'>*/{% endset %}{{ v }});</script>', ')', '<script>f(1 < 2, "<b title=\'", ")");</script>'];
        yield 'script, opened where no condition did it'  => ['{% if x %}<script>{% endif %}{% set s %}{% if not x %}<script>{% endif %}{% endset %}{% if not x %}{!! s !!}f({{ v }});{% endif %}', ')', '<script>f(")");'];
        yield 'script, closed where a condition opened it' => ['{% if x %}<script>{% endif %}{% set s %}{% if x %}</script>{% else %}<script>{% endif %}{% endset %}{% if not x %}{!! s !!}f({{ v }});{% endif %}', ')', '<script>f(")");'];
        yield 'next URL, after one that a branch opened'  => ['{% set s %}{% if v %}<a href="{% else %}<a href={% endif %}{% endset %}{!! s !!}/x"><a href={{ v }}>', $url, '<a href="/x"><a href=>'];
        yield 'URL in the text of a branch'               => ['{% set s %}{% if v %}<a href="{% else %}<a href={% endif %}{% endset %}{!! s !!}/x <a href={{ v }}>', $url, '<a href="/x <a href=>'];
        yield 'next URL, after the text of a branch'      => ['<a href="{% if v %}/x{% endif %}{% set s %}"></a><a href="{% endset %}{!! s !!}{{ v }}">', $url, '<a href="/x"></a><a href="">'];
        yield 'URL under a condition that the capture changes' => ['{% if x %}<!-- {% endif %}{% set s %}<b title="{% set x = 1 %}{% endset %}{% if x %}<a href="{{ v }}">{% endif %}', $url, '<a href="">'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('markupThatACaptureLeavesOpen')]
    public function anOutputIsSafeAfterACaptureThatLeavesTheMarkupOpen(string $template, string $value, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['v' => $value]));
        self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', ['v' => $value])->output);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> template, expected with the condition, without it */
    public static function markupThatTheSameConditionCloses(): iterable
    {
        $link = '<a href="{{ v }}">{{ v }}</a>';
        $page = '<a href="/a b">/a b</a>';

        yield 'script'            => ["{% if x %}<script>{% endif %}f(1);{% if x %}</script>{% endif %}{$link}", "<script>f(1);</script>{$page}", "f(1);{$page}"];
        yield 'style'             => ["{% if x %}<style>{% endif %}b {}{% if x %}</style>{% endif %}{$link}", "<style>b {}</style>{$page}", "b {}{$page}"];
        yield 'comment'           => ["{% if x %}<!-- {% endif %}{$link}{% if x %} -->{% endif %}{$link}", "<!-- {$page} -->{$page}", $page . $page];
        yield 'quote'             => ["<p{% if x %} title=\"{% endif %}{% if x %}{{ v }}\"{% endif %}><script>f({{ v }})</script>", '<p title="/a b"><script>f("\/a b")</script>', '<p><script>f("\/a b")</script>'];
        yield 'name of the tag'   => ["<{% if x %}style{% else %}pre{% endif %}>b {}</{% if x %}style{% else %}pre{% endif %}>{$link}", "<style>b {}</style>{$page}", "<pre>b {}</pre>{$page}"];
        yield 'JavaScript string' => ['<script>let a = {% if x %}"{% endif %}1{% if x %}"{% endif %}; let b = {{ v }};</script>', '<script>let a = "1"; let b = "\/a b";</script>', '<script>let a = 1; let b = "\/a b";</script>'];
        yield 'its opposite'      => ["{% if not x %}<style>{% endif %}b {}{% if not x %}</style>{% endif %}{% if x %}<!--{% endif %}{% if not x %}{$link}{% endif %}", 'b {}<!--', "<style>b {}</style>{$page}"];
        yield 'opposite branches' => ["{% if x %}{% else %}<style>{% endif %}b {}{% if not x %}</style>{% endif %}{$link}", "b {}{$page}", "<style>b {}</style>{$page}"];
        yield 'negated test'      => ["{% if x is empty %}<style>{% endif %}b {}{% if x is not empty %}<p>{% else %}</style>{% endif %}{$link}", "b {}<p>{$page}", "<style>b {}</style>{$page}"];
        yield 'negated operator'  => ["{% if x not in [true] %}<style>{% endif %}b {}{% if x in [true] %}<p>{% else %}</style>{% endif %}{$link}", "b {}<p>{$page}", "<style>b {}</style>{$page}"];
        yield 'filter'            => ["{% if x|default(0) %}<style>{% endif %}b {}{% if x|default(0) %}</style>{% endif %}{$link}", "<style>b {}</style>{$page}", "b {}{$page}"];
        yield 'member'            => ["{% if u.a.b == x %}<style>{% endif %}b {}{% if u.a.b == x %}</style>{% endif %}{$link}", "b {}{$page}", "<style>b {}</style>{$page}"];
        yield 'number'            => ["{% if 1 %}<style>{% endif %}b {}{% if 1 %}</style>{% endif %}{% if x %}{$link}{% endif %}", "<style>b {}</style>{$page}", '<style>b {}</style>'];
        yield 'one of several'    => ["{% if v == 1 %}<script>{% elseif x %}<style>{% endif %}{% if v == 1 %}</script>{% elseif x %}</style>{% endif %}{$link}", "<style></style>{$page}", $page];
        yield 'inside another'    => ["{% if x %}<style>{% if x %}b {}{% else %}<p title=\"{% endif %}</style>{% endif %}{$link}", "<style>b {}</style>{$page}", $page];
        yield 'around a loop'     => ["{% if x %}<style>{% endif %}{% for i in [1, 2] %}b{{ i }} {}{% endfor %}{% if x %}</style>{% endif %}", '<style>b1 {}b2 {}</style>', 'b1 {}b2 {}'];
        yield 'within a loop'     => ["{% for i in [1, 2] %}{% if loop.first %}<style>{% endif %}b {}{% if loop.first %}</style>{% endif %}{% endfor %}{% if x %}{$link}{% endif %}", "<style>b {}</style>b {}{$page}", '<style>b {}</style>b {}'];
        yield 'around a variable' => ["{% if x %}<style>{% endif %}{% set y = 1 %}b {}{% if x %}</style>{% endif %}{$link}", "<style>b {}</style>{$page}", "b {}{$page}"];
        yield 'variable set before a loop' => ["{% set y = x %}{% if y %}<style>{% endif %}{% for i in [1] %}b {}{% endfor %}{% if y %}</style>{% endif %}{$link}", "<style>b {}</style>{$page}", "b {}{$page}"];
        yield 'element with a directive'   => ["{% if x %}<style>{% endif %}<b t:foreach=\"[1] as i\">b {}</b>{% if x %}</style>{% endif %}{$link}", "<style><b>b {}</b></style>{$page}", "<b>b {}</b>{$page}"];
    }

    #[Test]
    #[DataProvider('markupThatTheSameConditionCloses')]
    public function aConditionClosesWhatItOpened(string $template, string $with, string $without): void
    {
        foreach ([$with => true, $without => null] as $expected => $condition) {
            $data = ['v' => '/a b', 'x' => $condition];

            self::assertSame($expected, $this->render($template, $data));
            self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', $data)->output);
        }
    }

    #[Test]
    public function aConditionAroundAnInlinedPartialClosesWhatItOpened(): void
    {
        $template = '{% if x %}<style>{% endif %}{% include "css" %}{% if x %}</style>{% endif %}<a href="{{ v }}">';
        $partials = ['css' => '{% set z = 1 %}b {}'];

        self::assertSame('<style>b {}</style><a href="/a b">', $this->render($template, ['v' => '/a b', 'x' => true], $partials));
        self::assertSame('b {}<a href="/a b">', $this->render($template, ['v' => '/a b', 'x' => false], $partials));
    }

    /** @return iterable<string, array{string}> what the partial is given */
    public static function variablesOfAPartial(): iterable
    {
        yield 'some of its own' => ['with {"x": 1}'];
        yield 'none'            => ['only'];
        yield 'set in it'       => [''];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('variablesOfAPartial')]
    public function aConditionInAPartialMayBeAnotherOne(string $variables): void
    {
        $template = '{% if x %}<style>{% endif %}{% include "end" ' . $variables . ' %}';
        $partial  = ($variables === '' ? '{% set x = 1 %}' : '') . '{% if x %}</style>{% endif %}{{ v }}';

        $this->expectException(CompilationException::class);
        $this->expectExceptionMessageMatches('/^\[TM_7070] Output whose place in the markup depends on a condition/');

        $this->render($template, ['v' => 'a', 'x' => null], ['end' => $partial]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aVariableHasItsOldValueAfterAPartial(): void
    {
        $template = '{% include "start" %}{% if x %}</style>{% endif %}{{ v }}';
        $partial  = '{% set x = 1 %}{% if x %}<style>{% endif %}';

        $this->expectException(CompilationException::class);
        $this->expectExceptionMessageMatches('/^\[TM_7070] Output whose place in the markup depends on a condition/');

        $this->render($template, ['v' => 'a', 'x' => null], ['start' => $partial]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aVariableHasTheValueThatASlotGaveIt(): void
    {
        $template = '{% if x %}<!--{% endif %}<x-card>{% set x = y %}</x-card>{% if x %}-->{% endif %}<p title="--><style>';
        $engine   = $this->engine(['open' => $template, 'main' => "{$template}{{ v }}", 'card' => '{% slot default %}{% endslot %}']);
        $engine->addComponentTemplate('card', 'card');

        // The comment stays open, so the value of the title ends it and the style sheet starts.
        self::assertSame('<!--<p title="--><style>', $engine->render('open', ['x' => true, 'y' => null])->output);

        $this->expectException(CompilationException::class);
        $this->expectExceptionMessageMatches('/^\[TM_7070] Output whose place in the markup depends on a condition/');

        $engine->render('main', ['v' => 'a', 'x' => true, 'y' => null]);
    }

    /** @return iterable<string, array{0: string, 1: string}> template, expected */
    public static function conditionsThatALoopChanges(): iterable
    {
        $body = '{% if x %}f({{ v }});{% else %}{{ v }}{% endif %}';
        $page = '<script>f(")");")"';

        yield 'variable set in the body'       => ["{% if x %}<script>{% endif %}{% for i in [1, 2] %}{$body}{% set x = false %}{% endfor %}", $page];
        yield 'variable set by a capture'      => ['{% if y %}{% else %}<script>{% endif %}{% for i in [1, 2] %}{% if y %}{{ v }}{% else %}f({{ v }});{% endif %}{% set y %}1{% endset %}{% endfor %}', $page];
        yield 'variable set in a capture'      => ["{% if x %}<script>{% endif %}{% for i in [1, 2] %}{$body}{% set y %}{% set x = false %}{% endset %}{% endfor %}", $page];
        yield 'variable set in a branch'       => ["{% if x %}<script>{% endif %}{% for i in [1, 2] %}{$body}{% if i == 1 %}{% set x = false %}{% endif %}{% endfor %}", $page];
        yield 'variable set in a block'        => ["{% if x %}<script>{% endif %}{% for i in [1, 2] %}{$body}{% block b %}{% set x = false %}{% endblock %}{% endfor %}", $page];
        yield 'condition on another one'       => ["{% if not x %}{% else %}<script>{% endif %}{% for i in [1, 2] %}{$body}{% set x = not x %}{% endfor %}", $page];
        yield 'loop around the condition'      => ["{% for j in [1] %}{% if x %}<script>{% endif %}{% for i in [1, 2] %}{$body}{% set x = false %}{% endfor %}{% endfor %}", $page];
        yield 'element that t:foreach repeats' => ["{% if x %}<script>{% endif %}<b t:foreach=\"[1, 2] as i\">{$body}{% set x = false %}</b>", '<script><b>f(")");</b><b>")"</b>'];
        yield 'attribute that t:foreach repeats' => ['{% if x %}<style>{% endif %}<b t:foreach="[1, 2] as i" {% if x %}title="{{ v }}"{% else %}title="{{ v }}"{% endif %}{% set x = false %}></b>', '<style><b title="\\000029"></b><b title="\\000029"></b>'];
    }

    /** The body of a loop is compiled once, so what a condition was before the loop holds in it only while no round changes the condition. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('conditionsThatALoopChanges')]
    public function aConditionThatALoopChangesMayBeAnotherOneInTheNextRound(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['v' => ')', 'x' => true]));
        self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', ['v' => ')', 'x' => true])->output);
    }

    /** @return iterable<string, array{0: string}> */
    public static function outputsThatNoEscapingFits(): iterable
    {
        yield 'document or URL'        => ['<iframe {% if x %}srcdoc{% else %}src{% endif %}="{{ v }}">'];
        yield 'script or attribute'    => ["{% if x %}<script>{% else %}<p title=\"{% endif %}\n{{ v }}"];
        yield 'script or style'        => ['<{% if x %}script{% else %}style{% endif %}>{{ v }}'];
        yield 'script or text'         => ['<{% if x %}script{% else %}pre{% endif %}>{{ v }}'];
        yield 'style or text'          => ['<{% if x %}style{% else %}pre{% endif %}>{{ v }}'];
        yield 'style or attribute'     => ['<p {% if x %}{% else %}data-{% endif %}style="{{ v }}">'];
        yield 'handler or attribute'   => ['<p {% if x %}data-{% endif %}onclick="f({{ v }})">'];
        yield 'handler or style'       => ['<p {% if x %}onclick{% else %}style{% endif %}="{{ v }}">'];
        yield 'handler or name in a tag' => ['<a{% if x %}{% else %} {% endif %}onclick="f({{ v }})">'];
        yield 'handler or value without quotes' => ['<a{% for i in [x] %} class={{ i }}{% endfor %}onclick="f({{ v }})">'];
        yield 'script or name in a tag' => ['{% if x %}<script>{% else %}<p {% endif %}{{ v }}'];
        yield 'variable set in between' => ["{% if x %}<style>{% endif %}\n{% set x = 1 %}{% if x %}</style>{% endif %}{{ v }}"];
        yield 'variable set by a loop' => ['{% if x %}<style>{% endif %}{% for x in [1] %}{% if x %}</style>{% endif %}{{ v }}{% endfor %}'];
        yield 'variable set later in a loop' => ['{% if x %}<style>{% endif %}{% for i in [1] %}{% if x %}</style>{% endif %}{{ v }}{% set x = 1 %}{% endfor %}'];
        yield 'variable set later in an element with t:foreach' => ['{% if x %}<style>{% endif %}<p t:foreach="[1] as i">{% if x %}</style>{% endif %}{{ v }}{% set x = 1 %}</p>'];
        yield 'variable of a loop, after it' => ['{% for x in [1] %}{% if x %}<style>{% endif %}{% endfor %}{% if x %}</style>{% endif %}{{ v }}'];
        yield 'variable set in a loop, after it' => ['{% for i in [1] %}{% set x = 1 %}{% if x %}<style>{% endif %}{% endfor %}{% if x %}</style>{% endif %}{{ v }}'];
        yield 'function'               => ['{% if max(x, 0) %}<style>{% endif %}{% if max(x, 0) %}</style>{% endif %}{{ v }}'];
        yield 'method'                 => ['{% if x.y() %}<style>{% endif %}{% if x.y() %}</style>{% endif %}{{ v }}'];
        yield 'macro'                  => ['{% macro m() %}{% endmacro %}{% if m() == "" %}<style>{% endif %}{% if m() == "" %}</style>{% endif %}{{ v }}'];
        yield 'variable set in a capture' => ['{% if x %}<style>{% endif %}{% set y %}{% set x = 1 %}{% endset %}{% if x %}</style>{% endif %}{{ v }}'];
        yield 'variable set by a capture' => ['{% if x %}<style>{% endif %}{% set x %}1{% endset %}{% if x %}</style>{% endif %}{{ v }}'];
        yield 'value of t:foreach'              => ['{% if x %}<style>{% endif %}<p t:foreach="[1] as x">{% if x %}</style>{% endif %}{{ v }}</p>'];
        yield 'key of t:foreach'                => ['{% if x %}<style>{% endif %}<p t:foreach="[1] as x => i">{% if x %}</style>{% endif %}{{ v }}</p>'];
        yield 'loop of t:foreach'               => ['{% for i in [1] %}{% if loop.first %}<style>{% endif %}<p t:foreach="[1] as j">{% if loop.first %}</style>{% endif %}{{ v }}</p>{% endfor %}'];
        yield 'script or a tag that an output names' => ['1 <{{ v }}<script>{{ v }}'];
        yield 'script or a value in such a tag' => ['1 <{{ v }} b="<script>{{ v }}'];
        yield 'script or a later part of such a value' => ['1 <{{ v }} b="{{ v }}<script>{{ v }}'];
        yield 'script or text after a value without quotes' => ['1 <{{ v }} b=c{{ v }}<script>{{ v }}'];
        yield 'script or text after such a value that may be empty' => ['1 <{{ v }} b={{ v }}<script>{{ v }}'];
        yield 'script or text after a comment in place of a value' => ['1 <{{ v }} b={# c #}<script>{{ v }}'];
        yield 'script or such a tag of one branch' => ['{% if x %}<p {% else %}<{{ v }} {% endif %}<script>{{ v }}'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('outputsThatNoEscapingFits')]
    public function anOutputThatNoEscapingFitsFailsCompilation(string $template): void
    {
        try {
            $this->render($template, ['v' => 'a', 'x' => null]);
            self::fail("Compiled: {$template}");
        } catch (CompilationException $exception) {
            self::assertSame(TmCode::UnsafeOutputPosition, $exception->errorCode);
            self::assertStringContainsString('Output whose place in the markup depends on a condition or on another output', $exception->getMessage());
            self::assertSame(1 + substr_count((string) strstr($template, '{{', true), "\n"), $exception->position?->line);
        }

        self::assertSame(
            $this->render(str_replace('{{ v }}', 'a', $template), ['x' => null]),
            $this->render(str_replace('{{ v }}', '{!! v !!}', $template), ['v' => 'a', 'x' => null]),
        );
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> the document in `srcdoc`, what an output and a raw output write */
    public static function documentsInAnAttribute(): iterable
    {
        $text = '&#x26;&#x23;039&#x3b;&#x26;quot&#x3b;&#x26;gt&#x3b;&#x26;lt&#x3b;b&#x26;gt&#x3b;&#x26;amp&#x3b;quot&#x3b;';
        $safe = '&#x27;&#x22;&#x3e;&#x3c;b&#x3e;&#x26;quot&#x3b;';

        yield 'whole document'         => ['{{ v }}', $text, $safe];
        yield 'text'                   => ['<p>{{ v }}</p>', $text, $safe];
        yield 'text, by references'    => ['&lt;p&gt;{{ v }}&lt;/p&gt;', $text, $safe];
        yield 'text after a script'    => ['<script>f()</script>{{ v }}', $text, $safe];
        yield 'text of a title'        => ['<title>{{ v }}</title>', $text, $safe];
        yield 'text after a condition' => ['{% if v %}<b>{% endif %}{{ v }}', $text, $safe];
        yield 'quoted value'           => ["<p title='{{ v }}'>a</p>", $text, $text];
        yield 'quotes by references'   => ['<p title=&quot;{{ v }}&quot;>a</p>', $text, $text];
        yield 'later part of a URL'    => ["<a href='/{{ v }}'>a</a>", $text, $text];
        yield 'after a reference'      => ["<a href='/?a&amp;{{ v }}'>a</a>", $text, $text];
    }

    /** The browser reads the references of the attribute, and then the document in it: the value stays where it is in both. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('documentsInAnAttribute')]
    public function anOutputInADocumentOfAnAttributeStaysWhereItIs(string $document, string $text, string $safe): void
    {
        $value    = '\'"><b>&quot;';
        $template = "<iframe srcdoc=\"{$document}\"></iframe>";
        $page     = str_replace('{% if v %}<b>{% endif %}', '<b>', $template);

        self::assertSame(str_replace('{{ v }}', $text, $page), $this->render($template, ['v' => $value]));
        self::assertSame(str_replace('{{ v }}', $safe, $page), $this->render($template, ['v' => new SafeString($value)]));
        self::assertSame(str_replace('{{ v }}', $value, $page), $this->render(str_replace('{{ v }}', '{!! v !!}', $template), ['v' => $value]));
    }

    /** The browser would decode `&quot` before it reads the document, and the quote would end the value there. */
    #[Test]
    #[Group('fail-closed')]
    public function aValueCompletesNoReferenceInADocumentOfAnAttribute(): void
    {
        self::assertSame(
            "<iframe srcdoc=\"<a href='/?a=1&amp;quot&#x20;b'>&amp;quot&#x20;b;</a>\"></iframe>",
            $this->render("<iframe srcdoc=\"<a href='/?a=1&{{ v }}'>&{{ v }};</a>\"></iframe>", ['v' => 'quot b']),
        );
    }

    /** @return iterable<string, array{0: string}> the document in `srcdoc` */
    public static function documentsWhereNoEscapingFits(): iterable
    {
        yield 'script'                     => ['<script>f({{ v }})</script>'];
        yield 'script, by references'      => ['&lt;script&gt;f({{ v }})&lt;/script&gt;'];
        yield 'script that a branch opens' => ['{% if x %}<script>{% endif %}f({{ v }})'];
        yield 'handler'                    => ["<a onclick='f({{ v }})'>a</a>"];
        yield 'style sheet'                => ['<style>b { color: {{ v }} }</style>'];
        yield 'style'                      => ["<b style='color: {{ v }}'>a</b>"];
        yield 'URL'                        => ["<a href='{{ v }}'>a</a>"];
        yield 'URL after a condition'      => ["<a href='{% if x %}/{% endif %}{{ v }}'>a</a>"];
        yield 'value without quotes'       => ['<b title={{ v }}>a</b>'];
        yield 'name of an attribute'       => ['<b {{ v }}>a</b>'];
        yield 'name of an element'         => ['<{{ v }}>a'];
        yield 'comment'                    => ['<!-- {{ v }} -->'];
        yield 'document in it'             => ["<iframe srcdoc='{{ v }}'></iframe>"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('documentsWhereNoEscapingFits')]
    public function anOutputInADocumentOfAnAttributeWhereNoEscapingFitsFailsCompilation(string $document): void
    {
        $template = "<p>\n<iframe srcdoc=\"{$document}\"></iframe>";

        try {
            $this->render($template, ['v' => 'a', 'x' => null]);
            self::fail("Compiled: {$document}");
        } catch (CompilationException $exception) {
            self::assertSame(TmCode::UnsafeOutputPosition, $exception->errorCode);
            self::assertStringContainsString('Output inside srcdoc, but neither in the text of its document nor in a quoted value of a plain attribute', $exception->getMessage());
            self::assertSame(2, $exception->position?->line);
        }

        self::assertSame(
            $this->render(str_replace('{{ v }}', 'a', $template), ['x' => null]),
            $this->render(str_replace('{{ v }}', '{!! v !!}', $template), ['v' => 'a', 'x' => null]),
        );
    }

    /** @return iterable<string, array{0: string, 1: string}> template, page with `V` for the value */
    public static function referencesThatAValueCouldComplete(): iterable
    {
        yield 'start of a URL'            => ['<a href="&{{ v }}">', '<a href="&amp;V">'];
        yield 'after an empty output'     => ['<a href="{{ x }}&{{ v }}">', '<a href="&amp;V">'];
        yield 'after a space'             => ["<form action=' &{{ v }}'>", "<form action=' &amp;V'>"];
        yield 'before a raw output'       => ['<a href="{{ x }}&{!! x !!}{{ v }}">', '<a href="&amp;V">'];
        yield 'before a comment'          => ['<a href="&{# c #}{{ v }}">', '<a href="&amp;V">'];
        yield 'animation'                 => ['<animate to="&{{ v }}">', '<animate to="&amp;V">'];
        yield 'before a condition'        => ['<a href="{{ x }}&{% if v %}{{ v }}{% endif %}{{ v }}">', '<a href="&amp;VV">'];
        yield 'before one without effect' => ['<a href="{{ x }}&{% if x %}{{ v }}{% endif %}{{ v }}">', '<a href="&amp;V">'];
        yield 'in a branch'               => ['<a href="{{ x }}{% if v %}&{{ v }}{% endif %}">', '<a href="&amp;V">'];
        yield 'of a branch'               => ['<a href="{{ x }}{% if x %}?{% else %}&{% endif %}{{ v }}">', '<a href="&amp;V">'];
        yield 'after a branch'            => ['<a href="{% if x %}/{% endif %}&{{ v }}">', '<a href="&amp;V">'];
        yield 'before a set block'        => ['<a href="{{ x }}&{% set s %}{{ v }}{% endset %}b">{{ s }}', '<a href="&amp;b">V'];
        yield 'before spaceless content'  => ['<a href="{{ x }}&{% spaceless %} {{ v }}{% endspaceless %}">', '<a href="&amp;V">'];
        yield 'before a loop'             => ['<a href="{{ x }}&{% for i in [1, 2] %}{{ v }}{% endfor %}">', '<a href="&amp;VV">'];
        yield 'in a loop'                 => ['<a href="{% for i in [1, 2] %}&{{ v }}{% endfor %}">', '<a href="&amp;V&amp;V">'];
        yield 'of the round before'       => ['<a href="{% for i in [x, v] %}{{ i }}&{% endfor %}">', '<a href="&amp;V&amp;">'];
        yield 'of a branch in that round' => ['<a href="{% for i in [x, v] %}{{ i }}{% if i == x %}&{% endif %}{% endfor %}">', '<a href="&amp;V">'];
        yield 'reference that has ended'  => ['<a href="&amp;{{ v }}">', '<a href="&amp;V">'];
        yield 'other name'                => ['<a href="{{ x }}&page{{ v }}">', '<a href="&pageV">'];
        yield 'later part of a URL'       => ['<a href="/?a&{{ v }}">', '<a href="/?a&V">'];
        yield 'part of a later URL'       => ['<a href="{{ x }}?&{{ v }}">', '<a href="?&V">'];
        yield 'plain attribute'           => ['<a title="&{{ v }}">', '<a title="&V">'];
        yield 'text'                      => ['<p>&{{ v }}', '<p>&V'];
    }

    /** With `&` in front, a browser reads `Tab;` as a tab and leaves it out at the start of a URL: the scheme would stand behind it. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('referencesThatAValueCouldComplete')]
    public function aValueCompletesNoReferenceAtTheStartOfAUrl(string $template, string $page): void
    {
        foreach (['Tab;javascript:alert(1)', '#106;avascript:alert(1)', 'a=b'] as $value) {
            self::assertSame(str_replace('V', $value, $page), $this->render($template, ['v' => $value, 'x' => '']));
        }
    }

    /** With `&` in front, `#59` is a `;` for a browser, behind which the next URL of the list starts. */
    #[Test]
    #[Group('fail-closed')]
    public function aValueStartsNoOtherUrlOfAList(): void
    {
        self::assertSame('<animate values="/a&amp;#59javascript:alert(1)">', $this->render('<animate values="/a&{{ v }}">', ['v' => '#59javascript:alert(1)']));
    }

    /** A browser decodes these attributes before it reads the code in them. */
    #[Test]
    #[Group('fail-closed')]
    public function aValueCompletesNoReferenceInTheCodeOfAnAttribute(): void
    {
        self::assertSame('<b style="color:&amp;quot">', $this->render('<b style="color:&{{ v }}">', ['v' => 'quot']));
        self::assertSame('<b onclick="a&&7&&b7()">', $this->render('<b onclick="a&&{{ v }}&&b{{ v }}()">', ['v' => 7]));
        self::assertSame('<style>&7&#7</style>', $this->render('<style>&{{ v }}&#{{ v }}</style>', ['v' => 7]));
    }

    /** The round before wrote the `&`, and nothing before it. */
    #[Test]
    #[Group('fail-closed')]
    public function aValueCompletesNoReferenceOfTheRoundBeforeInADocument(): void
    {
        self::assertSame(
            "<iframe srcdoc=\"<i title='&amp;quot&#x20;b&amp;'></i>\"></iframe>",
            $this->render("<iframe srcdoc=\"<i title='{% for v in l %}{{ v }}&{% endfor %}'></i>\"></iframe>", ['l' => ['', 'quot b']]),
        );
    }

    /** @return iterable<string, array{0: string}> */
    public static function referencesThatNobodyCanEnd(): iterable
    {
        yield 'number'                 => ['<a href="&#{{ v }}">'];
        yield 'hexadecimal number'     => ['<a href="{{ x }}&#x{{ v }}">'];
        yield 'name of a tab'          => ['<a href="&T{{ v }}">'];
        yield 'name of a line break'   => ['<a href="&NewL{{ v }}">'];
        yield 'name of a colon'        => ['<a href="{{ v }}&colon{{ v }}">'];
        yield 'name of a full stop'    => ['<a href="{{ v }}&pe{{ v }}">'];
        yield 'name of a plus sign'    => ['<a href="{{ v }}&plus{{ v }}">'];
        yield 'name of two letters'    => ['<a href="{{ v }}&f{{ v }}">'];
        yield 'number, end of a round' => ['<a href="{% for i in [1, 2] %}{{ v }}&#{% endfor %}">'];
        yield 'number in a handler'    => ['<b onclick="f(&#{{ v }})">'];
        yield 'name in a style'        => ["<b style='color:&q{{ v }}'>"];
        yield 'one of several URLs'    => ['<animate values="/a;&#{{ v }}">'];
        yield 'number in a document'   => ['<iframe srcdoc="<i>&#x{{ v }};</i>"></iframe>'];
        yield 'name in a document'     => ['<iframe srcdoc="<i>&l{{ v }}</i>"></iframe>'];
        yield 'URL in a document'      => ["<iframe srcdoc=\"<a href='&amp;{{ v }}'>a</a>\"></iframe>"];
        yield 'later URL in a document' => ["<iframe srcdoc=\"<a href='&{{ v }}'>a</a>\"></iframe>"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('referencesThatNobodyCanEnd')]
    public function anOutputBehindMoreOfAReferenceFailsCompilation(string $template): void
    {
        try {
            $this->render("\n{$template}", ['v' => 'a', 'x' => '']);
            self::fail("Compiled: {$template}");
        } catch (CompilationException $exception) {
            self::assertSame(TmCode::UnsafeOutputPosition, $exception->errorCode);
            self::assertStringContainsString('Output behind an unfinished character reference', $exception->getMessage());
            self::assertSame(2, $exception->position?->line);
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> template, expected with a list of URLs, with one of a script */
    public static function animatedUrls(): iterable
    {
        $list = '/a;javascript:alert(1);/b';

        yield 'values'                => ['<animate attributeName="href" values="{{ v }}">', '<animate attributeName="href" values="/a;;/b">', '<animate attributeName="href" values="">'];
        yield 'later one of values'   => ['<animate values="/x;{{ v }}">', '<animate values="/x;/a;;/b">', '<animate values="/x;">'];
        yield 'values, later in one'  => ['<animate values="/x{{ v }}">', '<animate values="/x/a;;/b">', '<animate values="/x">'];
        yield 'values without quotes' => ['<animate values={{ v }}>', '<animate values=&#x2f;a;;&#x2f;b>', '<animate values=>'];
        yield 'to'                    => ['<animate to="{{ v }}">', "<animate to=\"{$list}\">", '<animate to="">'];
        yield 'to of a set'           => ['<set to="{{ v }}">', "<set to=\"{$list}\">", '<set to="">'];
        yield 'from'                  => ['<animate from="{{ v }}">', "<animate from=\"{$list}\">", '<animate from="">'];
        yield 'by'                    => ['<animate by="{{ v }}">', "<animate by=\"{$list}\">", '<animate by="">'];
    }

    /** An animation in a drawing gives the `href` of a link the values that it lists. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('animatedUrls')]
    public function theUrlsOfAnAnimationAreChecked(string $template, string $list, string $script): void
    {
        self::assertSame($list, $this->render($template, ['v' => '/a;javascript:alert(1);/b']));
        self::assertSame($script, $this->render($template, ['v' => 'javascript:alert(1)']));
        self::assertSame($script, $this->render($template, ['v' => new SafeString('javascript:alert(1)')]));
    }

    /** @return iterable<string, array{0: string, 1: string}> template, expected */
    public static function numbersThatAreNotFinite(): iterable
    {
        yield 'script'       => ['<script>let a = {{ 10 ** 400 }}, b = {{ 10 ** 400 - 10 ** 400 }}, c = {{ v }};</script>', '<script>let a = null, b = null, c = null;</script>'];
        yield 'handler'      => ['<a onclick="f({{ -10 ** 401 }}, {{ v }})">', '<a onclick="f(null, null)">'];
        yield 'text'         => ['{{ 10 ** 400 }} {{ v }}', 'INF INF'];
        yield 'style'        => ['<b style="top: {{ 10 ** 400 }}{{ v }}">', '<b style="top: INFINF">'];
    }

    /** JSON has no word for such a number, and a constant prints what a value prints. */
    #[Test]
    #[DataProvider('numbersThatAreNotFinite')]
    public function aConstantThatIsNotFiniteIsWrittenAsAValueIs(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template, ['v' => INF]));
        self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', ['v' => INF])->output);
    }

    #[Test]
    #[Group('fail-closed')]
    public function conditionsThatLeaveTooManyPlacesFailCompilation(): void
    {
        $template = static fn(int $conditions): string => "<p>\n<a" . implode('', array_map(
            static fn(int $number): string => "{% if v == {$number} %}b{$number}{% endif %}",
            range(1, $conditions),
        )) . ' href="{{ v }}">';

        self::assertSame("<p>\n<a href=\"\">", $this->render($template(6), ['v' => 'javascript:alert(1)']));
        $this->assertThatThePlacesAreTooMany($template(7));
    }

    /** Each branch ends after another number or word, and all that follows reads alike after any of them. */
    #[Test]
    public function manyBranchesMayEndInDifferentWordsOfAScript(): void
    {
        $branches = '{% if v == 0 %}a = 0' . implode('', array_map(
            static fn(int $number): string => "{% elseif v == {$number} %}a = " . ($number % 2 === 0 ? $number : 'f' . str_repeat('x', $number)),
            range(1, 100),
        )) . '{% endif %}';

        self::assertSame('<script>a = 42; b = 42;</script>', $this->render("<script>{$branches}; b = {{ v }};</script>", ['v' => 42]));
        self::assertSame('<a onclick="a = fxxx; b = 3;">', $this->render("<a onclick=\"{$branches}; b = {{ v }};\">", ['v' => 3]));
    }

    /** Each output may name an element, and each of these would be in another part of the handler. */
    #[Test]
    #[Group('fail-closed')]
    public function outputsThatLeaveTooManyPlacesFailCompilation(): void
    {
        $template = static fn(int $outputs): string => "<p>\n" . str_repeat('<{{ v }}/onclick=`${', $outputs);

        self::assertSame("<p>\n<a" . str_repeat('/onclick=`${<&#x22;a&#x22;', 63) . '/onclick=`${', $this->render($template(64), ['v' => 'a']));
        $this->assertThatThePlacesAreTooMany($template(65));
    }

    private function assertThatThePlacesAreTooMany(string $template): void
    {
        try {
            $this->render($template, ['v' => 'a']);
            self::fail('Compiled.');
        } catch (CompilationException $exception) {
            self::assertSame(TmCode::UnsafeOutputPosition, $exception->errorCode);
            self::assertStringContainsString('Conditions or outputs that leave the markup at too many places', $exception->getMessage());
            self::assertSame(2, $exception->position?->line);
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2?: string}> template, expected with an empty value, with a value */
    public static function valuesWithoutQuotes(): iterable
    {
        yield 'before an attribute'         => ['<a class={{ c }} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'before a line end'           => ["<a class={{ c }}\n\ttitle=\"{{ t }}\">", "<a class=\"\"\n\ttitle=\"b d=e\">", "<a class=x\n\ttitle=\"b d=e\">"];
        yield 'after a space'               => ['<a class= {{ c }} title="{{ t }}">', '<a class= "" title="b d=e">', '<a class= x title="b d=e">'];
        yield 'raw'                         => ['<a class={!! c !!} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'two outputs'                 => ['<a class={{ c }}{{ c }} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=xx title="b d=e">'];
        yield 'two attributes'              => ['<a class={{ c }} id={{ c }} title="{{ t }}">', '<a class="" id="" title="b d=e">', '<a class=x id=x title="b d=e">'];
        yield 'before a word'               => ['<a class={{ c }} hidden>', '<a class="" hidden>', '<a class=x hidden>'];
        yield 'refused URL'                 => ['<a href={{ u }}{{ c }} title="{{ t }}">', '<a href="" title="b d=e">', '<a href=x title="b d=e">'];
        yield 'style'                       => ['<a style={{ c }} title="{{ t }}">', '<a style="" title="b d=e">', '<a style=x title="b d=e">'];
        yield 'document'                    => ['<iframe srcdoc={{ c }} title="{{ t }}">', '<iframe srcdoc="" title="b d=e">', '<iframe srcdoc=x title="b d=e">'];
        yield 'handler after it'            => ['<a class={{ c }} onclick="f({{ t }})">', '<a class="" onclick="f(&quot;b d=e&quot;)">', '<a class=x onclick="f(&quot;b d=e&quot;)">'];
        yield 'handler after a condition'   => ['<a class={% if c %}{{ c }}{% endif %} onclick="f({{ t }})">', '<a class="" onclick="f(&quot;b d=e&quot;)">', '<a class=x onclick="f(&quot;b d=e&quot;)">'];
        yield 'handler after an empty capture' => ['{% if t %}<a class={% set a %}{% endset %}{{ c }} onclick="f({{ t }})">{% endif %}', '<a class="" onclick="f(&quot;b d=e&quot;)">', '<a class=x onclick="f(&quot;b d=e&quot;)">'];
        yield 'condition with text'         => ['<a class={% if c %}y{% endif %} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=y title="b d=e">'];
        yield 'empty branch'                => ['<a class={% if c %}{% else %}y{% endif %} title="{{ t }}">', '<a class=y title="b d=e">', '<a class="" title="b d=e">'];
        yield 'space in a branch'           => ['<a class={{ c }}{% if c %} title="{{ t }}"{% else %} id="{{ t }}"{% endif %} lang="{{ t }}">', '<a class="" id="b d=e" lang="b d=e">', '<a class=x title="b d=e" lang="b d=e">'];
        yield 'value begins in a branch'    => ['<a{% if c %} id={{ c }}{% else %} class={{ c }}{% endif %} title="{{ t }}">', '<a class="" title="b d=e">', '<a id=x title="b d=e">'];
        yield 'value inside another one'    => ['<a class={% if c %}y id={{ d }}{% endif %} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=y id="" title="b d=e">'];
        yield 'loop without rounds'         => ['<a class={% for i in [] %}{{ i }}{% endfor %} title="{{ t }}">', '<a class="" title="b d=e">', '<a class="" title="b d=e">'];
        yield 'loop of values'              => ['<a class={% for i in [c, c] %}{{ i }}{% endfor %} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=xx title="b d=e">'];
        yield 'loop of words'               => ['<a class={% for i in [c, c] %}{{ i }} {% endfor %}title="{{ t }}">', '<a class=""  title="b&#x20;d&#x3d;e">', '<a class=x x title="b&#x20;d&#x3d;e">'];
        yield 'loop of attributes'          => ['<a{% for i in ["", c] %} title="{{ t }}" id{{ loop.index }}={{ i }}{% endfor %} lang="{{ t }}">', '<a title="b d=e" id1="" title="b d=e" id2="" lang="b d=e">', '<a title="b d=e" id1="" title="b d=e" id2=x lang="b d=e">'];
        yield 'output after such a loop'    => ['<a{% for i in [c] %} class={{ i }}{% endfor %}{{ t }}>', '<a class=""b&#x20;d&#x3d;e>', '<a class=xb&#x20;d&#x3d;e>'];
        yield 'output after a word after it' => ['<a{% for i in [c] %} class={{ i }}{% endfor %}/y{{ t }}>', '<a class=""/yb&#x20;d&#x3d;e>', '<a class=x/yb&#x20;d&#x3d;e>'];
        yield 'URL after such a loop'       => ['<a{% for i in [c] %} href={{ i }}{% endfor %}{{ u }}>', '<a href="">', '<a href=x>'];
        yield 'script type in such a loop'  => ['<script{% for i in [c] %} type={{ i }}{% endfor %}>f({{ t }})</script>', '<script type="">f("b d=e")</script>', '<script type=x>f("b d=e")</script>'];
        yield 'value in one branch'         => ['<a{% if c %} id={{ d }}{% endif %} title="{{ t }}">', '<a title="b d=e">', '<a id="" title="b d=e">'];
        yield 'text in one branch'          => ['{% if c %}<a id={% else %}<a class={{ d }}{% endif %} title="{{ t }}">', '<a class="" title="b d=e">', '<a id="" title="b d=e">'];
        yield 'filter for a value only'     => ['<a class={{ n?|upper }} title="{{ t }}">', '<a class="" title="b d=e">', '<a class="" title="b d=e">'];
        yield 'on one way only'             => ['<a {% if c %}lang="{% endif %} class={{ d }} title="{{ t }}">', '<a  class= title="b&#x20;d&#x3d;e">', '<a lang=" class= title="b&#x20;d&#x3d;e">'];
        yield 'after a value, on one way'   => ['{% if c %}<a id={% endif %}y class={{ d }} title="{{ t }}">', 'y class= title="b&#x20;d&#x3d;e">', '<a id=y class= title="b&#x20;d&#x3d;e">'];
        yield 'begun alone in one branch'   => ['{% if c %}<a id={% else %}{% if t %}<a{% endif %} id={% endif %}{{ d }} title="{{ t }}">', '<a id= title="b&#x20;d&#x3d;e">', '<a id="" title="b&#x20;d&#x3d;e">'];
        yield 'empty block'                 => ['<a class={% block k %}{% endblock %} title="{{ t }}">', '<a class="" title="b d=e">', '<a class="" title="b d=e">'];
        yield 'value in a block'            => ['<a class={% block k %}{{ c }} id={{ d }}{% endblock %} title="{{ t }}">', '<a class="" id="" title="b d=e">', '<a class=x id="" title="b d=e">'];
        yield 'capture after it'            => ['<a class={{ c }}{% set a %}<b id={{ d }} x>{% endset %} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'capture in a loop'           => ['{% for i in [0, 1] %}{% set a %}<a{% if i == 0 %} id={{ c }}{% else %} dir{% endif %} title="{{ t }}">{% endset %}{{ a }}{% endfor %}', '<a id="" title="b d=e"><a dir title="b d=e">', '<a id=x title="b d=e"><a dir title="b d=e">'];
        yield 'in a capture'                => ['{% set a %}<a class={{ c }} title="{{ t }}">{% endset %}{{ a }}', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'output after a capture'      => ['{% set a %}<a class={{ c }}{% endset %}{!! a !!}{{ t }}>', '<a class=""b&#x20;d&#x3d;e>', '<a class=xb&#x20;d&#x3d;e>'];
        yield 'in a macro'                  => ['{% macro m(c, t) %}<a class={{ c }} title="{{ t }}">{% endmacro %}{{ m(c, t) }}', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'end of a macro'              => ['{% macro m(c) %}<a class={{ c }}{% endmacro %}{{ m(c) }} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'without spaces'              => ['{% spaceless %}<a class={{ c }} title="{{ t }}">{% endspaceless %}', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'end of a spaceless block'    => ['{% spaceless %}<a class={{ c }}{% endspaceless %} title="{{ t }}">', '<a class="" title="b d=e">', '<a class=x title="b d=e">'];
        yield 'output after such a block'   => ['{% spaceless %}<a class={{ c }}{% endspaceless %}{{ t }}>', '<a class=""b&#x20;d&#x3d;e>', '<a class=xb&#x20;d&#x3d;e>'];
        yield 'value of a spaceless block'  => ['<a class={% spaceless %}{{ c }}{% if c %} id="{{ t }}"{% endif %}{% endspaceless %}>', '<a class=>', '<a class=x id="b&#x20;d&#x3d;e">'];
        yield 'value after such a block'    => ['{% spaceless %}<a class={% endspaceless %}{{ t }} id="{{ t }}">', '<a class=b&#x20;d&#x3d;e id="b&#x20;d&#x3d;e">', '<a class=b&#x20;d&#x3d;e id="b&#x20;d&#x3d;e">'];
        yield 'attribute in such a block'   => ['<a class={{ c }}{% spaceless %} title="{{ t }}"{% endspaceless %}>', '<a class= title="b&#x20;d&#x3d;e">', '<a class=x title="b&#x20;d&#x3d;e">'];
        yield 'element with a directive'    => ['<a t:if="t" class={{ c }} title="{{ t }}">s</a>', '<a class="" title="b d=e">s</a>', '<a class=x title="b d=e">s</a>'];
        yield 'at the end of the tag'       => ['<a class={{ c }}>{{ t }}', '<a class=>b d=e', '<a class=x>b d=e'];
        yield 'before the end, with a slash' => ['<a class={{ c }}/>{{ t }}', '<a class=/>b d=e', '<a class=x/>b d=e'];
        yield 'before more of the value'    => ['<a class={{ c }}-y title="{{ t }}">', '<a class=-y title="b d=e">', '<a class=x-y title="b d=e">'];
        yield 'value after a comment'       => ['<a class={# c #} {{ t }}>', '<a class= b&#x20;d&#x3d;e>', '<a class= b&#x20;d&#x3d;e>'];
        yield 'value after a statement'     => ['<a class={% set a = 1 %} {{ t }}>', '<a class= b&#x20;d&#x3d;e>', '<a class= b&#x20;d&#x3d;e>'];
        yield 'quoted value'                => ['<a class="{{ c }}" title="{{ t }}">', '<a class="" title="b d=e">', '<a class="x" title="b d=e">'];
        yield 'text'                        => ['a={{ c }} b="{{ t }}"', 'a= b="b d=e"', 'a=x b="b d=e"'];
        yield 'quote after it'              => ['<a class={{ c }}"y title="{{ t }}">', '<a class="y title="b&#x20;d&#x3d;e">', '<a class=x"y title="b&#x20;d&#x3d;e">'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('valuesWithoutQuotes')]
    public function anAttributeIsNotTheValueOfTheOneBeforeIt(string $template, string $empty, string $filled): void
    {
        foreach (['' => $empty, 'x' => $filled] as $value => $expected) {
            $data = ['c' => $value, 'd' => '', 't' => 'b d=e', 'u' => 'javascript:f'];

            self::assertSame($expected, $this->render($template, $data));
            self::assertSame($expected, $this->render($template, $data, format: FormatType::Email));
            self::assertSame($expected, $this->engine(['main' => $template], options: new EngineOptions(optimize: false))->render('main', $data)->output);
        }
    }

    #[Test]
    #[TestWith(['', '<a class="" title="b d=e">'])]
    #[TestWith(['{# c #}', '<a class="" title="b d=e">'])]
    #[TestWith(['{{ d }}', '<a class="" title="b d=e">'])]
    #[TestWith(['x', '<a class=x title="b d=e">'])]
    #[TestWith([' id={{ d }}', '<a class="" id="" title="b d=e">'])]
    public function aPartialMayPrintNothingForAValueWithoutQuotes(string $partial, string $expected): void
    {
        $engine = $this->engine(['main' => '<a class={% include "p" %} title="{{ t }}">', 'p' => $partial]);

        self::assertSame($expected, $engine->render('main', ['d' => '', 't' => 'b d=e'])->output);
    }

    /** @return iterable<string, array{0: string, 1: string}> template, expected */
    public static function spacelessBlocks(): iterable
    {
        yield 'after a value without quotes' => ['<a class=x{% spaceless %} title="{{ t }}"{% endspaceless %}>', '<a class=x title="b d=e">'];
        yield 'after the name of the tag'    => ['<a{% spaceless %} title="{{ t }}"{% endspaceless %}>', '<a title="b d=e">'];
        yield 'after the name of an attribute' => ['<a hidden{% spaceless %} title="{{ t }}"{% endspaceless %}>', '<a hidden title="b d=e">'];
        yield 'before an attribute'          => ['{% spaceless %} <a class={{ c }} {% endspaceless %}title="{{ t }}">', '<a class=y title="b d=e">'];
        yield 'between two attributes'       => ['<a class=x{% spaceless %} title="{{ t }}" lang={{ c }} {% endspaceless %}id="{{ t }}">', '<a class=x title="b d=e" lang=y id="b d=e">'];
        yield 'condition at its start'       => ['<a class=x{% spaceless %}{% if c %} title="{{ t }}"{% endif %}{% endspaceless %}>', '<a class=x title="b d=e">'];
        yield 'on one way only'              => ['{% if c %}<a class=x{% endif %}{% spaceless %} title="{{ t }}"{% endspaceless %}', '<a class=x title="b d=e"'];
        yield 'end of the tag in it'         => ['<a class=x{% spaceless %} title="{{ t }}"> <b> {% endspaceless %}', '<a class=x title="b d=e"><b>'];
        yield 'inside a quoted value'        => ['<a class="{% spaceless %} {{ c }} {% endspaceless %}" title="{{ t }}">', '<a class="y" title="b d=e">'];
        yield 'around whole tags'            => ['{% spaceless %} <a title="{{ t }}"> </a> {% endspaceless %}', '<a title="b d=e"></a>'];
    }

    /** What the block leaves out separates nothing: a space in a tag stays. */
    #[Test]
    #[DataProvider('spacelessBlocks')]
    public function aSpacelessBlockJoinsNoAttributes(string $template, string $expected): void
    {
        foreach ([FormatType::Html, FormatType::Email, FormatType::Rss] as $format) {
            self::assertSame($expected, $this->render($template, ['c' => 'y', 't' => 'b d=e'], format: $format));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function templatesWithoutLineEnds(): iterable
    {
        yield 'url'             => ['<p>a</p><a href="{{ v }}">b</a>'];
        yield 'references'      => ['<a href="&#32;&#1;{{ v }}" onclick="go(&#39;&quot;&#39;, {{ v }})">'];
        yield 'comments'        => ['<!--> <a href="{{ v }}"> <!-- a --!><a href={{ v }}> <!-- b --><p title={{ v }}>'];
        yield 'escaped script'  => ['<script><!-- <script></script> let v = {{ v }}; --></script><a href="{{ v }}">'];
        yield 'script'          => ['<script>/* a **/ let v = `$ ${ {{ v }} }` / {{ v }}; <!-- "</script><p title="{{ v }}">'];
        yield 'text element'    => ['<title><!-- </title><style>a { b: {{ v }} }</style><a href="{{ v }}">'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('templatesWithoutLineEnds')]
    public function aCommentOfTheTemplateChangesNothingWhereverItStands(string $template): void
    {
        $data     = ['v' => 'javascript:x "y" \'z\''];
        $expected = $this->render($template, $data);
        $outputs  = [];

        foreach (range(0, strlen($template)) as $offset) {
            $before = substr($template, 0, $offset);

            if (substr_count($before, '{{') === substr_count($before, '}}') && !str_ends_with($before, '{')) {
                $outputs[$offset] = $this->render($before . '{# c #}' . substr($template, $offset), $data);
            }
        }

        self::assertSame(array_fill_keys(array_keys($outputs), $expected), $outputs);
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
        yield 'string over branches'  => ['<script>let s = "{% if u %}a{% else %}b{% endif %}{{ v }}";</script>', 'string'];
        yield 'opened in each branch' => ['<script>let s = {% if u %}"a{% else %}"b{% endif %}{{ v }}";</script>', 'string'];
        yield 'type in a branch'      => ['<script{% if u %} type="text/template"{% endif %}>let s = "{{ v }}";</script>', 'string'];
        yield 'after an odd comment'  => ['<!--><script>let s = "{{ v }}";</script>', 'string'];
        yield 'printed attributes'    => ['<script{!! u !!}>let s = "{{ v }}";</script>', 'string'];
        yield 'in an escaped script'  => ["<script><!-- <script></script>\n'{{ v }}'</script>", 'string'];
        yield 'mark over a comment'   => ['<script>/* it\'s *{# c #}/ let s = "{{ v }}";</script>', 'string'];
        yield 'element of an output'  => ["<{{ v }} onclick=\"go('{{ v }}')\">", 'string'];
        yield 'closed in one branch'  => ['<script>let s = "{% if u %}"{% endif %}; let n = {{ v }};</script>', 'string'];
        yield 'closed in the last one' => ['<script>let s = "{% if u %}{% else %}"{% endif %}; let n = {{ v }};</script>', 'string'];
        yield 'opened in the first'   => ['<script>let s = {% if u %}"{% else %}1{% endif %}; let n = {{ v }};</script>', 'string'];
        yield 'end tag of an element with t:if' => ['<script>let s = "<p t:if="u">"</p>; let n = {{ v }};</script>', 'regular expression'];
        yield 'opened in an element with t:if' => ['<script>let s = <p t:if="u">"</p>; let n = {{ v }};</script>', 'string'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('javaScriptLiterals')]
    public function anOutputInsideAJavaScriptLiteralFailsCompilation(string $template, string $enclosure): void
    {
        try {
            $this->render($template, ['v' => 'x', 'u' => null]);
            self::fail("Compiled: {$template}");
        } catch (CompilationException $exception) {
            self::assertSame(TmCode::UnsafeOutputPosition, $exception->errorCode);
            self::assertStringContainsString("inside a JavaScript {$enclosure} ", $exception->getMessage());
            self::assertSame(1 + substr_count((string) strstr($template, '{{', true), "\n"), $exception->position?->line);
        }
    }

    #[Test]
    public function eachBranchContinuesTheJavaScriptBeforeIt(): void
    {
        $script = '<script>let s = {% if u %}"a"{% else %}\'b\'{% endif %}; let n = {% if u %}1{% else %}2{% endif %} / {{ v }};</script>';

        self::assertSame('<script>let s = "a"; let n = 1 / 4;</script>', $this->render($script, ['v' => 4, 'u' => true]));
        self::assertSame("<script>let s = 'b'; let n = 2 / 4;</script>", $this->render($script, ['v' => 4, 'u' => null]));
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
        foreach (['title', '{{ name }}'] as $name) {
            self::assertSame('<p title="&lt;i&gt;">', $this->render("<p {$name}=\"{{ h|raw }}\">", ['h' => '<i>', 'name' => 'title']));
        }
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
