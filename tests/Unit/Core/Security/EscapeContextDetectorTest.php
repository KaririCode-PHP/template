<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\Core\Security\EscapeContextDetector;
use Dom\Attr;
use Dom\Comment;
use Dom\HTMLDocument;
use Dom\XPath;
use KaririCode\Template\Core\Security\HtmlTokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EscapeContextDetector::class)]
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
        yield 'next script starts fresh'    => ['<script><!--</script><script> <script></script><p title="', HtmlContext::Attribute];
        yield 'style has no escape'         => ['<style><!-- <style></style><p title="', HtmlContext::Attribute];
        yield 'end tag with attributes'     => ['<script></script a="b"><p title="', HtmlContext::Attribute];

        // Elements whose text ends only at their end tag
        yield 'comment in a text area'      => ['<textarea><!-- </textarea><p title="', HtmlContext::Attribute];
        yield 'open value in a title'       => ['<title><b a="</title><p title="', HtmlContext::Attribute];
        yield 'script in a text area'       => ['<textarea><script></textarea ><p title="', HtmlContext::Attribute];
        yield 'text area in a title'        => ['<title><textarea></title><!-- </textarea><p title="', HtmlContext::HtmlComment];
        yield 'fallback of a frame'         => ['<iframe><!--</iframe><a href="', HtmlContext::Url];

        // Tags and attributes
        yield 'text before a tag'           => ['x<a href="', HtmlContext::Url];
        yield 'equals sign in text'         => ['<p>x="', HtmlContext::Text];
        yield 'equals after a boolean'      => ['<input disabled>a="', HtmlContext::Text];
        yield 'boolean before script body'  => ['<script async>let x = ', HtmlContext::Script];
        yield 'space, then the end'         => ['<input disabled >a="', HtmlContext::Text];
        yield 'space, slash, then the end'  => ['<input disabled />a="', HtmlContext::Text];
        yield 'end in place of a value'     => ['<a href=>x="', HtmlContext::Text];
        yield 'end after spaces for a value' => ['<a href=  >x="', HtmlContext::Text];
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
        yield 'text before url'             => ['<a href=" x', HtmlContext::Attribute];
        yield 'attribute after a script'    => ['<script>x</script><p title="', HtmlContext::Attribute];
        yield 'vertical tab in a value'     => ["<a title=x\vonclick=\"", HtmlContext::AttrUnquoted];
        yield 'vertical tab in a name'      => ["<a\vhref=\"", HtmlContext::Text];
        yield 'equals sign starts a name'   => ['<a ="title="', HtmlContext::Attribute];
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
        $isStart  = trim(strstr($attribute->value, 'HERE', true) ?: '', "\x00..\x20") === '';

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
            $detector->process(substr($markup, $length));

            self::assertSame($expected, $detector->currentContext(), "cut after {$length} bytes");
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
        yield 'text after a value'          => ['<!-- a ', ' ><p title="', HtmlContext::HtmlComment];
        yield 'less-than sign before it'    => ['a <', 'p title="', HtmlContext::Text];
        yield 'end tag before it'           => ['a </', 'p title="', HtmlContext::Text];
        yield 'declaration before it'       => ['<!', '--><p title="', HtmlContext::Attribute];
        yield 'end of a declaration'        => ['<!x ', '><p title="', HtmlContext::Attribute];
        yield 'name that it completes'      => ['<scr', 'ipt><p title="', HtmlContext::Attribute];
        yield 'end tag of a script'         => ['<script>a </scr', 'ipt><p title="', HtmlContext::Script];
        yield 'escape of a script'          => ['<script>a <!-', '- <script></script><p title="', HtmlContext::Attribute];
        yield 'value of an attribute'       => ['<p title="', '" class="', HtmlContext::Attribute];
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

    #[Test]
    public function anEmittedUnquotedValueEndsAtTheNextSpace(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a href=');
        $detector->markValueEmitted();
        $detector->process(' title="');

        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
    }

    /** @return iterable<string, array{0: string, 1: list<string>, 2: HtmlContext, 3: ?bool}> before, parts, context, start of the URL */
    public static function parts(): iterable
    {
        yield 'none wrote'              => ['<a href="', ['', ' '], HtmlContext::Url, true];
        yield 'one wrote'               => ['<a href="', ['/x', ''], HtmlContext::Url, null];
        yield 'all wrote'               => ['<a href="', ['/x', '/y'], HtmlContext::Attribute, false];
        yield 'one wrote, unquoted'     => ['<a href=', ['/x', ''], HtmlContext::UrlUnquoted, null];
        yield 'all closed the value'    => ['<a href="', ['/x"', '"'], HtmlContext::Text, false];
        yield 'one opened an attribute' => ['<p ', ['title="', ''], HtmlContext::Attribute, false];
        yield 'url before attribute'    => ['<img ', ['src="', 'title="'], HtmlContext::Url, true];
        yield 'handler before url'      => ['<a ', ['href="', 'onclick="'], HtmlContext::EventHandler, false];
        yield 'handler before url, in front' => ['<a ', ['onclick="', 'href="'], HtmlContext::EventHandler, false];
        yield 'url before srcdoc'       => ['<iframe ', ['src="', 'srcdoc="'], HtmlContext::Url, true];
        yield 'srcdoc before style'     => ['<iframe ', ['srcdoc="', 'style="'], HtmlContext::SrcDoc, false];
        yield 'style before attribute'  => ['<p ', ['style="', 'title="'], HtmlContext::Style, false];
        yield 'attribute before text'   => ['<p ', ['title="', '>'], HtmlContext::Text, false];
        yield 'last that moved on'      => ['<p>', ['<b title="', '<!-- ', ''], HtmlContext::HtmlComment, false];
        yield 'same markup, new place'  => ['<p>', ['<script>', '<script>let a = 1;'], HtmlContext::Script, false];
        yield 'name of the tag'         => ['<', ['a href="', 'b'], HtmlContext::Url, true];
        yield 'nothing inside a mark'   => ['<a href="&#x', ['', ''], HtmlContext::Attribute, false];
    }

    /** @param list<string> $parts */
    #[Test]
    #[DataProvider('parts')]
    public function theMarkupGoesOnAfterOneOfTheParts(string $before, array $parts, HtmlContext $expected, ?bool $start): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($before);

        $ends = array_map(static function (string $part) use ($detector): EscapeContextDetector {
            $end = clone $detector;
            $end->process($part);

            return $end;
        }, $parts);

        self::assertNotEmpty($ends);

        $next = EscapeContextDetector::afterOneOf($detector, $ends);

        self::assertSame($expected, $next->currentContext());
        self::assertSame($start, $next->urlStart());
    }

    #[Test]
    public function aScriptTypeThatOnlyOnePartWroteCountsAsCode(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<script');

        $typed = clone $detector;
        $typed->process(' type="text/template"');

        $next = EscapeContextDetector::afterOneOf($detector, [$typed, clone $detector]);
        $next->process('>let s = "');

        self::assertSame('string', $next->javaScriptEnclosure());

        $typed->process('>let s = "');

        self::assertNull($typed->javaScriptEnclosure());
    }

    /** @return iterable<string, array{0: list<string>}> what the branches write */
    public static function scriptsThatRunInOneBranch(): iterable
    {
        yield 'type last'        => [['<script async', '<script type="text/template"']];
        yield 'type first'       => [['<script type="text/template"', '<script async']];
        yield 'whole tag, last'  => [['<script>', '<script type="text/template">']];
        yield 'whole tag, first' => [['<script type="text/template">', '<script>']];
    }

    /** @param non-empty-list<string> $parts */
    #[Test]
    #[DataProvider('scriptsThatRunInOneBranch')]
    public function aScriptThatRunsInOneBranchCountsAsCode(array $parts): void
    {
        $detector = new EscapeContextDetector();
        $ends     = array_map(static function (string $part): EscapeContextDetector {
            $end = new EscapeContextDetector();
            $end->process($part);

            return $end;
        }, $parts);

        $next = EscapeContextDetector::afterOneOf($detector, $ends);
        $next->process(str_ends_with($parts[0], '>') ? 'let s = "' : '>let s = "');

        self::assertSame('string', $next->javaScriptEnclosure());
    }

    #[Test]
    public function aMarkGoesOnAfterPartsThatWroteNothing(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<');

        $next = EscapeContextDetector::afterOneOf($detector, [clone $detector, clone $detector]);
        $next->process('a href="');

        self::assertSame(HtmlContext::Url, $next->currentContext());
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
    }
}
