<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\Core\Security\EscapeContextDetector;
use Dom\Attr;
use Dom\Comment;
use Dom\HTMLDocument;
use Dom\XPath;
use KaririCode\Template\Core\Security\HtmlReading;
use KaririCode\Template\Core\Security\HtmlTokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EscapeContextDetector::class)]
#[CoversClass(HtmlReading::class)]
#[CoversClass(HtmlTokenizer::class)]
final class EscapeContextDetectorTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: HtmlContext}> */
    public static function prefixes(): iterable
    {
        yield 'text'                 => ['<p>Hello ', HtmlContext::Text];
        yield 'less-than in text'    => ['if a < b then ', HtmlContext::Text];
        yield 'quoted attribute'     => ['<div title="', HtmlContext::Attribute];
        yield 'unquoted attribute'   => ['<div title=', HtmlContext::AttrUnquoted];
        yield 'url at value start'   => ['<a href="', HtmlContext::Url];
        yield 'url after prefix'     => ['<a href="/users/', HtmlContext::Attribute];
        yield 'unquoted url'         => ['<a href=', HtmlContext::UrlUnquoted];
        yield 'boolean then url'     => ['<a download href="', HtmlContext::Url];
        yield 'spaces around equals' => ['<a href = "', HtmlContext::Url];
        yield 'space before equals'  => ['<a href ="', HtmlContext::Url];
        yield 'two spaces before it' => ['<a href  = "', HtmlContext::Url];
        yield 'event handler'        => ['<button onclick="', HtmlContext::EventHandler];
        yield 'style attribute'      => ['<p style="color: ', HtmlContext::Style];
        yield 'script body'          => ['<script type="module">let x = ', HtmlContext::Script];
        yield 'after script'         => ['<script>x</script><p>', HtmlContext::Text];
        yield 'style body'           => ['<style>.a { color: ', HtmlContext::Style];
        yield 'comment'              => ['<!-- note ', HtmlContext::HtmlComment];
        yield 'after attribute'      => ['<a href="x">', HtmlContext::Text];
        yield 'uppercase script tag' => ['<SCRIPT>', HtmlContext::Script];

        // Comments
        yield 'after a comment'             => ['<!-- a --><a href="', HtmlContext::Url];
        yield 'dashes inside a comment'     => ['<!-- a -- b <p title="', HtmlContext::HtmlComment];
        yield 'opener that ends itself'     => ['<!--><p title="', HtmlContext::Attribute];
        yield 'opener with a dash, the same' => ['<!---><p title="', HtmlContext::Attribute];
        yield 'empty comment'               => ['<!----><p title="', HtmlContext::Attribute];
        yield 'end with an exclamation mark' => ['<!-- a --!><p title="', HtmlContext::Attribute];
        yield 'one dash before that end'    => ['<!---!><p title="', HtmlContext::HtmlComment];
        yield 'more dashes at the end'      => ['<!-- a ---><p title="', HtmlContext::Attribute];
        yield 'opener inside a comment'     => ['<!-- a <!--><p title="', HtmlContext::Attribute];
        yield 'almost a comment'            => ['<!-x <p title="', HtmlContext::HtmlComment];
        yield 'after almost a comment'      => ['<!-x><p title="', HtmlContext::Attribute];
        yield 'document type'               => ['<!DOCTYPE html><p title="', HtmlContext::Attribute];
        yield 'inside a declaration'        => ['<!x <p title="', HtmlContext::HtmlComment];
        yield 'inside an instruction'       => ['<?x <p title="', HtmlContext::HtmlComment];
        yield 'inside a CDATA section'      => ['<![CDATA[<p title="', HtmlContext::HtmlComment];
        yield 'end tag without a name'      => ['</ <p title="', HtmlContext::HtmlComment];
        yield 'empty end tag'               => ['</><p title="', HtmlContext::Attribute];

        // Scripts and styles
        yield 'script in an escaped script' => ['<script><!-- <script></script>', HtmlContext::Script];
        yield 'the same in upper case'      => ['<SCRIPT><!-- <Script/a></SCRIPT >', HtmlContext::Script];
        yield 'end of an escaped script'    => ['<script><!-- a </script><p title="', HtmlContext::Attribute];
        yield 'second end of it'            => ['<script><!-- <script></script></script><p title="', HtmlContext::Attribute];
        yield 'escape that ends'            => ['<script><!-- <script> --></script><p title="', HtmlContext::Attribute];
        yield 'escape that ends at once'    => ['<script><!--><script></script><p title="', HtmlContext::Attribute];
        yield 'escape that starts again'    => ['<script><!-- --><!-- <script></script>', HtmlContext::Script];
        yield 'longer name in it'           => ['<script><!-- <scripts></script><p title="', HtmlContext::Attribute];
        yield 'longer end tag in it'        => ['<script><!-- <script></scripts></script>', HtmlContext::Script];
        yield 'script outside an escape'    => ['<script> <script></script><p title="', HtmlContext::Attribute];
        yield 'two scripts in an escape'    => ['<script><!-- <script></script> <script></script>', HtmlContext::Script];
        yield 'next script starts fresh'    => ['<script><!--</script><script> <script></script><p title="', HtmlContext::Attribute];
        yield 'style has no escape'         => ['<style><!-- <style></style><p title="', HtmlContext::Attribute];
        yield 'also with a script in it'    => ['<style><!-- <script></style><p title="', HtmlContext::Attribute];
        yield 'end tag with attributes'     => ['<script></script a="b"><p title="', HtmlContext::Attribute];

        // Elements whose text ends only at their end tag
        yield 'comment in a text area'      => ['<textarea><!-- </textarea><p title="', HtmlContext::Attribute];
        yield 'open value in a title'       => ['<title><b a="</title><p title="', HtmlContext::Attribute];
        yield 'script in a text area'       => ['<textarea><script></textarea ><p title="', HtmlContext::Attribute];
        yield 'text area in a title'        => ['<title><textarea></title><!-- </textarea><p title="', HtmlContext::HtmlComment];
        yield 'longer end tag in a title'   => ['<title></titles><!-- </title><p title="', HtmlContext::Attribute];
        yield 'fallback of a frame'         => ['<iframe><!--</iframe><a href="', HtmlContext::Url];

        // Tags and attributes
        yield 'text before a tag'           => ['x<a href="', HtmlContext::Url];
        yield 'less-than sign before a tag' => ['a <<a href="', HtmlContext::Url];
        yield 'equals sign in text'         => ['<p>x="', HtmlContext::Text];
        yield 'equals after a boolean'      => ['<input disabled>a="', HtmlContext::Text];
        yield 'boolean before script body'  => ['<script async>let x = ', HtmlContext::Script];
        yield 'space, then the end'         => ['<input disabled >a="', HtmlContext::Text];
        yield 'space, slash, then the end'  => ['<input disabled />a="', HtmlContext::Text];
        yield 'end in place of a value'     => ['<a href=>x="', HtmlContext::Text];
        yield 'end after spaces for a value' => ['<a href=  >x="', HtmlContext::Text];
        yield 'tag after a missing value'   => ['<a title=><a href="', HtmlContext::Url];
        yield 'script after a missing value' => ['<script async=>let x = ', HtmlContext::Script];
        yield 'slash between attributes'    => ['<a download/href="', HtmlContext::Url];
        yield 'space, slash, attribute'     => ['<a download /href="', HtmlContext::Url];
        yield 'no space between attributes' => ['<a href="x"onclick="', HtmlContext::EventHandler];
        yield 'empty value then handler'    => ['<a title="" onclick="', HtmlContext::EventHandler];
        yield 'unquoted value then handler' => ['<a title=x onclick="', HtmlContext::EventHandler];
        yield 'unquoted value then quoted'  => ['<a href=x title="', HtmlContext::Attribute];
        yield 'unquoted url after prefix'   => ['<a href=/users/', HtmlContext::AttrUnquoted];
        yield 'one unquoted url character'  => ['<a href=/', HtmlContext::AttrUnquoted];
        yield 'space before unquoted url'   => ['<a href= /x', HtmlContext::AttrUnquoted];
        yield 'uppercase url attribute'     => ['<a HREF="', HtmlContext::Url];
        yield 'uppercase unquoted url'      => ['<a HREF=', HtmlContext::UrlUnquoted];
        yield 'uppercase event handler'     => ['<button ONCLICK="', HtmlContext::EventHandler];
        yield 'unquoted event handler'      => ['<button onclick=', HtmlContext::EventHandlerUnquoted];
        yield 'inside unquoted handler'     => ['<button onclick=go(', HtmlContext::EventHandlerUnquoted];
        yield 'srcdoc'                      => ['<iframe srcdoc="', HtmlContext::SrcDoc];
        yield 'unquoted srcdoc'             => ['<iframe srcdoc=', HtmlContext::SrcDoc];
        yield 'after a handler'             => ['<a onclick="go(\'x\')" title="', HtmlContext::Attribute];
        yield 'whitespace before url'       => ["<a href=\" \t", HtmlContext::Url];
        yield 'references before url'       => ['<a href="&#x20;&#9;&Tab;', HtmlContext::Url];
        yield 'text before url'             => ['<a href=" x_', HtmlContext::Attribute];
        yield 'scheme characters before url' => ['<a href=" x-1+2.', HtmlContext::Url];
        yield 'colon before url'            => ['<a href="x:', HtmlContext::Attribute];
        yield 'ampersand before url'        => ['<a href="x&amp;', HtmlContext::Attribute];
        yield 'attribute after a script'    => ['<script>x</script><p title="', HtmlContext::Attribute];
        yield 'vertical tab in a value'     => ["<a title=x\vonclick=\"", HtmlContext::AttrUnquoted];
        yield 'vertical tab in a name'      => ["<a\vhref=\"", HtmlContext::Text];
        yield 'equals sign starts a name'   => ['<a ="title="', HtmlContext::Attribute];
        yield 'equals sign after a slash'   => ['<a title/="', HtmlContext::Text];
        yield 'control character before url' => ['<a href="&#1;&#x1f;&#013;', HtmlContext::Url];
        yield 'null character before url'   => ['<a href="&#0;', HtmlContext::Attribute];
        yield 'two digits before url'       => ['<a href="&#321;', HtmlContext::Attribute];
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function itTracksTheContextAtTheEndOfTheMarkup(string $markup, HtmlContext $expected): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($markup);

        self::assertSame($expected, $detector->currentContext());
    }

    /** The rows above are what the HTML parser of PHP finds, not what this package thinks. */
    #[Test]
    #[DataProvider('prefixes')]
    public function theHtmlParserPutsAnOutputInTheSameContext(string $markup, HtmlContext $expected): void
    {
        $page = HTMLDocument::createFromString("<!DOCTYPE html><body>{$markup}HERE NOW\"'>-->", LIBXML_NOERROR);
        $here = (new XPath($page))->query('(//comment() | //text() | //@*)[contains(., "HERE")]')->item(0);

        self::assertSame($expected, match (true) {
            $here instanceof Comment => HtmlContext::HtmlComment,
            $here instanceof Attr    => self::contextOf($here),
            default                  => match (strtolower($here?->parentElement->localName ?? '')) {
                'script' => HtmlContext::Script,
                'style'  => HtmlContext::Style,
                default  => HtmlContext::Text,
            },
        });
    }

    private static function contextOf(Attr $attribute): HtmlContext
    {
        $isQuoted = str_contains($attribute->value, 'HERE NOW');
        $isStart  = preg_match('/[^\x00-\x20a-zA-Z0-9+.\-]/', strstr($attribute->value, 'HERE', true) ?: '') === 0;

        return match (true) {
            str_starts_with($attribute->name, 'on')       => $isQuoted ? HtmlContext::EventHandler : HtmlContext::EventHandlerUnquoted,
            $attribute->name === 'style'                  => HtmlContext::Style,
            $attribute->name === 'srcdoc'                 => HtmlContext::SrcDoc,
            $attribute->name === 'href' && $isStart       => $isQuoted ? HtmlContext::Url : HtmlContext::UrlUnquoted,
            default                                       => $isQuoted ? HtmlContext::Attribute : HtmlContext::AttrUnquoted,
        };
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function markupReadInTwoPiecesGivesTheSameContext(string $markup, HtmlContext $expected): void
    {
        foreach (range(1, strlen($markup) - 1) as $length) {
            $detector = new EscapeContextDetector();
            $detector->process(substr($markup, 0, $length));
            $detector->process('');

            // A branch of a condition is read by a copy.
            foreach ([clone $detector, $detector] as $reading) {
                $reading->process(substr($markup, $length));

                self::assertSame($expected, $reading->currentContext(), "cut after {$length} bytes");
            }
        }
    }

    /** @return iterable<string, array{0: string, 1: ?string}> */
    public static function javaScriptPositions(): iterable
    {
        yield 'script string'              => ['<script>let s = "', 'string'];
        yield 'script code'                => ['<script>let s = "x"; let n = ', null];
        yield 'data block'                 => ['<script type="text/template"><p title="', null];
        yield 'module'                     => ['<script type="module">let s = \'', 'string'];
        yield 'json'                       => ['<script type="application/ld+json">{"a": "', 'string'];
        yield 'unquoted type'              => ['<script type=text/javascript>let s = "', 'string'];
        yield 'empty type'                 => ['<script type="">let s = "', 'string'];
        yield 'type with parameters'       => ['<script type="TEXT/JAVASCRIPT; charset=utf-8">"', 'string'];
        yield 'other attributes'           => ['<script async src="a.js">let s = "', 'string'];
        yield 'after the script'           => ['<script>let s = "</script>"', null];
        yield 'style body'                 => ['<style>p::after { content: "', null];
        yield 'handler string'             => ['<button onclick="go(\'', 'string'];
        yield 'handler code'               => ['<button onclick="go(', null];
        yield 'decimal reference'          => ['<button onclick="go(&#39;', 'string'];
        yield 'hex reference, no semicolon' => ['<button onclick="go(&#x27 ', 'string'];
        yield 'quot, no semicolon'         => ['<button onclick="go(&quot ', 'string'];
        yield 'quot before a letter'       => ['<button onclick="go(&quotx', null];
        yield 'unquoted handler string'    => ['<button onclick=go(\'', 'string'];
        yield 'handler template literal'   => ['<button onclick="go(`', 'template literal'];
        yield 'new handler, fresh state'   => ['<a onclick="\'" onmouseover="go(', null];
        yield 'text'                       => ['<p>"', null];
        yield 'uppercase type attribute'   => ['<script TYPE="text/template">"', null];
        yield 'json in another attribute'  => ['<script data-x=json type=text/template>"', null];
        yield 'type with spaces'           => ['<script type=" module ">"', 'string'];
        yield 'second script starts fresh' => ['<script>let s = "</script><script>let n = ', null];
        yield 'import map'                 => ['<script type="importmap">{"imports": {"', 'string'];
        yield 'speculation rules'          => ['<script type="speculationrules">{"prefetch": [{"', 'string'];
        yield 'ecmascript'                 => ['<script type="application/ecmascript">let s = "', 'string'];
        yield 'jscript'                    => ['<script type="text/jscript">let s = "', 'string'];
        yield 'livescript'                 => ['<script type="text/livescript">let s = "', 'string'];
        yield 'plain text block'           => ['<script type="text/plain">let s = "', null];
        yield 'shader block'               => ['<script type="x-shader/x-vertex">let s = "', null];
        yield 'type with a reference'      => ['<script type="module&#32;">let s = "', 'string'];
        yield 'escaped script'             => ["<script><!-- <script></script>\nlet s = \"", 'string'];
        yield 'after a comment end tag'    => ['<!--><script>let s = "', 'string'];
        yield 'sample in a text area'      => ['<textarea><script>go("', 'string'];
        yield 'line ends in a handler'     => ['<button onclick="a // it\'s &#13; go(\'', 'string'];
        yield 'the same in hexadecimal'    => ['<button onclick="a // it\'s &#xA; go(\'', 'string'];
        yield 'block comment in a script'  => ['<script>/* it\'s **/ go("', 'string'];
        yield 'substitution in a template' => ['<script>let s = `a ${ go("', 'string'];
        yield 'HTML comment in a script'   => ["<script>go() <!-- it's\n go('", 'string'];
        yield 'end of one in a script'     => ["<script>\n--> it's\n go('", 'string'];
        yield 'escaped line end'           => ["<script>let s = 'a \\\r\n b", 'string'];
    }

    #[Test]
    #[DataProvider('javaScriptPositions')]
    public function itTellsWhenAnOutputWouldSitInsideAJavaScriptLiteral(string $markup, ?string $expected): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($markup);

        self::assertSame($expected, $detector->javaScriptEnclosure());
    }

    #[Test]
    #[DataProvider('javaScriptPositions')]
    public function javaScriptReadInTwoPiecesGivesTheSameEnclosure(string $markup, ?string $expected): void
    {
        foreach (range(1, strlen($markup) - 1) as $length) {
            $detector = new EscapeContextDetector();
            $detector->process(substr($markup, 0, $length));
            $detector->process(substr($markup, $length));

            self::assertSame($expected, $detector->javaScriptEnclosure(), "cut after {$length} bytes");
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: HtmlContext}> before the output, after it, context */
    public static function aroundAnOutput(): iterable
    {
        yield 'dashes from a comment'       => ['<!-- a -', '-><p title="', HtmlContext::Attribute];
        yield 'end right after a value'     => ['<!-- a ', '><p title="', HtmlContext::Attribute];
        yield 'dash right after a value'    => ['<!--', '-><p title="', HtmlContext::Attribute];
        yield 'mark right after a value'    => ['<!-- a ', '-!><p title="', HtmlContext::Attribute];
        yield 'mark after the first value'  => ['<!--', '!><p title="', HtmlContext::Attribute];
        yield 'text after a value'          => ['<!-- a ', ' ><p title="', HtmlContext::HtmlComment];
        yield 'comment that goes on'        => ['<!-- a ', '><p title="--><a href="', HtmlContext::UrlUnquoted];
        yield 'the same after a dash'       => ['<!--', '-><p title="--><a href="', HtmlContext::UrlUnquoted];
        yield 'comment that ends for sure'  => ['<!-- a ', '--><p title="--><a href="', HtmlContext::Text];
        yield 'less-than sign before it'    => ['a <', 'p title="', HtmlContext::Attribute];
        yield 'end tag before it'           => ['a </', 'p title="', HtmlContext::Attribute];
        yield 'name of an element'          => ['<', ' a href="', HtmlContext::Url];
        yield 'name of an attribute'        => ['<p ', '="', HtmlContext::Attribute];
        yield 'the same without quotes'     => ['<p ', ' = ', HtmlContext::AttrUnquoted];
        yield 'name after another attribute' => ['<a href="/" ', '="', HtmlContext::Attribute];
        yield 'start of such a name'        => ['<p ', 'href="', HtmlContext::Url];
        yield 'space before it'             => ['a < ', 'p title="', HtmlContext::Text];
        yield 'less-than sign in a title'   => ['<title>a <', 'p title="', HtmlContext::Text];
        yield 'less-than sign in a comment' => ['<!-- <', 'p title="', HtmlContext::HtmlComment];
        yield 'less-than sign in a value'   => ['<a b="<', 'p title="', HtmlContext::Text];
        yield 'less-than sign in a script'  => ['<script>a <', 'p title="', HtmlContext::Script];
        yield 'declaration before it'       => ['<!', '--><p title="', HtmlContext::Attribute];
        yield 'end of a declaration'        => ['<!x ', '><p title="', HtmlContext::Attribute];
        yield 'name that it completes'      => ['<scr', 'ipt><p title="', HtmlContext::Attribute];
        yield 'end tag of a script'         => ['<script>a </scr', 'ipt><p title="', HtmlContext::Script];
        yield 'escape of a script'          => ['<script>a <!-', '- <script></script><p title="', HtmlContext::Attribute];
        yield 'value of an attribute'       => ['<p title="', '" class="', HtmlContext::Attribute];
        yield 'space after a name'          => ['<a href ', '="', HtmlContext::Url];
        yield 'reference in a handler'      => ['<p onclick="&#3', '9;" title="', HtmlContext::Attribute];
    }

    /** What an output prints is not known: it may be nothing, and in a comment it may end with dashes. */
    #[Test]
    #[DataProvider('aroundAnOutput')]
    public function anOutputEndsWhatStandsBeforeIt(string $before, string $after, HtmlContext $expected): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($before);
        $detector->markValueEmitted();
        $detector->process($after);

        self::assertSame($expected, $detector->currentContext());
    }

    #[Test]
    public function aScriptTypeWrittenByAnOutputCountsAsCode(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<script type="text/');
        $detector->markValueEmitted();
        $detector->process('">let s = "');

        self::assertSame('string', $detector->javaScriptEnclosure());
    }

    #[Test]
    public function aScriptTypeCanSpanFragments(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<script type="text/java');
        $detector->process('script">"');

        self::assertSame('string', $detector->javaScriptEnclosure());
    }

    #[Test]
    public function anEmittedValueIsFollowedByDivisionNotARegularExpression(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<script>let x = ');
        $detector->markValueEmitted();
        $detector->process(' / "');

        self::assertSame('string', $detector->javaScriptEnclosure());

        $detector->reset();
        $detector->process('<script>let x = / "');

        self::assertSame('regular expression', $detector->javaScriptEnclosure());
    }

    #[Test]
    public function urlContextLastsUntilLiteralTextTheUrlParserKeeps(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a href="');
        $detector->markValueEmitted();

        // The output may print nothing, so the next one can still start the URL.
        self::assertSame(HtmlContext::Url, $detector->currentContext());

        $detector->process(' &#32;');
        self::assertSame(HtmlContext::Url, $detector->currentContext());

        $detector->process('/x');
        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
    }

    #[Test]
    public function stateSpansMultipleFragments(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<img alt');
        $detector->process('="');

        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
    }

    #[Test]
    public function anAttributeNameCanSpanFragments(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a hr');
        $detector->process('ef=');

        self::assertSame(HtmlContext::UrlUnquoted, $detector->currentContext());
    }

    /** @return iterable<string, array{0: string, 1: string, 2: HtmlContext}> the text before an output and the one after it, and the context at the end */
    public static function aroundAValueWithoutQuotes(): iterable
    {
        yield 'space'                    => ['<a class=', ' title="', HtmlContext::AttrUnquoted];
        yield 'every space of HTML'      => ['<a class=', "\t\n\f\r title=\"", HtmlContext::AttrUnquoted];
        yield 'vertical tab'             => ['<a class=', "\x0B title=\"", HtmlContext::Attribute];
        yield 'quote'                    => ['<a class=', '"y title="', HtmlContext::AttrUnquoted];
        yield 'apostrophe'               => ['<a class=', "'y title='", HtmlContext::AttrUnquoted];
        yield 'more of the value'        => ['<a class=', '-y title="', HtmlContext::Attribute];
        yield 'end of the tag'           => ['<a class=', '><a title="', HtmlContext::Attribute];
        yield 'attribute after the next' => ['<a class=', ' title="y" id="', HtmlContext::Attribute];
        yield 'quoted value'             => ['<a class="', '" title="', HtmlContext::Attribute];
    }

    #[Test]
    #[DataProvider('aroundAValueWithoutQuotes')]
    public function aValueWithoutQuotesMayBeMissing(string $before, string $after, HtmlContext $expected): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($before);
        $detector->markValueEmitted();
        $detector->process($after);

        self::assertSame($expected, $detector->currentContext());
    }

    #[Test]
    public function aValueThatTheCompiledCodeCompletesIsNotMissing(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a class=');

        self::assertTrue($detector->noteValueStart());
        self::assertFalse($detector->mayLackValue());

        $detector->markValueEmitted();

        self::assertTrue($detector->mayLackValue());

        $detector->completeValue();

        self::assertFalse($detector->mayLackValue());
        self::assertSame(HtmlContext::AttrUnquoted, $detector->currentContext());

        $detector->process(' title="');

        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
        self::assertFalse($detector->noteValueStart());
    }

    /** @return iterable<string, array{0: list<string>, 1: bool}> what the branches write before `=`, and whether each of them expects a value after it */
    public static function startsOfAValue(): iterable
    {
        yield 'names'             => [['<a class', '<b id'], true];
        yield 'name and handler'  => [['<a class', '<b onclick'], true];
        yield 'name and quote'    => [['<a class', '<b title="'], false];
        yield 'quote and name'    => [['<b title="', '<a class'], false];
        yield 'name and text'     => [['<a class', 'class'], false];
        yield 'text only'         => [['class', '<b>id'], false];
    }

    /** @param non-empty-list<string> $parts */
    #[Test]
    #[DataProvider('startsOfAValue')]
    public function theCompiledCodeSeesAMissingValueWhereEveryBranchExpectsOne(array $parts, bool $expected): void
    {
        $detector = self::afterOneOf(new EscapeContextDetector(), $parts) ?? self::fail('Too many places.');
        $detector->process('=');

        self::assertSame($expected, $detector->noteValueStart());

        $detector->markValueEmitted();

        self::assertSame($expected, $detector->mayLackValue());
    }

    #[Test]
    public function whatWasNotedIsOfNoUseAfterMoreTextOrInAnotherBuffer(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a class=');
        $detector->noteValueStart();
        $detector->allowNoValue();

        $noText = clone $detector;
        $noText->process('');
        $text = clone $detector;
        $text->process('-');
        $buffer = clone $detector;
        $buffer->forgetValueStart();

        self::assertTrue($detector->mayLackValue());
        self::assertTrue($noText->mayLackValue());
        self::assertFalse($text->mayLackValue());
        self::assertFalse($buffer->mayLackValue());
    }

    #[Test]
    public function aValueIsCompletedAfterEachBranchThatExpectsOne(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a');
        $ends = [];

        foreach ([' class=', ' id=', ' hidden'] as $index => $text) {
            $end = clone $detector;
            $end->process($text);
            $end->noteValueStart();

            if ($index === 1) {
                $end->markValueEmitted();
            }

            $ends[] = $end;
        }

        $next = EscapeContextDetector::afterOneOf($ends) ?? self::fail('Too many places.');
        $next->completeValue();
        $next->process(' title="');

        self::assertSame(HtmlContext::Attribute, $next->currentContext());
    }

    /**
     * The detector after one of the parts, each of them written when the condition with its number holds.
     *
     * @param list<string> $parts
     */
    private static function afterOneOf(EscapeContextDetector $before, array $parts): ?EscapeContextDetector
    {
        $ends = [];

        foreach ($parts as $number => $part) {
            $end = clone $before;
            $end->assume(["c{$number}" => true]);
            $end->process($part);
            $ends[] = $end;
        }

        self::assertNotEmpty($ends);

        return EscapeContextDetector::afterOneOf($ends);
    }

    /** @return iterable<string, array{0: string, 1: list<string>, 2: ?HtmlContext, 3: ?bool}> before, parts, context, start of the URL */
    public static function parts(): iterable
    {
        yield 'none wrote'              => ['<a href="', ['', ' '], HtmlContext::Url, true];
        yield 'one wrote'               => ['<a href="', ['/x', ''], HtmlContext::Url, null];
        yield 'all wrote'               => ['<a href="', ['/x', '/y'], HtmlContext::Attribute, false];
        yield 'one wrote, unquoted'     => ['<a href=', ['/x', ''], HtmlContext::UrlUnquoted, null];
        yield 'all closed the value'    => ['<a href="', ['/x"', '"'], HtmlContext::Text, false];
        yield 'one opened an attribute' => ['<p ', ['title="', ''], HtmlContext::AttrUnquoted, false];
        yield 'one opened a quote'      => ['<p title=', ['"', ''], HtmlContext::AttrUnquoted, false];
        yield 'url or attribute'        => ['<img ', ['src="', 'title="'], HtmlContext::Url, true];
        yield 'url or unquoted value'   => ['<img ', ['src="', 'title='], HtmlContext::UrlUnquoted, true];
        yield 'url or handler'          => ['<a ', ['href="', 'onclick="'], null, true];
        yield 'handler or url'          => ['<a ', ['onclick="', 'href="'], null, true];
        yield 'url or document'         => ['<iframe ', ['src="', 'srcdoc="'], null, true];
        yield 'document or style'       => ['<iframe ', ['srcdoc="', 'style="'], null, false];
        yield 'style or attribute'      => ['<p ', ['style="', 'title="'], null, false];
        yield 'script or text'          => ['<p>', ['<script>', ''], null, false];
        yield 'attribute or text'       => ['<p ', ['title="', '>'], HtmlContext::Attribute, false];
        yield 'name in a tag, or text'  => ['<p', [' ', '>'], HtmlContext::Text, false];
        yield 'attribute or a comment'  => ['<p>', ['<b title="', '<!-- ', ''], HtmlContext::Attribute, false];
        yield 'script or a comment'     => ['<p>', ['<script>', '<!-- '], HtmlContext::Script, false];
        yield 'comments'                => ['<p>', ['<!-- ', '<!-- a -'], HtmlContext::HtmlComment, false];
        yield 'same markup, new place'  => ['<p>', ['<script>', '<script>let a = 1;'], HtmlContext::Script, false];
        yield 'name of the tag'         => ['<', ['a href="', 'b'], HtmlContext::UrlUnquoted, true];
        yield 'nothing inside a mark'   => ['<a href="&#x', ['', ''], HtmlContext::Attribute, false];
    }

    /** @param list<string> $parts */
    #[Test]
    #[DataProvider('parts')]
    public function anOutputAfterOneOfThePartsIsSafeAfterEach(string $before, array $parts, ?HtmlContext $expected, ?bool $start): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($before);

        $next = self::afterOneOf($detector, $parts);

        self::assertSame($expected, $next?->commonContext());
        self::assertSame($expected ?? HtmlContext::Style, $next?->currentContext());
        self::assertSame($start, $next->urlStart());
    }

    /** @return iterable<string, array{0: list<string>, 1: HtmlContext, 2: ?HtmlContext}> parts, preferred, context */
    public static function preferences(): iterable
    {
        yield 'safe at both'              => [['<p style="', '<p title="'], HtmlContext::Style, HtmlContext::Style];
        yield 'code or text'              => [['<script>', '<p>'], HtmlContext::Script, HtmlContext::Script];
        yield 'not safe in the script'    => [['<script>', '<p>'], HtmlContext::Text, null];
        yield 'not safe in the attribute' => [['<p title="', '<p>'], HtmlContext::Text, HtmlContext::Attribute];
        yield 'more than is needed'       => [['<p title="', '<p>'], HtmlContext::Style, HtmlContext::Attribute];
        yield 'only one place'            => [['<p title="', '<b title="'], HtmlContext::Style, HtmlContext::Attribute];
    }

    /** @param list<string> $parts */
    #[Test]
    #[DataProvider('preferences')]
    public function anOutputGetsThePreferredEscapingWhereItIsSafeAfterEachPart(array $parts, HtmlContext $preferred, ?HtmlContext $expected): void
    {
        self::assertSame($expected, self::afterOneOf(new EscapeContextDetector(), $parts)?->commonContext($preferred));
    }

    #[Test]
    public function aKnownConditionEndsTheWaysThatItContradicts(): void
    {
        $detector = self::afterOneOf(new EscapeContextDetector(), ['<style>', '<p title="']);

        self::assertNull($detector?->commonContext());

        $detector->assume(['c0' => false]);
        self::assertSame(HtmlContext::Attribute, $detector->commonContext());

        // No way is left; the markup is read on from where it was.
        $detector->assume(['c1' => false]);
        self::assertSame(HtmlContext::Attribute, $detector->commonContext());
    }

    #[Test]
    public function aPartThatNoWayLeadsToDoesNotCount(): void
    {
        $possible = new EscapeContextDetector();
        $possible->process('<style>');
        $possible->assume(['c0' => true]);

        $impossible = clone $possible;
        $impossible->assume(['c0' => false]);
        $possible->process('</style>');

        self::assertSame(HtmlContext::Text, EscapeContextDetector::afterOneOf([$impossible, $possible])?->commonContext());
        self::assertSame(HtmlContext::Style, EscapeContextDetector::afterOneOf([$impossible])?->commonContext());
    }

    #[Test]
    public function aConditionIsForgottenWithItsVariable(): void
    {
        $detector = new EscapeContextDetector();
        $detector->assume(["\$a['x'] == 1" => true, "\$a['y']" => true]);

        $other = clone $detector;
        $other->forget("'x'");
        $other->process('<style>');
        $other->assume(["\$a['x'] == 1" => false]);
        $next = EscapeContextDetector::afterOneOf([$other]);

        self::assertSame(HtmlContext::Style, $next?->commonContext());

        $detector->assume(["\$a['y']" => false]);
        $joined = EscapeContextDetector::afterOneOf([$detector, $other]);

        self::assertSame(HtmlContext::Style, $joined?->commonContext());

        $other->forget('');
        $other->assume(["\$a['y']" => false]);

        self::assertSame(HtmlContext::Style, EscapeContextDetector::afterOneOf([$detector, $other])?->commonContext());
    }

    #[Test]
    public function whatACaptureLeavesOpenMayBeOpenAfterIt(): void
    {
        $detector = new EscapeContextDetector();
        $script   = clone $detector;
        $script->process('<script>');

        self::assertTrue($detector->mayGoOnFrom($script));
        self::assertSame(HtmlContext::Script, $detector->commonContext());

        $style = new EscapeContextDetector();
        $style->process('<style>');

        self::assertTrue($detector->mayGoOnFrom($style));
        self::assertSame(HtmlContext::Style, $detector->commonContext());

        $detector->process('</style>');

        self::assertSame(HtmlContext::Text, $detector->commonContext());
    }

    #[Test]
    public function theEndOfACaptureIsKnownOnlyUnderConditionsThatLedToThatPlace(): void
    {
        $before = self::afterOneOf(new EscapeContextDetector(), ['<script>', '<p>']) ?? self::fail('Too many places.');
        $script = new EscapeContextDetector();
        $script->process('<script>');

        $known = clone $script;
        $known->assume(['c0' => true, 'c1' => true]);
        $same = clone $before;
        $same->mayGoOnFrom($known);
        $same->assume(['c1' => true, 'c0' => false]);

        self::assertSame(HtmlContext::Text, $same->commonContext());

        $script->assume(['c0' => false, 'c1' => true]);
        $other = clone $before;
        $other->mayGoOnFrom($script);
        $other->assume(['c1' => true, 'c0' => false]);

        self::assertNull($other->commonContext());
    }

    #[Test]
    public function theEndsOfACaptureCountAmongThePlaces(): void
    {
        $names = array_map(static fn(int $number): string => "<a{$number}", range(1, 64));
        $most  = self::afterOneOf(new EscapeContextDetector(), array_slice($names, 1)) ?? self::fail('Too many places.');
        $more  = self::afterOneOf(new EscapeContextDetector(), $names) ?? self::fail('Too many places.');

        self::assertTrue((new EscapeContextDetector())->mayGoOnFrom($most));
        self::assertFalse((new EscapeContextDetector())->mayGoOnFrom($more));
    }

    #[Test]
    public function aUrlIsBeingWrittenWhereOneOfThePartsOpenedIt(): void
    {
        $before = new EscapeContextDetector();

        self::assertFalse($before->isInUrl());
        self::assertFalse(self::afterOneOf($before, ['<a href="/x">', '<p title="'])?->isInUrl());
        self::assertTrue(self::afterOneOf($before, ['<a href="/x', '<p title="'])?->isInUrl());
        self::assertTrue(self::afterOneOf($before, ['<a href=', '<a href="/x'])?->isInUrl());
    }

    #[Test]
    public function placesThatAreTheSameCountOnce(): void
    {
        $names  = array_map(static fn(int $number): string => "<a{$number}", range(1, 65));
        $before = new EscapeContextDetector();

        self::assertNull(self::afterOneOf($before, $names));
        self::assertNotNull(self::afterOneOf($before, array_slice($names, 1)));
        self::assertNotNull(self::afterOneOf($before, array_map(static fn(string $name): string => "{$name}>", $names)));
        self::assertNotNull(self::afterOneOf($before, [...array_slice($names, 1), ...array_slice($names, 1)]));
    }

    /** @return list<string> markup that leaves the reading at places which differ in one thing only; `§` is an output */
    private static function placesInMarkup(): array
    {
        return [
            // Text, comments and names
            '', 'a', '<', '</', '<!', '<!-', '<!-->', '<!-- ', '<!-- a -', '<!-- a --', '<!-- a --!', '<!-- a§-', '<![CDATA[', '<?', '<b', '</b', '<b>', '<a§', '<b t', '<b T', '<b t:if',
            '<b a', '<b a ', '<b onclick', '<b href', '<b href ', '<b type', '<script', '</script', '<script ', '</script ', '<script a', '<script a ', '<script type', '<style', '<title', '<B HREF="',
            // Values
            '<b a=', '<b a= ', '<b a="', "<b a='", '<b a="x', '<b a=x', '<b c="', '<b type=a ', '<b type="', '<script a="', '<script type=', '<script type="', '<script type="text/', '<script type="§',
            '<b href=', '<b href="', "<b href='", '<b href="x', '<b href="/', '<b href="&', '<b href="&#x2', '<b href="&#x20;', '<b href=/', '<b href="§',
            '<b onclick=', '<b onclick="', "<b onclick='", '<b onclick="\'', '<b onclick="&#39;', '<b onclick="a', '<b onclick="a =', '<b style="', '<b style=', '<b srcdoc="', '<b srcdoc=',
            '<b a=§', '<b a= §', '<b href=§', '<b type=§', '<b onclick=§', '<b style=§', '<b srcdoc=§', '<script type=§',
            // Elements with a text of their own
            '<style>', '<style></style', '<title>', '<textarea>', '<textarea></title>', '<textarea></textarea>', '<textarea></textarea', '<xmp>', '<plaintext>',
            '<script type="text/plain"', '<script type="text/plain">', '<script type="text/plain"><!--', '<script type=module>', '<script type=a', '<script type=a ',
            '<script>', '<script><!--', "<script><!--\n", "<script><!--\n<script>", '<script><!-- <script', '<script><!-- <script>', '<script></script', '<script></script>', '<script>x</scrip',
            // JavaScript
            '<script>a', '<script>a ', '<script>a = ', "<script>a =\n", '<script>a++', '<script>a + +', '<script>return', '<script>)', '<script>§', '<script>"', "<script>'", '<script>"\\', "<script>\n",
            '<script>`', '<script>`${', '<script>`${{', '<script>`${`', '<script>/', '<script>/a', '<script>/[', '<script>a /', '<script>//', '<script>/*', '<script>/* *',
        ];
    }

    /** What an output meets after $text, and the directive in it. */
    private static function after(HtmlReading $reading, string $text): string
    {
        $next  = clone $reading;
        $colon = $next->read($text);

        return json_encode([$colon, $next->markup->context()->name, $next->markup->urlStart(), $next->markup->isInTag(), $next->markup->javaScriptEnclosure()], JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function aNameOfAnElementThatIsNotCompleteIsAPlaceOfItsOwn(): void
    {
        $place = static function (string $markup): string {
            $tokenizer = new HtmlTokenizer();
            $tokenizer->read($markup);

            return $tokenizer->place();
        };

        self::assertNotEquals($place('<b'), $place('<scr'));
        self::assertNotEquals($place('</scr'), $place('<scr'));
        self::assertEquals($place('<SCR'), $place('<scr'));
    }

    #[Test]
    public function readingsAtTheSamePlaceGoOnAlike(): void
    {
        $texts  = [
            '', 'a', '-', '->', '-->', '>', '!>', '"', "'", '`', '}', '}`', '/', '/a', '*/', "\n", ' ', '=', '="', '=\'', ' href="', 'ref="', 'if="', ':if', 'x2F;', '"> "', 'in>', 'cript>"',
            '><p title="', '"><p title="', ' ><p title="', '>"', '"', ' type="text/plain">"', 'text/plain">"', ' type=module>"', ' /"/ + "', '); "', "\n--> \"", '--> "',
            '<!-- </script><p title="', '<!-- </style><p title="', '<!-- </title><p title="', '<!-- </textarea><p title="', '<!-- </xmp><p title="', '<script></script><p title="', '-- <script>"</script>', 'script></script>"',
        ];
        $places = [];

        foreach (self::placesInMarkup() as $markup) {
            $reading = new HtmlReading();

            foreach (explode('§', $markup) as $index => $text) {
                if ($index > 0) {
                    $reading->valueEmitted();
                }

                $reading->read($text);
            }

            $places[$reading->place()][$markup] = array_map(static fn(string $text): string => self::after($reading, $text), $texts);
        }

        self::assertGreaterThan(80, count($places));

        foreach ($places as $readings) {
            self::assertCount(1, array_unique($readings, SORT_REGULAR), implode(' | ', array_keys($readings)));
        }
    }

    #[Test]
    public function aScriptTypeThatOnlyOnePartWroteCountsAsCode(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<script');

        $typed = clone $detector;
        $typed->process(' type="text/template"');

        $next = EscapeContextDetector::afterOneOf([clone $typed, $detector]);
        $next?->process('>let s = "');

        self::assertSame('string', $next?->javaScriptEnclosure());

        $typed->process('>let s = "');

        self::assertNull($typed->javaScriptEnclosure());
    }

    /** @return iterable<string, array{0: list<string>}> what the branches write */
    public static function scriptsThatRunInOneBranch(): iterable
    {
        yield 'type last'        => [['<script async', '<script type="text/template"']];
        yield 'type first'       => [['<script type="text/template"', '<script async']];
        yield 'name last'        => [['<script async', '<script type="text/template" async']];
        yield 'name first'       => [['<script type="text/template" async', '<script async']];
        yield 'whole tag, last'  => [['<script>', '<script type="text/template">']];
        yield 'whole tag, first' => [['<script type="text/template">', '<script>']];
    }

    /** @param non-empty-list<string> $parts */
    #[Test]
    #[DataProvider('scriptsThatRunInOneBranch')]
    public function aScriptThatRunsInOneBranchCountsAsCode(array $parts): void
    {
        $next = self::afterOneOf(new EscapeContextDetector(), $parts);
        $next?->process(str_ends_with($parts[0], '>') ? 'let s = "' : '>let s = "');

        self::assertSame('string', $next?->javaScriptEnclosure());
    }

    #[Test]
    public function aReferenceGoesOnAfterTheRenderToldWhereTheUrlStarts(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a href="/x&');
        $detector->assumeUrlStart(true);
        $detector->process('#32;');

        self::assertTrue($detector->urlStart());
    }

    #[Test]
    public function aMarkGoesOnAfterPartsThatWroteNothing(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<');

        $next = self::afterOneOf($detector, ['', '']);
        $next?->process('a href="');

        self::assertSame(HtmlContext::Url, $next?->currentContext());
        self::assertSame(HtmlContext::Text, $detector->currentContext());
    }

    #[Test]
    public function aCopyGoesOnForItself(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<!-- a -');

        $copy = clone $detector;
        $copy->process('-><script>let s = "');
        $detector->process(' b');

        self::assertSame('string', $copy->javaScriptEnclosure());
        self::assertSame(HtmlContext::HtmlComment, $detector->currentContext());

        $detector->process('--><p title="');

        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
    }

    #[Test]
    public function xmlHasNoElementWithATextOfItsOwn(): void
    {
        $detector = EscapeContextDetector::forXml();
        $detector->process('<rss><title><a t:x="');

        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
        self::assertSame(16, $detector->directiveAt());

        $detector->process('"/></title><script><p t:y="1"/><![CDATA[<p T:z');

        self::assertSame(23, $detector->directiveAt());

        $detector->reset();
        $detector->process('<style><![CDATA[<p t');
        $detector->process(':x>]]></style>');

        self::assertSame(0, $detector->directiveAt());
    }

    #[Test]
    public function theStartOfAUrlCanBeAssumed(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a href="/x');

        self::assertFalse($detector->urlStart());

        $detector->assumeUrlStart(null);

        self::assertNull($detector->urlStart());
        self::assertSame(HtmlContext::Url, $detector->currentContext());

        $detector->process('/y');

        self::assertFalse($detector->urlStart());
        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
    }

    #[Test]
    public function resetForgetsTheMarkup(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<script>let x = "');
        $detector->reset();

        self::assertNull($detector->javaScriptEnclosure());

        $detector->process('<p title="');

        self::assertSame(HtmlContext::Attribute, $detector->currentContext());

        $detector->assume(['c0' => true]);
        $detector->assume(['c0' => false]);
        $detector->reset();
        $script = new EscapeContextDetector();
        $script->process('<script>');

        self::assertNull(EscapeContextDetector::afterOneOf([$detector, $script])?->commonContext());
    }

    /** @return iterable<string, array{0: string, 1: string, 2: bool}> what stands before a `<div>` with a directive, what stands in it, whether its closing tag is its end */
    public static function elements(): iterable
    {
        yield 'text'                          => ['', 'a', true];
        yield 'element of its name'           => ['', '<div>a</div>', true];
        yield 'the same in upper case'        => ['', '<DIV>a</div>', true];
        yield 'one without an end'            => ['', '<div>a', false];
        yield 'end of the element'            => ['', 'a</div>', false];
        yield 'element that starts anew'      => ['', '</div><div>', false];
        yield 'other elements'                => ['', '<b><p></i>', true];
        yield 'tag that closes itself'        => ['', '<div/>', true];
        yield 'value that ends in a slash'    => ['', '<div a=b/>', true];
        yield 'the same with content'         => ['', '<div a=b/></div>', true];
        yield 'tag of its name in a comment'  => ['', '<!-- <div> -->', true];
        yield 'tag in a value'                => ['', '<a b="<div>">', true];
        yield 'tag in a script'               => ['', '<script>"<div>"</script>', true];
        yield 'tag in a text area'            => ['', '<textarea><div></textarea>', true];
        yield 'comment'                       => ['', '<!-- a', false];
        yield 'declaration'                   => ['', '<!a', false];
        yield 'script'                        => ['', '<script>', false];
        yield 'style sheet'                   => ['', '<style>', false];
        yield 'text area'                     => ['', '<textarea>', false];
        yield 'value'                         => ['', '<a b="', false];
        yield 'tag, whose end was forgotten'  => ['', '<a ', false];
        yield 'its value, without quotes'     => ['', '<a b=c', false];
        yield 'start of a closing tag'        => ['', '</', false];
        yield 'less-than sign'                => ['', '<', true];
        yield 'title of a drawing'            => ['<svg>', '<title/>', true];
        yield 'character data of a drawing'   => ['<svg>', '<![CDATA[<div>]]>', true];
        yield 'in a script'                   => ['<script>', '"a"', true];
        yield 'in a script that ends'         => ['<script>', '</script>', false];
        yield 'in an escaped script'          => ['<script><!-- ', '<script>', false];
        yield 'in a comment'                  => ['<!-- ', 'a<div></div>', true];
        yield 'in a comment that ends'        => ['<!-- ', '-->', false];
        yield 'in a value'                    => ['<a b="', 'c', true];
        yield 'in a value that ends'          => ['<a b="', '"', false];
        yield 'in a text area'                => ['<textarea>', 'a', true];
        yield 'in a text area that ends'      => ['<textarea>', '</textarea>', false];
        yield 'in the document of a frame'    => ['<iframe srcdoc="', '<b>', true];
        yield 'in one, comment'               => ['<iframe srcdoc="', '<!--', false];
        yield 'in one, comment that ends'     => ['<iframe srcdoc="', '<!-- a -->', true];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('elements')]
    public function theClosingTagEndsAnElementWhereABrowserReadsItAsOne(string $before, string $content, bool $isEnd): void
    {
        foreach ([1, 1_000] as $length) {
            $detector = new EscapeContextDetector();
            $detector->process("{$before}<div>");
            $detector->startElement('div');
            array_map($detector->process(...), str_split($content, $length));

            self::assertSame($isEnd, (clone $detector)->endElement());
            self::assertSame($isEnd, $detector->endElement());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function xmlKnowsNoElementsOfTextButSectionsOfIt(): void
    {
        foreach (['<script>' => true, '<title>' => true, '<![CDATA[<div>]]>' => true, '<![CDATA[<div>' => false, '<![CDATA[]]]>' => true, '<div>' => false] as $content => $isEnd) {
            foreach ([1, 1_000] as $length) {
                $detector = EscapeContextDetector::forXml();
                $detector->process('<div>');
                $detector->startElement('div');
                array_map($detector->process(...), str_split($content, $length));

                self::assertSame($isEnd, $detector->endElement(), $content);
            }
        }
    }

    /** @return iterable<string, array{0: string, 1: bool, 2: bool}> markup in a `srcdoc`, whether the escaping of text is not enough behind it, whether a value of the document is written there */
    public static function documents(): iterable
    {
        yield 'start'                  => ['', false, false];
        yield 'text'                   => ['<p>a', false, false];
        yield 'text area'              => ['<textarea>', false, false];
        yield 'value'                  => ["<p title='", false, true];
        yield 'text after a value'     => ["<p title=''>", false, false];
        yield 'text after a script'    => ['<script></script>', false, false];
        yield 'later in a URL'         => ["<a href='/", false, true];
        yield 'URL'                    => ["<a href='", true, false];
        yield 'handler'                => ["<a onclick='", true, false];
        yield 'style'                  => ["<a style='", true, false];
        yield 'document'               => ["<iframe srcdoc='", true, false];
        yield 'value without quotes'   => ['<p title=', true, false];
        yield 'name of an attribute'   => ['<p ', true, false];
        yield 'name of an element'     => ['<', true, false];
        yield 'name of an end tag'     => ['a</', true, false];
        yield 'comment'                => ['<!-- ', true, false];
        yield 'script'                 => ['<script>', true, false];
        yield 'script with references' => ['&lt;script&#62;', true, false];
        yield 'style sheet'            => ['<style>', true, false];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('documents')]
    public function theDocumentOfAFrameIsReadToo(string $markup, bool $isUnsafe, bool $isValue): void
    {
        $detector = new EscapeContextDetector();
        $detector->process("<iframe srcdoc=\"{$markup}");

        self::assertSame(HtmlContext::SrcDoc, $detector->currentContext());
        self::assertSame([$isUnsafe, $isValue], [$detector->isUnsafeInSrcDoc(), $detector->isValueInSrcDoc()]);

        $detector->process('" title="');

        self::assertSame([false, false], [$detector->isUnsafeInSrcDoc(), $detector->isValueInSrcDoc()]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnimationWritesUrls(): void
    {
        foreach ([
            '<animate values="'      => [HtmlContext::Url, true],
            '<animate values="/a;'   => [HtmlContext::Url, true],
            '<ANIMATE VALUES='       => [HtmlContext::UrlUnquoted, true],
            '<animate to="'          => [HtmlContext::Url, false],
            '<animate from="'        => [HtmlContext::Url, false],
            '<set to="'              => [HtmlContext::Url, false],
            '<animate by="'          => [HtmlContext::Url, false],
            '<animate to="/a'        => [HtmlContext::Attribute, false],
            '<animate begin="'       => [HtmlContext::Attribute, false],
            '<p values="'            => [HtmlContext::Attribute, false],
        ] as $markup => [$context, $isList]) {
            $detector = new EscapeContextDetector();
            $detector->process($markup);

            self::assertSame([$context, $isList], [$detector->currentContext(), $detector->isInUrlList()], $markup);
        }
    }
}
