<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use KaririCode\Template\Core\Lexer\TagOutline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What is left of a source in its outline is a tag for a browser too, at the same offset. */
final class TagOutlineTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string}> source, outline */
    public static function outlines(): iterable
    {
        yield 'nothing'                       => ['', ''];
        yield 'text and tags'                 => ["it's <b>a</b> < 1 & <br/>", "it's <b>a</b> < 1 & <br/>"];
        yield 'comment'                       => ['a<!-- <b> -->c', 'axxxxxxxxxxxxc'];
        yield 'comment ending with a bang'    => ['<!-- <b> --!>c', 'xxxxxxxxxxxxxc'];
        yield 'empty comments'                => ['<!--><b><!---><b><!----><b>', 'xxxxx<b>xxxxxx<b>xxxxxxx<b>'];
        yield 'comment without an end'        => ['<!-- <b> - -- >', '<!-- <b> - -- >'];
        yield 'value after an open comment'   => ['<!-- <a b="<c>">', '<!-- <a b="xxx">'];
        yield 'character data'                => ['<![CDATA[ a > <b> ]]>c', 'xxxxxxxxxxxxxxxxxxxxxc'];
        yield 'character data without an end' => ['<![CDATA[ <b> ] ]>', '<![CDATA[ <b> ] ]>'];
        yield 'declaration'                   => ['<!DOCTYPE html><b>', '<!DOCTYPE html><b>'];
        yield 'values'                        => ["<a b=\"<c>\" d='<e>' f=g>h</a>", "<a b=\"xxx\" d='xxx' f=g>h</a>"];
        yield 'values with other quotes'      => ["<a b=\"'\" c='\"'><d>", "<a b=\"x\" c='x'><d>"];
        yield 'empty value'                   => ['<a b=""><c>', '<a b=""><c>'];
        yield 'value of a closing tag'        => ['</a b="<c>"><d>', '</a b="xxx"><d>'];
        yield 'quotes that hold no value'     => ['<a "<b>" c>', '<a "<b>" c>'];
        yield 'value before another tag'      => ['<a b="<c>" <d>', '<a b="xxx" <d>'];
        yield 'value without an end'          => ['<a b="<c>', '<a b="<c>'];
        yield 'value after an open value'     => ["<a b='<c d=\"<e>\">", "<a b='<c d=\"xxx\">"];
        yield 'script'                        => ['<script a="b">if (c <d>e) "</b>"</script><f>', '<script a="x">xxxxxxxxxxxxxxxxxx</script><f>'];
        yield 'script in mixed case'          => ["<Script>\"<b>\"</SCRIPT\n><c>", "<Script>xxxxx</SCRIPT\n><c>"];
        yield 'script with a longer name'     => ['<script>"</scripts>"</script>', '<script>xxxxxxxxxxxx</script>'];
        yield 'escaped script'                => ['<script><!-- <script></script> <b> --></script><c>', '<script>xxxxxxxxxxxxxxxxxxxxxxxxxxxxxx</script><c>'];
        yield 'escaped script in upper case'  => ['<SCRIPT><!--<script></script><b>--></SCRIPT>', '<SCRIPT>xxxxxxxxxxxxxxxxxxxxxxxxxxx</SCRIPT>'];
        yield 'escaped script, twice'         => ['<script><!--<script></script><script></script>--></script>', '<script>xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx</script>'];
        yield 'script after the escape'       => ['<script><!-- <script> --></script><b>', '<script>xxxxxxxxxxxxxxxxx</script><b>'];
        yield 'script with an empty comment'  => ['<script><!--><script></script><b>', '<script>xxxxxxxxxxxxx</script><b>'];
        yield 'script without an end'         => ['<script><b></script', '<script><b></script'];
        yield 'script that is never closed'   => ['<script><!--<script></script><b>', '<script><!--<script></script><b>'];
        yield 'style sheet'                   => ['<style><!-- <b> </style><c>', '<style>xxxxxxxxx</style><c>'];
        yield 'text elements'                 => ['<title><b></title><textarea><b></textarea>', '<title>xxx</title><textarea>xxx</textarea>'];
        yield 'text elements around a tag'    => ['<title><b></title><c><title><d></title>', '<title>xxx</title><c><title>xxx</title>'];
        yield 'text element and longer name'  => ['<title></titles><b></title>', '<title>xxxxxxxxxxxx</title>'];
        yield 'text element with its name'    => ['<textarea><textarea></textarea><b>', '<textarea>xxxxxxxxxx</textarea><b>'];
        yield 'text element that closes'      => ['<title/><b><title><c></title>', '<title/><b><title>xxx</title>'];
        yield 'text element without an end'   => ['<title><b><title><c>', '<title><b><title><c>'];
        yield 'output'                        => ['<b>{{ "<c>" }}<d>', '<b>xxxxxxxxxxx<d>'];
        yield 'output in a value'             => ['<b c="{{ d|default(">") }}<e>"><f>', '<b c="xxxxxxxxxxxxxxxxxxxxxxx"><f>'];
        yield 'output as a name'              => ['<{{ a }} b="<c>"><d>', '<xxxxxxx b="xxx"><d>'];
        yield 'statements'                    => ['<b {% if c > d %}e="<f>"{% endif %}>', '<b xxxxxxxxxxxxxxe="xxx"xxxxxxxxxxx>'];
        yield 'template comment'              => ['{# <!-- #}<b>{# --> #}', 'xxxxxxxxxx<b>xxxxxxxxx'];
        yield 'verbatim block'                => ['{% verbatim %}<b>{{{% endverbatim %}<c>', 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx<c>'];
        yield 'output without an end'         => ['<b>{{ "<c>"', '<b>xxxxxxxx'];
        yield 'component'                     => ['<x-a b="{# <c>" d=\'"\' e/><f>', 'xxxxxxxxxxxxxxxxxxxxxxxxx<f>'];
        yield 'end of a component'            => ['<x-a></x-a><b>', 'xxxxx</x-a><b>'];
    }

    #[Test]
    #[DataProvider('outlines')]
    public function onlyTheTagsOfAnHtmlParserAreLeft(string $source, string $outline): void
    {
        self::assertSame($outline, TagOutline::of($source));
        self::assertSame(strlen($source), strlen($outline));
    }

    #[Test]
    public function aScriptOfAnyLengthIsCovered(): void
    {
        $script = str_repeat('a - b < c <!-- "<b>" --> ', 40_000);

        self::assertSame('<script>' . str_repeat('x', strlen($script)) . '</script><b>', TagOutline::of("<script>{$script}</script><b>"));
    }
}
