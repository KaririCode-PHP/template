<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\Compiler\CodeGenerator\HtmlCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\XmlCodeGenerator;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Lexer\Delimiter;
use KaririCode\Template\Core\Lexer\DirectiveReader;
use KaririCode\Template\Core\Lexer\Tag;
use KaririCode\Template\Core\Lexer\TagReader;
use KaririCode\Template\Core\Lexer\TemplateLexer;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Parser\TemplateParser;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Whatever a template writes as a `t:*` attribute is applied or refused, never written to the page (ADR-006). */
#[CoversClass(TemplateLexer::class)]
#[CoversClass(DirectiveReader::class)]
#[CoversClass(TagReader::class)]
#[CoversClass(Tag::class)]
#[CoversClass(Delimiter::class)]
#[CoversClass(TemplateParser::class)]
#[CoversClass(HtmlCodeGenerator::class)]
#[CoversClass(XmlCodeGenerator::class)]
#[CoversClass(SyntaxException::class)]
#[CoversClass(TokenizationException::class)]
final class DirectiveTest extends TestCase
{
    private const array CONTEXT = ['no' => false, 'yes' => true, 'items' => ['a', 'b'], 'title' => 'T', 'name' => 'title'];

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function applied(): iterable
    {
        yield 'upper case'                             => ['<p T:IF="no">s</p>.', '.'];
        yield 'mixed case, true'                       => ['<p T:If="yes">s</p>.', '<p>s</p>.'];
        yield 'upper-case loop'                        => ['<li T:FOREACH="items as i">{{ i }}</li>', '<li>a</li><li>b</li>'];
        yield 'upper-case classes'                     => ['<p T:Class="{on: yes}" CLASS="c">x</p>', '<p class="c on">x</p>'];
        yield 'prefixed element'                       => ['<svg:g t:if="no">s</svg:g>.', '.'];
        yield 'prefixed element, true'                 => ['<svg:g id="a" t:if="yes"><svg:g>s</svg:g></svg:g>.', '<svg:g id="a"><svg:g>s</svg:g></svg:g>.'];
        yield 'custom element'                         => ['<my-card_v1.2 t:if="no">s</my-card_v1.2>.', '.'];
        yield 'custom element with an accent'          => ['<my-é t:if="yes">s</my-é>.', '<my-é>s</my-é>.'];
        yield 'equals sign in an unquoted value'       => ['<a href=/x?a=1 t:if="no">s</a>.', '.'];
        yield 'equals sign in an unquoted value, true' => ['<a href=/x?a=1 t:if="yes">s</a>.', '<a href=/x?a=1>s</a>.'];
        yield 'slash between attributes'               => ['<p a/b t:if="no">s</p>.', '.'];
        yield 'slash before a directive'               => ['<p a/t:if="yes" b>s</p>.', '<p a/ b>s</p>.'];
        yield 'space after the last slash'             => ['<p t:if="no" / >s</p>.', '.'];
        yield 'slash at the end of an unquoted value'  => ['<a t:if="no" href=/x/>s</a>.', '.'];
        yield 'attribute without its value'            => ['<p t:if="no" title=>s</p>.', '.'];
        yield 'spaces around the equals sign'          => ['<p t:if = "no">s</p>.', '.'];
        yield 'form feed and vertical tab'             => ["<p\fa\vt:if=\"no\">s</p>.", '.'];
        yield 'quotes inside an output'                => ['<a title="{{ gone|default("y") }}" t:if="yes">s</a>', '<a title="y">s</a>'];
        yield 'quotes inside a second output'          => ['<a title="{{ name }} {{ gone|default("y") }}" t:if="yes">s</a>', '<a title="title y">s</a>'];
        yield 'brace in a value'                       => ['<p title="{" t:if="no">s</p>.', '.'];
        yield 'greater-than sign inside a tag'         => ['<p {% if 2 > 1 %}class="x"{% endif %} t:if="yes">s</p>', '<p class="x">s</p>'];
        yield 'output as an attribute'                 => ['<p {{ name|default("a") }} t:if="yes">s</p>', '<p title>s</p>'];
        yield 'directive after a condition'            => ['<p {% if yes %}id="x"{% endif %}t:if="no">s</p>.', '.'];
        yield 'directive inside a condition'           => ['<p {% if no %}t:if="no"{% endif %}>s</p>.', '.'];
        yield 'directive after a comment'              => ['<p title="a"{# c #}t:if="no">s</p>.', '.'];
        yield 'output right after a directive'         => ['<p t:if="yes"{{ name }}>s</p>', '<p title>s</p>'];
        yield 'verbatim attribute beside a directive'  => [
            '<p {% verbatim %}:class="{a: \'>\'}" t:if="shown"{% endverbatim %} t:if="yes">s</p>',
            '<p :class="{a: \'>\'}" t:if="shown">s</p>',
        ];
        yield 'class that prints with quotes'          => ['<p class="{{ gone|default("c") }}" t:class="{on: yes}">x</p>', '<p class="c on">x</p>'];
        yield 'class without quotes'                   => ['<p class=c t:class="{on: yes}">x</p>', '<p class="c on">x</p>'];
        yield 'class without a value'                  => ['<p class t:class="{on: yes}">x</p>', '<p class="on">x</p>'];
        yield 'class with a condition in its value'    => ['<p class={% if yes %}c{% endif %} t:class="{on: yes}">x</p>', '<p class="c on">x</p>'];
        yield 'class after a condition'                => ['<p {% if yes %}id="i"{% endif %} class=c t:class="{on: yes}">x</p>', '<p class="c on" id="i">x</p>'];
        yield 'class of a condition'                   => ['<p {% if yes %} class={{ name }}{% endif %} t:class="{on: yes}">x</p>', '<p class="on"  class=title>x</p>'];
        yield 'class that a condition leaves out'      => ['<p {% if no %} class={{ name }}{% endif %} t:class="{on: yes}">x</p>', '<p class="on" >x</p>'];
        yield 'class left out, before a space'         => ['<p {% if no %} class={{ name }} {% endif %} t:class="{on: yes}">x</p>', '<p class="on" >x</p>'];
        yield 'class left out, with quotes'            => ['<p {% if no %} class="c"{% endif %} t:class="{on: yes}">x</p>', '<p class="on" >x</p>'];
        yield 'class of the other branch'              => ['<p {% if no %} class=c{% else %} class=d{% endif %} t:class="{on: yes}">x</p>', '<p class="on"  class=d>x</p>'];
        yield 'class of a loop'                        => ['<p {% for i in items %} class={{ i }}{% endfor %} t:class="{on: yes}">x</p>', '<p class="on"  class=a class=b>x</p>'];
        yield 'class in quotes between spaces'         => ['<p {% if yes %} class="c" {% endif %} t:class="{on: yes}">x</p>', '<p class="c on"  >x</p>'];
        yield 'condition that starts in the class'     => ['<p class={% if yes %}c title="d"{% endif %} t:class="{on: yes}">x</p>', '<p class="on" class=c title="d">x</p>'];
        yield 'class in the value of another'          => ['<p title=" class=\'x\'" t:class="{on: yes}">x</p>', '<p class="on" title=" class=\'x\'">x</p>'];
        yield 'nested tag with a stray quote'          => ['<div t:if="no"><div "x">s</div>s</div>.', '.'];
        yield 'nested tag that closes itself'          => ['<div t:if="no"><div "x"/>s</div>.', '.'];
        yield 'nested tag that another tag cuts'       => ['<div t:if="yes"><div <div>s</div></div>.', '<div><div <div>s</div></div>.'];
        yield 'in a script'                            => ['<script>let s = \'<p t:if="no">s</p>\';</script>', "<script>let s = '';</script>"];
        yield 'in a comment'                           => ['<!-- <p T:IF="no">s</p> -->', '<!--  -->'];
        yield 'in the value of an attribute'           => ['<b title="<p t:if=\'no\'>s</p>">.</b>', '<b title="">.</b>'];
        yield 'after a quote that never closes'        => ['<b title="o>c</b><p t:if="no">s</p>', '<b title="o>c</b>'];
        yield 'after a comparison'                     => ['<script>if (a <b && c == "d") e();</script><p t:if="no">s</p>', '<script>if (a <b && c == "d") e();</script>'];
        yield 'after a component'                      => ['<x-card title="{#"/><p t:if="no">s</p>.', '<i>{#</i>.'];
        yield 'inside a block'                         => ['<p {% block a %}t:if="no"{% endblock %}>s</p>.', '.'];
        yield 'class on an element that ends a script' => ['<script><p t:class="{on: yes}"></script></p>{{ name }}', '<script><p class="on"></script></p>title'];
        yield 'class after a slash'                    => ['<p id="a"/class="c" t:class="{on: yes}">x</p>', '<p class="c on" id="a">x</p>'];
    }

    #[Test]
    #[DataProvider('applied')]
    public function aDirectiveIsAppliedHoweverItsTagIsWritten(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template));
        self::assertSame($expected, $this->render($template, optimize: false));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function textWithoutDirectives(): iterable
    {
        yield 'directive in text'                => ['<b>Use t:if="a" there</b>', '<b>Use t:if="a" there</b>'];
        yield 'directive in escaped markup'      => ['<code>&lt;p t:if="a"&gt;</code>', '<code>&lt;p t:if="a"&gt;</code>'];
        yield 'directive in a value'             => ['<p title="use t:if=\'a\' there">s</p>', '<p title="use t:if=\'a\' there">s</p>'];
        yield 'directive in a string'            => ['{{ "<p t:if=x>" }}', '&lt;p t:if=x&gt;'];
        yield 'directive in a template comment'  => ['a{# <p t:if=x> #}b', 'ab'];
        yield 'directive in a verbatim block'    => ['{% verbatim %}<p t:if=x t:foo="y">s</p>{% endverbatim %}', '<p t:if=x t:foo="y">s</p>'];
        yield 'verbatim attribute'               => ['<p {% verbatim %}t:foo="y"{% endverbatim %}>s</p>', '<p t:foo="y">s</p>'];
        yield 'verbatim attribute in upper case' => ['<p {% verbatim %}T:FOO="y"{% endverbatim %}>s</p>', '<p T:FOO="y">s</p>'];
        yield 'verbatim end after the element'   => ['<p {% verbatim %}t:if="a">s</p>{% endverbatim %}', '<p t:if="a">s</p>'];
        yield 'verbatim beside a stray quote'    => ['<p {% verbatim %}t:if="a"{% endverbatim %} b"c>s</p>', '<p t:if="a" b"c>s</p>'];
        yield 'verbatim value without quotes'    => ['<p b={% verbatim %}t:if="a"{% endverbatim %}>s</p>', '<p b=t:if="a">s</p>'];
        yield 'comment in the tag'               => ['<p {# t:if="no" #}>s</p>', '<p >s</p>'];
        yield 'comment beside a stray quote'     => ['<p {# t:if="no" #}b"c>s</p>', '<p b"c>s</p>'];
        yield 'comment in an unquoted value'     => ['<p b=c{# t:if="no" #}d>s</p>', '<p b=cd>s</p>'];
        yield 'string beside a stray quote'      => ['<p b="{{ gone|default("t:if=1") }}" c"d>s</p>', '<p b="t:if=1" c"d>s</p>'];
        yield 'string in an unquoted value'      => ['<p b={{ "t:if=1" }}>s</p>', '<p b=t&#x3a;if&#x3d;1>s</p>'];
        yield 'string in the element name'       => ['<h{{ "1 t:if=" }}>s</h1>', '<h1 t:if=>s</h1>'];
        yield 'two strings and a stray quote'    => ['<p {% if "t:if=" == "t:if=" %}b{% endif %} c"d>s</p>', '<p b c"d>s</p>'];
        yield 'verbatim attribute, in spaces'    => ['<p {% verbatim %} t:if="no" {% endverbatim %}>s</p>', '<p  t:if="no" >s</p>'];
        yield 'string of a statement in the tag' => ['<p {% set b = " t:if=\'no\' " %}>s</p>', '<p >s</p>'];
        yield 'directive in a prop'              => ['<x-card title="t:if=1"/>', '<i>t:if=1</i>'];
        yield 'names that only contain it'       => ['<p at:if="a" x-t:if="b" :t:if="c" data-t:foo="d">s</p>', '<p at:if="a" x-t:if="b" :t:if="c" data-t:foo="d">s</p>'];
        yield 'label after a comparison'         => ['<script>let r = a <n ? t:e; b > c</script>', '<script>let r = a <n ? t:e; b > c</script>'];
        yield 'prefixed element'                 => ['<t:if>s</t:if>', '<t:if>s</t:if>'];
        yield 'prefixed element with a value'    => ['<t:if="a">s</t:if="a">', '<t:if="a">s</t:if="a">'];
        yield 'comment and closing'              => ['<!-- t:if="a" --><p>s</p>', '<!-- t:if="a" --><p>s</p>'];
        yield 'less-than sign before a space'    => ['a < p t:if="b" c', 'a < p t:if="b" c'];
    }

    #[Test]
    #[DataProvider('textWithoutDirectives')]
    public function textThatOnlyLooksLikeADirectiveStays(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template));
        self::assertSame($expected, $this->render($template, optimize: false));
    }

    /** @return iterable<string, array{0: string, 1: class-string<CompilationException>, 2: int, 3: string, 4?: int}> template, class, code, message, line */
    public static function refused(): iterable
    {
        $malformed = 'Malformed tag with a directive';
        $unquoted  = 'Directive without an expression in quotes';
        $unknown   = 'Unknown directive (expected t:if, t:foreach or t:class)';
        $misplaced = 'Misplaced directive (t:if, t:foreach and t:class belong in the opening tag of an element)';
        $repeated  = 'Directive given twice in one tag';

        yield 'value without quotes'                => ['<p t:if=no>s</p>', TokenizationException::class, 7011, $unquoted];
        yield 'no value'                            => ["<p>\n<p t:if>s</p>", TokenizationException::class, 7011, $unquoted, 2];
        yield 'missing value'                       => ['<p t:if=>s</p>', TokenizationException::class, 7011, $unquoted];
        yield 'loop without quotes'                 => ['<p t:foreach=items>s</p>', TokenizationException::class, 7011, $unquoted];
        yield 'stray quoted text'                   => ['<p t:if="no" "x">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'stray quote before it'               => ["a\n<p \"x\" t:if=\"no\">s</p>", TokenizationException::class, 7011, $malformed, 2];
        yield 'stray equals sign'                   => ['<p t:if="no" =x>s</p>', TokenizationException::class, 7011, $malformed];
        yield 'quote inside a quoted value'         => ['<p t:if="no" title=\'it\'\'s\'>s</p>', TokenizationException::class, 7011, $malformed];
        yield 'text right after its value'          => ['<p t:if="no"a>s</p>', TokenizationException::class, 7011, $malformed];
        yield 'directive right after a value'       => ['<p title="a"t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'value that never closes'             => ['<p title="a t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'value that closes after another tag' => ['<p title="<b> t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'directive as a value'                => ['<p title= t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'directive as an unquoted value'      => ['<p title= t:if=no>s</p>', TokenizationException::class, 7011, $malformed];
        yield 'tag that never ends'                 => ['<p t:if="no"', TokenizationException::class, 7011, $malformed];
        yield 'tag that another tag cuts'           => ['<p t:if="no" <b>s</b></p>', TokenizationException::class, 7011, $malformed];
        yield 'no-break space before it'            => ["<p\u{A0}t:if=\"no\">s</p>", TokenizationException::class, 7011, $malformed];
        yield 'no-break space between attributes'   => ["<p a\u{A0}t:if=\"no\">s</p>", TokenizationException::class, 7011, $malformed];
        yield 'comma before it'                     => ['<p a=1,t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'output before it'                    => ['<p {{ name }}t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'after one in a comment'              => ['<p {# t:if="yes" #} "x" t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'after one in a string'               => ['<p a={{ "t:if=1" }}t:if=no>s</p>', TokenizationException::class, 7011, $malformed];
        yield 'value that closes after a string'    => ['<p title="{{ "<b" }} t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'dynamic element name'                => ['<{{ name }} t:if="no">s</{{ name }}>', TokenizationException::class, 7011, $malformed];
        yield 'dynamic end of the element name'     => ['<h{{ name }} t:if="no">s</h{{ name }}>', TokenizationException::class, 7011, $malformed];
        yield 'quote in the element name'           => ['<p"x t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'in the element name'                 => ['<b>a b c d e f g</b><p"t:if="no">s</p>', TokenizationException::class, 7011, $malformed];
        yield 'in the element name, without a value' => ['<p"t:if>s</p>', TokenizationException::class, 7011, $malformed];
        yield 'in the element name, after a string' => ['<h{{ "1 t:if=" }}t:if="no">s</h1>', TokenizationException::class, 7011, $malformed];
        yield 'given twice'                         => ["<p t:if=\"no\"\n t:if=\"yes\">s</p>", SyntaxException::class, 7012, $repeated, 2];
        yield 'given twice in another case'         => ['<p t:if="no" T:IF="yes">s</p>', SyntaxException::class, 7012, $repeated];
        yield 'unknown beside a known one'          => ["<p\n t:if=\"yes\"\n t:else=\"no\">s</p>", SyntaxException::class, 7012, $unknown, 3];
        yield 'unknown name'                        => ["<p>a</p>\n<p title=\"b\"\n t:fi=\"no\">s</p>", SyntaxException::class, 7012, $unknown, 3];
        yield 'unknown name in upper case'          => ['<p T:ELSE>s</p>', SyntaxException::class, 7012, $unknown];
        yield 'prefix alone'                        => ['<p t: if="no">s</p>', SyntaxException::class, 7012, $unknown];
        yield 'unknown name after an output'        => ['<p {{ name }}t:foo="no">s</p>', SyntaxException::class, 7012, $unknown];
        yield 'unknown name, dynamic element name'  => ["<{{ name }} a=\"b\"\n t:foo=\"no\">s</{{ name }}>", SyntaxException::class, 7012, $unknown, 2];
        yield 'unknown name, dynamic attribute'     => ['<p {{ name }}="1 > 2" t:foo="no">s</p>', SyntaxException::class, 7012, $unknown];
        yield 'unknown name after a slash'          => ["<p /{# c #}a\n t:foo=\"no\">s</p>", SyntaxException::class, 7012, $unknown, 2];
        yield 'unknown name around a comment'       => ['<p t{# c #}:foo="no">s</p>', SyntaxException::class, 7012, $unknown];
        yield 'known name around a comment'         => ['<p t:{# c #}if="no">s</p>', SyntaxException::class, 7012, $unknown];
        yield 'on a closing tag'                    => ['<p>s</p t:if="no">', SyntaxException::class, 7012, $misplaced];
        yield 'on a component'                      => ["\n<x-a t:if=\"no\">s</x-a>", SyntaxException::class, 7012, $misplaced, 2];
        yield 'on a component in upper case'        => ['<x-a T:IF="no"/>', SyntaxException::class, 7012, $misplaced];
        yield 'on a component, on a line of its own' => ["\n<x-a b=\"c\"\n t:if=\"no\"/>", SyntaxException::class, 7012, $misplaced, 3];
        yield 'on a slot'                           => ['<x-a><x-slot name="b" t:if="no">s</x-slot></x-a>', SyntaxException::class, 7012, $misplaced];
        yield 'in a script'                         => ['<script>let s = "<p t:if=no>s</p>";</script>', TokenizationException::class, 7011, $unquoted];
    }

    /** @param class-string<CompilationException> $class */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refused')]
    public function aDirectiveThatIsNotAppliedStopsTheCompilation(string $template, string $class, int $code, string $message, int $line = 1): void
    {
        $refusal = $this->refusal($template);

        self::assertInstanceOf($class, $refusal);
        self::assertSame("[TM_{$code}] {$message} at line {$line} in \"page\"", $refusal->getMessage());
        self::assertSame($code, $refusal->getCode());
        self::assertSame('page', $refusal->position?->file);
        self::assertSame($line, $refusal->position->line);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRefusedDirectiveIsNamed(): void
    {
        self::assertSame('t:fi', $this->refusal('<p t:fi="no">s</p>')?->subject);
        self::assertSame('t:fi', $this->refusal('<p t{# c #}:fi="no">s</p>')?->subject);
        self::assertSame('t:fi', $this->refusal('<{# c #}p t:fi="no">s</p>')?->subject);
        self::assertSame('T:IF', $this->refusal('<p t:if="no" T:IF="yes">s</p>')?->subject);
        self::assertSame('t:if', $this->refusal('<x-a t:if="no"/>')?->subject);
        self::assertSame('t:foreach', $this->refusal('<p t:foreach>s</p>')?->subject);
        self::assertSame('<p t:if="no" "x">', $this->refusal('<b>a</b><p t:if="no" "x">s</p>')?->subject);
        self::assertSame('<p t:if="no" "x" class="a bc de fg hi jk', $this->refusal('<p t:if="no" "x" class="a bc de fg hi jk lm">s</p>')?->subject);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAttributeOfAFeedFollowsTheSameRule(): void
    {
        $engine = new TemplateEngine(new ArrayLoader([
            'feed'  => '<item t:if="show"><dc:date T:IF="no">s</dc:date><t:x>k</t:x></item>',
            'typo'  => "<item\n t:fi=\"no\">s</item>",
            'whole' => '<item {% verbatim %}t:fi="a"{% endverbatim %}>s</item>',
        ], FormatType::Rss));

        self::assertSame('<item><t:x>k</t:x></item>', $engine->render('feed', ['show' => true, 'no' => false])->output);
        self::assertSame('<item t:fi="a">s</item>', $engine->render('whole')->output);

        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage('Unknown directive (expected t:if, t:foreach or t:class) at line 2 in "typo"');

        $engine->render('typo');
    }

    /** @return iterable<string, array{0: string}> a directive that some render writes into a tag, although the text before it ends the tag */
    public static function directivesInATagOfSomeRender(): iterable
    {
        yield 'in the other branch'       => ['<item {% if a %}>{% else %}t:if="no">{% endif %}s</item>'];
        yield 'in the first branch'       => ['{% if a %}<item {% else %}<b>{% endif %}t:if="no">s</item>'];
        yield 'in upper case'             => ['<item {% if a %}>{% else %}T:IF="no">{% endif %}s</item>'];
        yield 'in the else of a loop'     => ['<item {% for i in list %}>{% else %}t:if="no">{% endfor %}s</item>'];
        yield 'after the branches'        => ['{% if a %}<item>{% else %}<item {% if b %}>{% endif %}{% endif %}t:if="no">s</item>'];
        yield 'after a loop'              => ['<item {% for i in list %}>{% endfor %}t:if="no">s</item>'];
        yield 'after a capture'           => ['<item {% set b %}>{% endset %}t:if="no">s</item>'];
        yield 'under the same condition'  => ['{% if a %}<item {% else %}<b>{% endif %}{% if a %}t:if="no">{% endif %}s</item>'];
        yield 'under another condition'   => ['{% if a %}<item {% endif %}{% set a = 1 %}{% if a %}>{% endif %} t:if="no">s</item>'];
        yield 'after a value alone'       => ['<item {% if a %}>{% else %}b={{ c }} t:if="no">{% endif %}s</item>'];
        yield 'in the content of a slot'  => ['<x-card><item {% if a %}>{% endif %}t:if="no">s</item></x-card>'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('directivesInATagOfSomeRender')]
    public function aDirectiveIsRefusedWhenItIsInATagOnOneWayThroughTheConditions(string $template): void
    {
        foreach ([FormatType::Html, FormatType::Rss] as $format) {
            try {
                $this->render($template, format: $format);
                self::fail("{$format->name} was rendered");
            } catch (SyntaxException $refusal) {
                self::assertSame('[TM_7012] Misplaced directive (t:if, t:foreach and t:class belong in the opening tag of an element) at line 1 in "page"', $refusal->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[TestWith(["<item {% if no %}>{% else %}\n\nT:If=\"no\">{% endif %}s</item>"])]
    #[TestWith(["<item {% if no %}>{% else -%}\n\nT:If=\"no\">{% endif %}s</item>"])]
    #[TestWith(["<item {% if no %}>{% else -%} \n\ta\nT:If=\"no\">{% endif %}s</item>"])]
    public function aMisplacedDirectiveIsNamedWithItsLine(string $template): void
    {
        $refusal = $this->refusal($template);

        self::assertSame('page:3:0', $refusal?->position?->toString());
        self::assertSame('T:If', $refusal->subject);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function directivesInTextOfEveryRender(): iterable
    {
        yield 'after the same condition'  => ['{% if no %}<item {% endif %}{% if no %}>{% endif %} t:if="no"', ' t:if="no"'];
        yield 'after the other condition' => ['{% if no %}<item {% else %}<b {% endif %}{% if not no %}>{% endif %}{% if not no %} t:if="no"{% endif %}', '<b > t:if="no"'];
        yield 'after both branches'       => ['<item {% if no %}a>{% else %}b>{% endif %} t:if="no"', '<item b> t:if="no"'];
        yield 'after a capture'           => ['{% set b %}<item {% endset %}> t:if="no"', '> t:if="no"'];
        yield 'after a macro'             => ['{% macro m() %}<item {% endmacro %}> t:if="no"', '> t:if="no"'];
    }

    #[Test]
    #[DataProvider('directivesInTextOfEveryRender')]
    public function aDirectiveInTextOnEveryWayThroughTheConditionsStays(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template));
        self::assertSame($expected, $this->render($template, format: FormatType::Rss));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDirectiveThatAPartialOrAChildPutsIntoATagIsRefused(): void
    {
        $engine = new TemplateEngine(new ArrayLoader([
            'partial'  => ' t:if="no"',
            'includes' => '<p{% include "partial" %}>s</p>',
            'layout'   => '<p{% block attributes %}{% endblock %}>s</p>',
            'child'    => '{% extends "layout" %}{% block attributes %} t:if="no"{% endblock %}',
        ]));

        foreach (['includes', 'child'] as $name) {
            try {
                $engine->render($name, ['no' => false]);
                self::fail("{$name} was rendered");
            } catch (SyntaxException $refusal) {
                self::assertSame(7012, $refusal->getCode());
                self::assertStringContainsString('Misplaced directive', $refusal->getMessage());
            }
        }
    }

    #[Test]
    public function formatsWithoutMarkupKeepUnknownNames(): void
    {
        $engine = new TemplateEngine(new ArrayLoader(['note' => '<p t:foo="a">s</p> <p t:if="no">h</p>'], FormatType::Text));

        self::assertSame('<p t:foo="a">s</p> ', $engine->render('note', ['no' => false])->output);
    }

    private function render(string $template, bool $optimize = true, FormatType $format = FormatType::Html): string
    {
        $engine = new TemplateEngine(
            new ArrayLoader(['page' => $template, 'card' => '<i>{{ title }}</i>'], $format),
            new EngineOptions(optimize: $optimize),
        );
        $engine->addComponentTemplate('card', 'card');

        return $engine->render('page', self::CONTEXT)->output;
    }

    private function refusal(string $template): ?CompilationException
    {
        try {
            $this->render($template);
        } catch (CompilationException $refusal) {
            return $refusal;
        }

        return null;
    }
}
