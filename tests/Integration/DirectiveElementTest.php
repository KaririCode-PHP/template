<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\Exception\TokenizationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/** An element with a directive ends where a browser ends it, so `t:if` hides all of it and nothing after it (ADR-006). */
final class DirectiveElementTest extends EngineTestCase
{
    /** @return iterable<string, array{0: string, 1?: string}> element with `t:if="on"`, what it prints when that differs */
    public static function elements(): iterable
    {
        yield 'closing tag in a comment'           => ['<p t:if="on">a<!-- </p> -->b</p>'];
        yield 'opening tag in a comment'           => ['<p t:if="on">a<!-- <p> -->b</p>'];
        yield 'comment for one mail client'        => ['<td t:if="on">a<!--[if mso]></td><td><![endif]-->b</td>'];
        yield 'comment that ends with a bang'      => ['<p t:if="on">a<!-- </p> --!>b</p>'];
        yield 'empty comment'                      => ['<p t:if="on">a<!--></p>'];
        yield 'empty comment with a dash'          => ['<p t:if="on">a<!---></p>'];
        yield 'closing tag in a value'             => ['<p t:if="on">a<b title="</p>">b</b>c</p>'];
        yield 'opening tag in a value'             => ["<div t:if=\"on\">a<b title='<div>'>b</b>c</div>"];
        yield 'value of a tag of the same name'    => ['<div t:if="on">a<div title="</div>">b</div>c</div>'];
        yield 'element that closes itself'         => ['<g t:if="on"><g/><g>a</g>b</g>'];
        yield 'name with a dot'                    => ['<a.b t:if="on">a</a-b>b</a.b>'];
        yield 'value of a closing tag'             => ['<p t:if="on">a<b>b</b title="</p>">c</p>'];
        yield 'value of a tag with a stray quote'  => ['<p t:if="on">a<b title="</p>"">b</b>c</p>'];
        yield 'apostrophes in the text'            => ["<p t:if=\"on\">it's <b title=\"it's\">one</b> of 'em</p>"];
        yield 'script'                             => ['<div t:if="on"><script>let a = "</div>";</script>b</div>'];
        yield 'script in upper case'               => ['<div t:if="on"><SCRIPT>let a = "</div>";</SCRIPT>b</div>'];
        yield 'script with a comment'              => ['<div t:if="on"><script><!-- "</div>" --></script>b</div>'];
        yield 'script that writes a script'        => ['<div t:if="on"><script><!-- "<script></script></div>" --></script>b</div>'];
        yield 'script that escapes nothing'        => ['<div t:if="on"><script><!-->"<script>"</script>b</div>'];
        yield 'style sheet'                        => ['<div t:if="on"><style>/* </div> */</style>b</div>'];
        yield 'text area'                          => ['<div t:if="on"><textarea><div></textarea>b</div>'];
        yield 'title'                              => ['<div t:if="on"><title></div></title>b</div>'];
        yield 'frame'                              => ['<div t:if="on"><iframe></div></iframe>b</div>'];
        yield 'text for browsers without scripts'  => ['<div t:if="on"><noscript></div></noscript>b</div>'];
        yield 'character data'                     => ['<text t:if="on"><![CDATA[ a > </text> ]]></text>'];
        yield 'script itself'                      => ['<script t:if="on">let a = "<script>";</script>'];
        yield 'script itself, with a comment'      => ['<script t:if="on"><!-- "<script></script>" --></script>'];
        yield 'text area itself'                   => ['<textarea t:if="on"><textarea></textarea>'];
        yield 'output in the comment'              => ['<p t:if="on">a<!-- {{ s }} </p> -->b</p>', '<p>a<!-- &quot;s&quot; </p> -->b</p>'];
        yield 'output with the end of a comment'   => ['<p t:if="on">a<!-- {{ "-->" }} </p> -->b</p>', '<p>a<!-- --&gt; </p> -->b</p>'];
        yield 'output in the value'                => ['<p t:if="on"><b title="{{ s }}</p>">b</b>c</p>', '<p><b title="&quot;s&quot;</p>">b</b>c</p>'];
        yield 'output in the script'               => ['<div t:if="on"><script>a({{ "</script>" }}, "</div>");</script>b</div>', '<div><script>a("\u003C\/script\u003E", "</div>");</script>b</div>'];
        yield 'condition around the value'         => ['<p t:if="on"><b {% if on %}title="</p>"{% endif %}>b</b>c</p>', '<p><b title="</p>">b</b>c</p>'];
        yield 'directive in the comment'           => ['<p t:if="on">a<!-- <b t:if="on">b</b> </p> -->c</p>', '<p>a<!-- <b>b</b> </p> -->c</p>'];
        yield 'same directive in the comment'      => ['<p t:if="on">a<!-- <p t:if="on">b</p> </p> -->c</p>', '<p>a<!-- <p>b</p> </p> -->c</p>'];
        yield 'directive around the comment'       => ['<p t:if="on">a<b t:if="on"><!-- </b></p> --></b>c</p>', '<p>a<b><!-- </b></p> --></b>c</p>'];
        yield 'element in a comment'               => ['<!-- <p t:if="on">a<p>b</p>c</p> -->', '<!-- <p>a<p>b</p>c</p> -->'];
        yield 'verbatim block'                     => ['<div t:if="on">{% verbatim %}<div>{{ s }}</div>{% endverbatim %}b</div>', '<div><div>{{ s }}</div>b</div>'];
        yield 'empty title of a drawing'           => ['<svg t:if="on"><title/><svg><path/></svg></svg>'];
        yield 'empty script of a drawing'          => ['<svg t:if="on"><script href="a"/><path/></svg>'];
        yield 'comment in the closing tag'         => ['<p t:if="on">a</p{# end #}>', '<p>a</p>'];
        yield 'attribute of the closing tag'       => ['<p t:if="on">a</p class="b">', '<p>a</p>'];
        yield 'comment in an inner closing tag'    => ['<div t:if="on"><div>a</div {# end #}>b</div>', '<div><div>a</div >b</div>'];
        yield 'output that may end a comment'      => ['<div t:if="on"><!--[if mso]><p{{ none }}>a</p></div><![endif]-->b</div>', '<div><!--[if mso]><p>a</p></div><![endif]-->b</div>'];
        yield 'capture of both tags'               => ['<div t:if="on">{% set a %}</p></p><p>{% endset %}b</div>', '<div>b</div>'];
        yield 'inner closing tag in each branch'   => ['<div t:if="on"><div>{% if s %}a</div>{% else %}b</div>{% endif %}c</div>', '<div><div>a</div>c</div>'];
        yield 'inner element in each branch'       => ['<div t:if="on">{% if none %}<div id="a">{% elseif s %}<div id="b">{% else %}<div>{% endif %}c</div>d</div>', '<div><div id="b">c</div>d</div>'];
        yield 'branches in a branch'               => ['<div t:if="on">{% if s %}{% if none %}<div id="a">{% else %}<div id="b">{% endif %}{% else %}<div>{% endif %}c</div>d</div>', '<div><div id="b">c</div>d</div>'];
        yield 'wrapper that a condition writes'    => ['<div t:if="on">{% if s %}<div>{% endif %}a{% if s %}</div>{% endif %}b</div>', '<div><div>a</div>b</div>'];
        yield 'one of two wrappers'                => ['<div t:if="on">{% if s %}<div>{% else %}<p>{% endif %}a{% if s %}</div>{% else %}</p>{% endif %}b</div>', '<div><div>a</div>b</div>'];
        yield 'wrapper around each two items'      => ['<div t:if="on">{% for i in [0, 1, 2, 3] %}{% if i % 2 == 0 %}<div>{% endif %}{{ i }}{% if i % 2 == 1 %}</div>{% endif %}{% endfor %}b</div>', '<div><div>01</div><div>23</div>b</div>'];
        yield 'loop with an else'                  => ['<div t:if="on">{% for i in [] %}<div>{% else %}<div id="a">{% endfor %}b</div>c</div>', '<div><div id="a">b</div>c</div>'];
        yield 'directive in each branch'           => ['<div t:if="on">{% if s %}<div t:if="on">a</div>{% else %}<div t:if="on">b</div>{% endif %}c</div>', '<div><div>a</div>c</div>'];
        yield 'names that conditions complete'     => ['<div t:if="on"><t{% if s %}h{% else %}d{% endif %}>a</t{% if s %}h{% else %}d{% endif %}>b</div>', '<div><th>a</th>b</div>'];
    }

    #[Test]
    #[DataProvider('elements')]
    public function aConditionHidesTheElementUpToItsOwnClosingTag(string $element, ?string $shown = null): void
    {
        $hidden = str_starts_with($element, '<!--') ? '<!--  -->' : '';

        self::assertSame("({$hidden})", $this->render("({$element})", ['on' => false, 's' => '"s"', 'none' => null]));
        self::assertSame('(' . ($shown ?? str_replace(' t:if="on"', '', $element)) . ')', $this->render("({$element})", ['on' => true, 's' => '"s"', 'none' => null]));
    }

    /** @return iterable<string, array{0: string}> element with `t:if="on"` and what comes after it */
    public static function openMarks(): iterable
    {
        yield 'character data without an end' => ['<p t:if="on">a<![CDATA[ b</p>|<p>c</p>'];
        yield 'less-than sign'               => ['<p t:if="on">a < b</p>|<p>c</p>'];
        yield 'elements that close themselves' => ['<item t:if="on"><title/>a</item>|<item><title>b</title></item>'];
    }

    #[Test]
    #[DataProvider('openMarks')]
    public function aMarkThatNeverEndsHidesNoClosingTag(string $markup): void
    {
        [$element, $rest] = explode('|', $markup);

        self::assertSame($rest, $this->render($element . $rest, ['on' => false]));
        self::assertSame(str_replace(' t:if="on"', '', $element) . $rest, $this->render($element . $rest, ['on' => true]));
    }

    /** @return iterable<string, array{0: string, 1?: array<string, string>, 2?: string}> element with `t:if="on"` or a loop, partials, the refused element when it is an inner one */
    public static function elementsThatABrowserEndsElsewhere(): iterable
    {
        yield 'comment without an end'             => ['<p t:if="on">a<!-- b</p><p>c</p>'];
        yield 'text area without an end'           => ['<p t:if="on">a<textarea>b</p><p>c</p>'];
        yield 'script without an end'              => ['<p t:if="on">a<script>b</p><p>c</p>'];
        yield 'style sheet without an end'         => ['<p t:if="on">a<style>b</p><p>c</p>'];
        yield 'value without an end'               => ['<p t:if="on">a<b title="c</p><p>d</p>'];
        yield 'value that a branch leaves open'    => ['<p t:if="on">{% if on %}<b title="{% else %}<b title=\'">{% endif %}</p><p>d</p>'];
        yield 'loop over a comment without an end' => ['<p t:foreach="[1, 2] as i">a<!-- b</p><p>c</p>'];
        yield 'tag without an end'                 => ['<p t:if="on">a<b title="c"</p>d</p>'];
        yield 'less-than sign before a letter'     => ['<p t:if="on">a <b</p><p>c</p>'];
        yield 'attribute without a value'          => ['<p t:if="on"><b title=</p>a</p>'];
        yield 'value without quotes and an end'    => ['<p t:if="on"><a href=/{{ on }}</p>b</p>'];
        yield 'start of a closing tag'             => ['<p t:if="on">a</</p>b</p>'];
        yield 'tag of its name that another cuts'  => ['<p t:if="on"><p <b>a</b></p>c</p>'];
        yield 'tag that one of its name cuts'      => ['<p t:if="on"><b <p>a</p></p>'];
        yield 'one of two scripts'                 => ['<div t:if="on"><{% if on %}script{% else %}style{% endif %}>f("</div>")</script>a</div>'];
        yield 'closing tag in a verbatim block'    => ['<p t:if="on">a{% verbatim %}</p>{% endverbatim %}b</p>'];
        yield 'opening tag in a verbatim block'    => ['<div t:if="on">{% verbatim %}<div>{% endverbatim %}a</div>b</div>'];
        yield 'opening tag in a partial'           => ['<div t:if="on">{% include "part" %}a</div>b</div>', ['part' => '<div>']];
        yield 'closing tag in a partial'           => ['<div t:if="on"><p>{% include "part" %}a</div>b', ['part' => '</div>']];
        yield 'element that a partial starts anew' => ['<div t:if="on">a{% include "part" %}b</div>', ['part' => '</div><div>']];
        yield 'one of two partials that does so'   => ['<div t:if="on">{% if on %}{% include "part" %}{% else %}a{% endif %}b</div>', ['part' => '</div><div>']];
        yield 'both elements, in the inner one'    => ['<div t:if="on"><div t:class="{a: on}">{% include "part" %}</div></div>', ['part' => '</div></div><div><div>']];
        yield 'opening tag in an inner element'    => ['<div t:if="on"><p t:if="on"><div></p>a</div>b</div>', [], '<p>'];
        yield 'opening tag in a loop'              => ['<div t:if="on"><p t:foreach="[1] as i"><div></p>a</div>b</div>', [], '<p>'];
        yield 'mark of a comment in two parts'     => ['<div t:if="on"><!{# c #}-- </div> -->b</div>'];
        yield 'inner closing tag in that comment'  => ['<div t:if="on"><div><!{# c #}-- </div> -->a</div>b</div>'];
        yield 'end of a comment in two parts'      => ['<div t:if="on"><!-- a -{# c #}-><div>b<!-- d -->e</div>f</div>'];
        yield 'end tag of a text in two parts'     => ['<p t:if="on"><noscript></p>a</{% set a = 1 %}noscript></p>'];
        yield 'end tag without its slash'          => ['<p t:if="on"><xmp></p>a<{% set a = 1 %}/xmp></p>'];
        yield 'end tag of a script in two parts'   => ['<p t:if="on"><script>a</sc{# c #}ript></p>b<p><script>c</script></p>'];
        yield 'script in a script'                 => ['<script t:if="on"><!{# c #}-- <script>a</script>b</script>'];
    }

    /** @param array<string, string> $partials */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('elementsThatABrowserEndsElsewhere')]
    public function anElementThatABrowserEndsElsewhereFailsCompilation(string $element, array $partials = [], ?string $refused = null): void
    {
        // The compiler reads a partial only when it writes it into the page.
        foreach ($partials === [] ? [true, false] : [true] as $optimize) {
            try {
                $this->engine(['main' => "\n{$element}", ...$partials], options: new EngineOptions(optimize: $optimize))->render('main', ['on' => false]);
                self::fail("Compiled: {$element}");
            } catch (SyntaxException $exception) {
                self::assertSame(TmCode::UnclosedBlock, $exception->errorCode);
                self::assertStringContainsString('a browser does not end it at its closing tag', $exception->getMessage());
                self::assertStringEndsWith('at line 2 in "main"', $exception->getMessage());
                self::assertSame($refused ?? substr($element, 0, strcspn($element, ' ')) . '>', $exception->subject);
            }
        }
    }

    /** PHP's own HTML parser tells which part of a page is in the element. Each template has two of these marks in it. */
    #[Test]
    #[Group('fail-closed')]
    public function whatIsHiddenIsWhatAnHtmlParserPutsIntoTheElement(): void
    {
        $marks = [
            '<div>', '</div>', '<DIV{# c #} class="x">', '</div{# c #}>', '<div{{ none }}>', '<p t:if="yes">', '</p>',
            '<!--', '-->', '<!{# c #}--', '-{# c #}->', '<script>', '</script>', '</scr{# c #}ipt>', '<textarea>', '</textarea>',
            '<b title="', '">', "<b title='</div>'>",
            '{% if yes %}<div>{% else %}<div id="x">{% endif %}', '{% if none %}</div>{% else %}</div >{% endif %}',
            '{% verbatim %}<div>{% endverbatim %}', '{% verbatim %}</div>{% endverbatim %}', '{% include "part" %}',
        ];
        $compiled = 0;

        foreach ($marks as $first) {
            foreach ($marks as $second) {
                $template = "<div t:if=\"on\" id=\"a\">{$first}<i id=\"b\"></i>{$second}<i id=\"c\"></i></div><i id=\"d\"></i>";
                $engine   = $this->engine(['main' => $template, 'part' => '</div><div>']);

                try {
                    $shown  = $engine->render('main', ['on' => true, 'yes' => true, 'none' => null])->output;
                    $hidden = $engine->render('main', ['on' => false, 'yes' => true, 'none' => null])->output;
                } catch (CompilationException) {
                    continue;
                }

                ++$compiled;
                $page = \Dom\HTMLDocument::createFromString("<!DOCTYPE html>{$shown}", LIBXML_NOERROR);

                foreach (['b', 'c', 'd'] as $id) {
                    $part = $page->getElementById($id);

                    // A part that is no element stands in a comment, a script or a value.
                    self::assertTrue($part === null || $page->getElementById('a')?->contains($part) === !str_contains($hidden, "\"{$id}\""), "{$template}, {$id}");
                }
            }
        }

        self::assertGreaterThan(100, $compiled);
    }

    #[Test]
    public function anElementWithAClassAloneMayEndInAnotherPart(): void
    {
        self::assertSame('<div class="a"><div>b</div></div>', $this->render('<div t:class="{a: on}">{% include "part" %}b</div></div>', ['on' => true], ['part' => '<div>']));
    }

    /** @return iterable<string, array{0: string, 1: string}> what stands behind the name of a tag, what it prints */
    public static function syntaxBehindAName(): iterable
    {
        yield 'condition'            => ['{% if on %} class="x"{% endif %}', ' class="x"'];
        yield 'condition with an else' => ['{% if none %} class="x"{% else %} id="y"{% endif %}', ' id="y"'];
        yield 'raw output'           => ['{!! attributes !!}', ' class="x"'];
        yield 'output'               => ['{{ none }}', ''];
        yield 'comment'              => ['{# c #}', ''];
        yield 'three of them'        => ['{# c #}{% if on %} id="i"{% endif %}{{ none }}', ' id="i"'];
        yield 'comment and a space'  => ['{# c #} id="i"', ' id="i"'];
        yield 'loop'                 => ['{% for i in [1] %} id="i"{% endfor %}', ' id="i"'];
        yield 'block'                => ['{% block b %} id="i"{% endblock %}', ' id="i"'];
        yield 'verbatim block'       => ['{% verbatim %} id="i"{% endverbatim %}', ' id="i"'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('syntaxBehindAName')]
    public function aTagCountsWhateverSyntaxStandsBehindItsName(string $syntax, string $printed): void
    {
        $data = ['attributes' => ' class="x"', 'none' => null];

        foreach ([
            '<div%s>a</div>b'                          => 'div',
            '<DIV%s>a</DIV>b'                          => 'div',
            '<script%s>f("</div>")</script>b'          => 'div',
            '<iframe%s></div></iframe>b'               => 'div',
            '<!--[if mso]><p%s>a</p></div><![endif]-->b' => 'div',
        ] as $content => $name) {
            $template = '(<' . $name . ' t:if="on">' . sprintf($content, $syntax) . "</{$name}>)";

            self::assertSame('()', $this->render($template, ['on' => false] + $data));
            self::assertSame("(<{$name}>" . sprintf($content, $printed) . "</{$name}>)", $this->render($template, ['on' => true] + $data));
        }
    }

    /** @return iterable<string, array{0: string}> what stands in an element `<div t:if="on">` */
    public static function namesThatGoOnBehindSyntax(): iterable
    {
        yield 'comment in the name'                => ['<d{# c #}iv>a</div>'];
        yield 'comment before the name'            => ['<{# c #}div>a</div>'];
        yield 'comment in the name, upper case'    => ['<D{# c #}IV>a</div>'];
        yield 'comment in the name of a closing tag' => ['<div>a</d{# c #}iv>'];
        yield 'condition without a space'          => ['<div{% if on %}class="x"{% endif %}>a</div>'];
        yield 'longer name in a condition'         => ['<div{% if on %}x{% endif %}>a</div>'];
        yield 'script with a longer name'          => ['<script{% if on %}x{% endif %}>f("</div>")</script>'];
        yield 'script in two parts'                => ['<scr{# c #}ipt>f("</div>")</script>'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('namesThatGoOnBehindSyntax')]
    public function aNameThatGoesOnBehindSyntaxFailsCompilationWhereItMayBeThatOfTheElement(string $content): void
    {
        try {
            $this->render("<div t:if=\"on\">\n{$content}b</div>", ['on' => false]);
            self::fail("Compiled: {$content}");
        } catch (TokenizationException $exception) {
            self::assertSame(TmCode::MalformedTag, $exception->errorCode);
            self::assertStringContainsString('Tag name that goes on behind template syntax', $exception->getMessage());
            self::assertSame(2, $exception->position?->line);
        }

        self::assertNotSame('', $this->render($content, ['on' => true]));
    }

    /** @return iterable<string, array{0: string}> */
    public static function outputsInAClosingTag(): iterable
    {
        yield 'output'     => ['{{ on }}'];
        yield 'raw output' => ['{!! on !!}'];
        yield 'statement'  => ['{% set a = 1 %}'];
        yield 'statement after a comment' => ['{# c #}{% set a = 1 %}'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('outputsInAClosingTag')]
    public function aClosingTagThatIsLeftOutHoldsNoOutputAndNoStatement(string $syntax): void
    {
        try {
            $this->render("<div t:if=\"on\"><div>a</div {$syntax}>\n</div {$syntax}>", ['on' => true]);
            self::fail("Compiled: {$syntax}");
        } catch (TokenizationException $exception) {
            self::assertSame(TmCode::MalformedTag, $exception->errorCode);
            self::assertSame("</div {$syntax}>", $exception->subject);
            self::assertSame(2, $exception->position?->line);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function branchesThatOpenAndCloseTheSameElementFailCompilation(): void
    {
        foreach (['{% if on %}<div>{% else %}</div>{% endif %}', "{% if on %}</div>{% elseif s %}{% else %}<div>{% endif %}", '{% for i in [] %}<div>{% else %}</div>{% endfor %}'] as $branches) {
            try {
                $this->render("<div t:if=\"on\"><div>\n{$branches}a</div></div></div>", ['on' => true]);
                self::fail("Compiled: {$branches}");
            } catch (SyntaxException $exception) {
                self::assertSame(TmCode::UnclosedBlock, $exception->errorCode);
                self::assertStringContainsString('one branch of a condition opens it and another one closes it', $exception->getMessage());
                self::assertSame(['<div>', 2], [$exception->subject, $exception->position?->line]);
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anElementEndsAfterAScriptOfAnyLength(): void
    {
        $jit      = (string) ini_set('pcre.jit', '0');
        $template = '<div t:if="on"><script>' . str_repeat('a<b;', 200_000) . '"</div>"</script>b</div>c';

        try {
            self::assertSame('c', $this->render($template, ['on' => false]));
        } finally {
            ini_set('pcre.jit', $jit);
        }
    }

    /** @return iterable<string, array{0: string, 1?: string}> element with `t:if="on"`, and what comes after it */
    public static function elementsWithTheNameOfAVoidOne(): iterable
    {
        yield 'link of a feed'               => ['<link t:if="on">a</link>', '<link>b</link>'];
        yield 'link of a feed, upper case'   => ['<LINK t:if="on">a</LINK>', '<title>b</title>'];
        yield 'link without content'         => ['<link t:if="on" href="a"></link>'];
        yield 'link over lines'              => ["<link\n t:if=\"on\">\n  a\n</link>", "\n<link>b</link>\n"];
        yield 'source with elements'         => ['<source t:if="on"><id>a</id><title>b</title></source>', '<source url="c">d</source>'];
        yield 'image with an end tag'        => ['<img t:if="on" src="a"></img>', '<img src="b">'];
        yield 'link that closes itself'      => ['<link t:if="on" href="a" />', '<link>b</link>'];
        yield 'link of a page'               => ['<link t:if="on" rel="a">', '<link rel="b"><p>c</p>'];
        yield 'link before a feed link'      => ['<link t:if="on" rel="a">', '<link>b</link>'];
        yield 'last link of a page'          => ['<link t:if="on" rel="a">', '<p>b</p>'];
        yield 'line break'                   => ['<br t:if="on">', 'a<br>b'];
        yield 'end tag in a comment'         => ['<link t:if="on" rel="a">', '<!-- </link> -->'];
    }

    #[Test]
    #[DataProvider('elementsWithTheNameOfAVoidOne')]
    public function anElementWithItsOwnClosingTagHasContentWhateverItsName(string $element, string $rest = ''): void
    {
        $shown = str_replace(["\n t:if=\"on\"", ' t:if="on"'], '', $element);

        foreach ([FormatType::Rss, FormatType::Html] as $format) {
            self::assertSame($rest, $this->render($element . $rest, ['on' => false], format: $format));
            self::assertSame($shown . $rest, $this->render($element . $rest, ['on' => true], format: $format));
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> template, what it prints when `on` is false, and when it is true */
    public static function slashesAfterAValueWithoutQuotes(): iterable
    {
        yield 'output'                              => ['<circle t:if="on" cx={{ n }}/>.', '.', '<circle cx=1 />.'];
        yield 'output without spaces'               => ['<input t:if="on" value={{n}}/>.', '.', '<input value=1/>.'];
        yield 'address that goes on after it'       => ['<link t:if="on" href=/a?b={{ n }}&c=d/>.', '.', '<link href=/a?b=1&c=d/>.'];
        yield 'raw output'                          => ['<circle t:if="on" cx={!! n !!}/>.', '.', '<circle cx=1 />.'];
        yield 'output that prints nothing'          => ['<circle t:if="on" cx={{ none }}/>.', '.', '<circle cx="" />.'];
        yield 'text after an output'                => ['<img t:if="on" src=/{{ n }}.png/>.', '.', '<img src=/1.png />.'];
        yield 'condition'                           => ['<circle t:if="on" cx={% if on %}1{% endif %}/>.', '.', '<circle cx=1 />.'];
        yield 'template comment'                    => ["<circle t:if=\"on\"\n cx=1{# c #}/>.", '.', "<circle\n cx=1 />."];
        yield 'class that t:class extends'          => ['<circle t:class="{a: on}" class={{ n }}/>.', '<circle class="1" />.', '<circle class="1 a" />.'];
        yield 'before an element with content'             => ['<rect t:if="on" x={{ n }}/><rect><b/></rect>.', '<rect><b/></rect>.', '<rect x=1 /><rect><b/></rect>.'];
        yield 'before another empty one'                   => ['<circle t:if="on" cx={{ n }}/><circle r="2"/>.', '<circle r="2"/>.', '<circle cx=1 /><circle r="2"/>.'];
        yield 'before another like it'                     => ['<circle t:if="on" cx={{ n }}/><circle cx={{ n }}/>.', '<circle cx=1/>.', '<circle cx=1 /><circle cx=1/>.'];
        yield 'before a link of a feed'                    => ['<link t:if="on" href={{ n }}/><link>a</link>.', '<link>a</link>.', '<link href=1 /><link>a</link>.'];
        yield 'inside an element with its name'            => ['<g><g t:if="on" id={{ n }}/><b/></g>.', '<g><b/></g>.', '<g><g id=1 /><b/></g>.'];
        yield 'inside one, after another like it'          => ['<g><g id={{ n }}/><g t:if="on" id={{ n }}/><b/></g>.', '<g><g id=1/><b/></g>.', '<g><g id=1/><g id=1 /><b/></g>.'];
        yield 'after a closing tag too many'               => ['</g><g t:if="on" id={{ n }}/>.', '</g>.', '</g><g id=1 />.'];
        yield 'content'                                    => ['<a t:if="on" href=/{{ n }}/>b</a>.', '.', '<a href=/1/>b</a>.'];
        yield 'content of a link of a feed'                => ['<link t:if="on" href=/{{ n }}/>a</link>.', '.', '<link href=/1/>a</link>.'];
        yield 'content with an element of its name'        => ['<div t:if="on" id=/{{ n }}/>a<div>b</div>c</div>.', '.', '<div id=/1/>a<div>b</div>c</div>.'];
        yield 'content with an empty one of its name'      => ['<g t:if="on" id=/{{ n }}/><g/>a</g>.', '.', '<g id=/1/><g/>a</g>.'];
        yield 'content, inside one with its name'          => ['<div><div t:if="on" id=/{{ n }}/>a</div>b</div>.', '<div>b</div>.', '<div><div id=/1/>a</div>b</div>.'];
        yield 'content, before another'                    => ['<a t:if="on" href=/{{ n }}/>b</a><a href=/{{ n }}/>c</a>.', '<a href=/1/>c</a>.', '<a href=/1/>b</a><a href=/1/>c</a>.'];
        yield 'content, after another'                     => ['<a href="c">d</a><a t:if="on" href=/{{ n }}/>b</a>.', '<a href="c">d</a>.', '<a href="c">d</a><a href=/1/>b</a>.'];
        yield 'content, after an empty one'                => ['<g id={{ n }}/><g><g t:if="on" id=/{{ n }}/>a</g></g>.', '<g id=1/><g></g>.', '<g id=1/><g><g id=/1/>a</g></g>.'];
        yield 'content, after a directive and an empty one' => ['<g t:if="on">b</g><g id={{ n }}/><g><g t:if="on" id=/{{ n }}/>a</g></g>.', '<g id=1/><g></g>.', '<g>b</g><g id=1/><g><g id=/1/>a</g></g>.'];
        yield 'content, after an empty one with a title'   => ['<g title={{ n }}/><g t:if="on" id=/{{ n }}/>a</g>.', '<g title=1/>.', '<g title=1/><g id=/1/>a</g>.'];
        yield 'content, after an empty one in an element'  => ['<g><g id={{ n }}/><g t:if="on" id=/{{ n }}/>a</g></g>.', '<g><g id=1/></g>.', '<g><g id=1/><g id=/1/>a</g></g>.'];
        yield 'content, after a directive and those two'   => ['<g t:if="on">b</g><g><g id={{ n }}/><g t:if="on" id=/{{ n }}/>a</g></g>.', '<g><g id=1/></g>.', '<g>b</g><g><g id=1/><g id=/1/>a</g></g>.'];
        yield 'content, beside another element'            => ['<b t:if="on" id=/{{ n }}/>a</b><i t:if="on" id=/{{ n }}/>c</i>.', '.', '<b id=/1/>a</b><i id=/1/>c</i>.'];
        yield 'content, before one without an end'         => ['<p t:if="on" id=/{{ n }}/>a</p><p>b', '<p>b', '<p id=/1/>a</p><p>b'];
        yield 'content, in a comment'                      => ['<!--<a t:if="on" href=/{{ n }}/>b</a>-->', '<!---->', '<!--<a href=/1/>b</a>-->'];
        yield 'content, before one in a comment'           => ['<a t:if="on" href=/{{ n }}/>b</a><!--<a t:if="on" href=/{{ n }}/>c</a>-->', '<!---->', '<a href=/1/>b</a><!--<a href=/1/>c</a>-->'];
        yield 'tag inside the element'                     => ['<g t:if="on"><g id={{ n }}/><b/></g>.', '.', '<g><g id=1/><b/></g>.'];
        yield 'tag inside the element, content'            => ['<g t:if="on"><g id={{ n }}/>a</g>b</g>.', '.', '<g><g id=1/>a</g>b</g>.'];
        yield 'tag inside the element, after content'      => ['<g t:if="on"><g id={{ n }}/>a</g><g id={{ n }}/></g>.', '.', '<g><g id=1/>a</g><g id=1/></g>.'];
        yield 'tag inside one that ends like it'           => ['<g t:if="on" id=/{{ n }}/><g id={{ n }}/></g>.', '.', '<g id=/1/><g id=1/></g>.'];
        yield 'tag with content inside one like it'        => ['<g t:if="on" id=/{{ n }}/>a<g id={{ n }}/>b</g>c</g>.', '.', '<g id=/1/>a<g id=1/>b</g>c</g>.'];
    }

    /** `x={{ a }}/>` closes an empty element, unless the closing tags show that it has content: then the slash is a part of the value. */
    #[Test]
    #[DataProvider('slashesAfterAValueWithoutQuotes')]
    public function aSlashAfterAValueWithoutQuotesClosesAnElementWithoutContent(string $template, string $hidden, string $shown): void
    {
        self::assertSame($hidden, $this->render($template, ['on' => false, 'n' => 1]));
        self::assertSame($shown, $this->render($template, ['on' => true, 'n' => 1]));
    }

    /** @return iterable<string, array{0: string, 1: string}> element, what it prints */
    public static function namesInMixedCase(): iterable
    {
        yield 'date of a feed'             => ['<pubDate t:if="on">a</pubDate>', '<pubDate>a</pubDate>'];
        yield 'image of a podcast'         => ['<itunes:newFeed-Url t:if="on" href="a"/>', '<itunes:newFeed-Url href="a" />'];
        yield 'gradient of a drawing'      => ['<linearGradient t:foreach="[1, 2] as i" id="{{ i }}"/>', '<linearGradient id="1" /><linearGradient id="2" />'];
        yield 'element of a page'          => ['<DIV t:class="{b: on}">a<Div>b</dIV></DIV>', '<DIV class="b">a<Div>b</dIV></DIV>'];
        yield 'closing tag in lower case'  => ['<Div t:if="on">a</div>', '<Div>a</Div>'];
        yield 'closing tag in upper case'  => ['<div t:if="on">a</DIV>', '<div>a</div>'];
        yield 'element without content'    => ['<BR t:if="on">a', '<BR>a'];
        yield 'link of a feed'             => ['<Link t:if="on">a</Link>', '<Link>a</Link>'];
    }

    #[Test]
    #[DataProvider('namesInMixedCase')]
    public function anElementKeepsTheSpellingOfItsName(string $element, string $expected): void
    {
        foreach ([FormatType::Rss, FormatType::Html] as $format) {
            self::assertSame($expected, $this->render($element, ['on' => true], format: $format));
        }
    }

    #[Test]
    public function aLoopRepeatsTheContentOfALinkInAFeed(): void
    {
        $feed = '<item><link t:foreach="urls as url">{{ url }}</link></item>';

        self::assertSame('<item><link>/a?b&amp;c</link><link>/d</link></item>', $this->render($feed, ['urls' => ['/a?b&c', '/d']], format: FormatType::Rss));
        self::assertSame('<item></item>', $this->render($feed, ['urls' => []], format: FormatType::Rss));
    }

    #[Test]
    public function anAstProcessorThatRebuildsTheTreeKeepsTheContentOfALink(): void
    {
        $copier = new class extends AbstractAstTransformer implements Processor {
            #[\Override]
            public function process(mixed $input): mixed
            {
                return $input instanceof TemplateNode ? $this->visit($input) : $input;
            }
        };
        $engine = $this->engine(['main' => '<link t:if="on">a</link><br t:if="on">'], FormatType::Rss, new EngineOptions(astProcessor: $copier));

        self::assertSame('<link>a</link><br>', $engine->render('main', ['on' => true])->output);
    }

    /** @return iterable<string, array{0: string}> */
    public static function elementsWithoutAnEnd(): iterable
    {
        yield 'closing tag in a comment'          => ["\n<p t:if=\"on\">a<!-- </p> -->"];
        yield 'closing tag in a value'            => ["\n<p t:if=\"on\">a<b title=\"</p>\">b</b>"];
        yield 'closing tag in a script'           => ["\n<p t:if=\"on\">a<script>\"</p>\"</script>"];
        yield 'one for the element inside'        => ["\n<p t:if=\"on\">a<p title=\"</p>\">b</p>"];
    }

    #[Test]
    public function aPropOfAComponentHidesNoClosingTag(): void
    {
        $engine = $this->engine(['main' => '<p t:if="on"><x-card title="{# </p>" note=\'"\'/>a</p>b', 'card' => '<i>{{ title }}{{ note }}</i>']);
        $engine->addComponentTemplate('card', 'card');

        self::assertSame('b', $engine->render('main', ['on' => false])->output);
        self::assertSame('<p><i>{# &lt;/p&gt;&quot;</i>a</p>b', $engine->render('main', ['on' => true])->output);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('elementsWithoutAnEnd')]
    public function anElementIsNotClosedByATagThatIsText(string $template): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionCode(7013);
        $this->expectExceptionMessage('at line 2 in "main"');

        $this->render($template, ['on' => true]);
    }
}
