<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\Core\Security\EscapeContextDetector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EscapeContextDetector::class)]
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
        yield 'opener dashes do not close'  => ['<!---><p title="', HtmlContext::HtmlComment];
        yield 'empty comment'               => ['<!----><p title="', HtmlContext::Attribute];
        yield 'almost a comment'            => ['<!-x <p title="', HtmlContext::Attribute];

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
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function itTracksTheContextAtTheEndOfTheMarkup(string $markup, HtmlContext $expected): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($markup);

        self::assertSame($expected, $detector->currentContext());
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
