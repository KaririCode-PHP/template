<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use KaririCode\Template\Core\Lexer\TagReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A plain tag is read by one pattern: it has to end where the reading of its attributes ends. */
final class TagReaderTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string}> a source, and the tag at its start */
    public static function plainTags(): iterable
    {
        yield 'name alone'              => ['<p>a > b</p>', '<p>'];
        yield 'closing tag'             => ['</p >>', '</p >'];
        yield 'each kind of value'      => ['<a href="/x?a=1&b=2" class=\'b c\' id=d/e hidden>f>', '<a href="/x?a=1&b=2" class=\'b c\' id=d/e hidden>'];
        yield 'end of a tag in a value' => ['<p title="a > b" id=\'>\'>c>', '<p title="a > b" id=\'>\'>'];
        yield 'other quote in a value'  => ['<p title="it\'s" id=\'"\'>c>', '<p title="it\'s" id=\'"\'>'];
        yield 'spaces and lines'        => ["<p\n  id = \"a\"\t\n>b>", "<p\n  id = \"a\"\t\n>"];
        yield 'output in a value'       => ['<p title="{{ a }}: {{ b.c }}">d>', '<p title="{{ a }}: {{ b.c }}">'];
        yield 'tag that closes itself'  => ['<br id="a"/>b>', '<br id="a"/>'];
        yield 'prefixed names'          => ['<svg:use xlink:href="#a" t:if="b" @click="c">d>', '<svg:use xlink:href="#a" t:if="b" @click="c">'];
    }

    #[Test]
    #[DataProvider('plainTags')]
    public function aPlainTagEndsWhereItsAttributesEnd(string $source, string $tag): void
    {
        $reader = new TagReader($source);

        self::assertSame($tag, $reader->plainTagAt(0));
        self::assertSame(strlen($tag), $reader->tagAt(0)->end);
        self::assertTrue($reader->tagAt(0)->isReadable());
    }

    /** @return iterable<string, array{0: string}> */
    public static function otherTags(): iterable
    {
        yield 'quote in a name'             => ['<p a"b="c">'];
        yield 'quote after a value'         => ['<p a="b"" c>'];
        yield 'values without a space'      => ['<p a="b"c="d">'];
        yield 'equals sign without a name'  => ['<p ="a">'];
        yield 'equals sign without a value' => ['<p a=>'];
        yield 'output outside of a value'   => ['<p {{ a }}>'];
        yield 'output with a quote'         => ['<p a="{{ b("c") }}">'];
        yield 'statement in a value'        => ['<p a="{% if b %}c{% endif %}">'];
        yield 'output that never closes'    => ['<p a="{{ b">'];
        yield 'value that never closes'     => ['<p a="b>'];
        yield 'another tag inside'          => ['<p a <b>'];
        yield 'no end'                      => ['<p a="b"'];
        yield 'text'                        => ['a <p>'];
    }

    #[Test]
    #[DataProvider('otherTags')]
    public function anyOtherTagIsReadAttributeByAttribute(string $source): void
    {
        self::assertNull((new TagReader($source))->plainTagAt(0));
    }

    #[Test]
    public function aNameIsReadAsItIsWritten(): void
    {
        foreach (['<p id="a">' => 'p', '</p>' => 'p', '<a/>' => 'a', '<a' => 'a', '<p<b>' => 'p', '<l{# a > b #}i>' => 'l{# a > b #}i', '</t{% if a %}h{% endif %} >' => 't{% if a %}h{% endif %}', '<{{ a }}>' => '{{ a }}'] as $source => $name) {
            self::assertSame($name, (new TagReader("a{$source}"))->nameAt(1));
        }
    }
}
