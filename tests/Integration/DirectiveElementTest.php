<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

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
