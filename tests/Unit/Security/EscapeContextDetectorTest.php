<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Security;

use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\Security\EscapeContextDetector;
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
        yield 'slash between attributes'    => ['<a download/href="', HtmlContext::Url];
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
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function itTracksTheContextAtTheEndOfTheMarkup(string $markup, HtmlContext $expected): void
    {
        $detector = new EscapeContextDetector();
        $detector->process($markup);

        self::assertSame($expected, $detector->currentContext());
    }

    #[Test]
    public function urlContextEndsOnceAValueWasEmitted(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<a href="');
        self::assertSame(HtmlContext::Url, $detector->currentContext());

        $detector->markValueEmitted();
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

    #[Test]
    public function resetForgetsTheMarkup(): void
    {
        $detector = new EscapeContextDetector();
        $detector->process('<script>let x = ');
        $detector->reset();
        $detector->process('<p title="');

        self::assertSame(HtmlContext::Attribute, $detector->currentContext());
    }
}
