<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\SyntaxException;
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
        yield 'verbatim block'                     => ['<p t:if="on">a{% verbatim %}</p>{% endverbatim %}b</p>', '<p>a</p>b</p>'];
    }

    #[Test]
    #[DataProvider('elements')]
    public function aConditionHidesTheElementUpToItsOwnClosingTag(string $element, ?string $shown = null): void
    {
        $hidden = str_starts_with($element, '<!--') ? '<!--  -->' : '';

        self::assertSame("({$hidden})", $this->render("({$element})", ['on' => false, 's' => '"s"']));
        self::assertSame('(' . ($shown ?? str_replace(' t:if="on"', '', $element)) . ')', $this->render("({$element})", ['on' => true, 's' => '"s"']));
    }

    /** @return iterable<string, array{0: string}> element with `t:if="on"` and what comes after it */
    public static function openMarks(): iterable
    {
        yield 'comment without an end'       => ['<p t:if="on">a<!-- b</p>|<p>c</p>'];
        yield 'character data without an end' => ['<p t:if="on">a<![CDATA[ b</p>|<p>c</p>'];
        yield 'text area without an end'     => ['<p t:if="on">a<textarea>b</p>|<p>c</p>'];
        yield 'script without an end'        => ['<p t:if="on">a<script>b</p>|<p>c</p>'];
        yield 'value without an end'         => ['<p t:if="on">a<b title="c</p>|<p>d</p>'];
        yield 'tag that another tag cuts'    => ['<p t:if="on">a <b</p>|<p>c</p>'];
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
        yield 'content with a tag that another cuts'       => ['<p t:if="on" id=/{{ n }}/><p <b>a</b></p>.', '.', '<p id=/1/><p <b>a</b></p>.'];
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
