<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;
use KaririCode\Template\Core\Lexer\TemplateLexer;
use KaririCode\Template\Core\Lexer\Token;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tokens with their type, value, line, offset and metadata, for quoting,
 * trim markers, newlines after tags, components and nested directive
 * elements; and the delimiter each unclosed tag names.
 */
#[CoversClass(TemplateLexer::class)]
final class TemplateLexerTokensTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: list<array{0: string, 1: string, 2: int, 3: int, 4: array<string, mixed>}>}> */
    public static function sources(): iterable
    {
        yield 'case 1: {{ "a\\"}}" }}' => ['{{ "a\\"}}" }}', [['Output', '"a\\"}}"', 1, 2, []], ['Eof', '', 1, 13, []]]];
        yield 'case 2: {{ \'it\\\'s\' }}' => ['{{ \'it\\\'s\' }}', [['Output', '\'it\\\'s\'', 1, 2, []], ['Eof', '', 1, 13, []]]];
        yield 'case 4: {#- c -#} x' => ["{#- c -#}\n x", [['Comment', 'c', 1, 2, []], ['Text', 'x', 1, 9, []], ['Eof', '', 2, 12, []]]];
        yield 'case 5: a {%- if a -%} b' => ["a {%- if a -%} \n b", [['Text', 'a', 1, 0, []], ['Tag', 'if a', 1, 4, []], ['Text', 'b', 1, 14, []], ['Eof', '', 2, 18, []]]];
        yield 'case 6: a {!!- y -!!} b' => ['a {!!- y -!!} b', [['Text', 'a', 1, 0, []], ['RawOutput', 'y', 1, 5, []], ['Text', 'b', 1, 13, []], ['Eof', '', 1, 15, []]]];
        yield 'case 7: {{ {a: 1} }}' => ['{{ {a: 1} }}', [['Output', '{a: 1}', 1, 2, []], ['Eof', '', 1, 12, []]]];
        yield 'case 8: {{ "{%" }}' => ['{{ "{%" }}', [['Output', '"{%"', 1, 2, []], ['Eof', '', 1, 10, []]]];
        yield 'case 9: {% if a %} x' => ["{% if a %}\r\nx", [['Tag', 'if a', 1, 2, []], ['Text', 'x', 2, 12, []], ['Eof', '', 2, 13, []]]];
        yield 'case 10: {# c #} x' => ["{# c #}\nx", [['Comment', 'c', 1, 2, []], ['Text', 'x', 2, 8, []], ['Eof', '', 2, 9, []]]];
        yield 'case 11: a b {{ c }} d' => ["a\nb\n{{ c }}\nd", [['Text', "a\nb\n", 1, 0, []], ['Output', 'c', 3, 6, []], ['Text', "\nd", 3, 11, []], ['Eof', '', 4, 13, []]]];
        yield 'case 12: <x-a :b="c">t</x-a>' => ['<x-a :b="c">t</x-a>', [['ComponentOpen', 'a', 1, 0, ['attributes' => [':b' => 'c'], 'selfClosing' => false]], ['Text', 't', 1, 12, []], ['ComponentClose', 'a', 1, 13, []], ['Eof', '', 1, 19, []]]];
        yield 'case 13: <x-a/>' => ['<x-a/>', [['ComponentOpen', 'a', 1, 0, ['attributes' => [], 'selfClosing' => true]], ['Eof', '', 1, 6, []]]];
        yield 'case 14: <x-a b=\'c\' disabled/>' => ['<x-a b=\'c\' disabled/>', [['ComponentOpen', 'a', 1, 0, ['attributes' => ['b' => 'c', 'disabled' => null], 'selfClosing' => true]], ['Eof', '', 1, 21, []]]];
        yield 'case 15: <div t:if="a"><div>y</div></div>' => ['<div t:if="a"><div>y</div></div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', '<div>y</div>', 1, 14, []], ['DirectiveClose', 'div', 1, 26, []], ['Eof', '', 1, 32, []]]];
        yield 'case 16: <div t:if="a"><p t:if="b">y</p></div>' => ['<div t:if="a"><p t:if="b">y</p></div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['DirectiveOpen', 'p', 1, 14, ['directives' => ['if' => 'b'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'y', 1, 26, []], ['DirectiveClose', 'p', 1, 27, []], ['DirectiveClose', 'div', 1, 31, []], ['Eof', '', 1, 37, []]]];
        yield 'case 17: {% verbatim %}{{ x }}{% endverbatim %}' => ['{% verbatim %}{{ x }}{% endverbatim %}', [['Text', '{{ x }}', 1, 14, []], ['Eof', '', 1, 38, []]]];
        yield 'case 18: plain text' => ['plain text', [['Text', 'plain text', 1, 0, []], ['Eof', '', 1, 10, []]]];
        yield 'case 23: <br t:if="a">' => ['<br t:if="a">', [['DirectiveOpen', 'br', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => true]], ['Eof', '', 1, 13, []]]];
        yield 'case 24: <x-a>' => ['<x-a>', [['ComponentOpen', 'a', 1, 0, ['attributes' => [], 'selfClosing' => false]], ['Eof', '', 1, 5, []]]];
        yield 'case 25: {{ x }}{{ y }}' => ['{{ x }}{{ y }}', [['Output', 'x', 1, 2, []], ['Output', 'y', 1, 9, []], ['Eof', '', 1, 14, []]]];
        yield 'case 26: {% set a = "}" %}' => ['{% set a = "}" %}', [['Tag', 'set a = "}"', 1, 2, []], ['Eof', '', 1, 17, []]]];
        yield 'case 27: {{ a }} {{ b }}' => ["{{ a }}\n{{ b }}", [['Output', 'a', 1, 2, []], ['Text', "\n", 1, 7, []], ['Output', 'b', 2, 10, []], ['Eof', '', 2, 15, []]]];
        yield 'case 28: {{ x -}} y' => ['{{ x -}}   y', [['Output', 'x', 1, 2, []], ['Text', 'y', 1, 8, []], ['Eof', '', 1, 12, []]]];
        yield 'case 29: x {{- y }}' => ['x  {{- y }}', [['Text', 'x', 1, 0, []], ['Output', 'y', 1, 5, []], ['Eof', '', 1, 11, []]]];
        yield 'case 30: <div t:foreach="items as i" class="c">{{' => ['<div t:foreach="items as i" class="c">{{ i }}</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['foreach' => 'items as i'], 'markup' => ' class="c"', 'selfClosing' => false, 'void' => false]], ['Output', 'i', 1, 40, []], ['DirectiveClose', 'div', 1, 45, []], ['Eof', '', 1, 51, []]]];
        yield 'case 31: <section t:if="a">x</SECTION>' => ['<section t:if="a">x</SECTION>', [['DirectiveOpen', 'section', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'x', 1, 18, []], ['DirectiveClose', 'section', 1, 19, []], ['Eof', '', 1, 29, []]]];
        yield 'more 1: a {{-x-}} b' => ['a {{-x-}} b', [['Text', 'a', 1, 0, []], ['Output', 'x', 1, 4, []], ['Text', 'b', 1, 9, []], ['Eof', '', 1, 11, []]]];
        yield 'more 2: {{ "" ~ x }}' => ['{{ "" ~ x }}', [['Output', '"" ~ x', 1, 2, []], ['Eof', '', 1, 12, []]]];
        yield 'more 3: {% if a } %}' => ['{% if a } %}', [['Tag', 'if a }', 1, 2, []], ['Eof', '', 1, 12, []]]];
        yield 'more 4: {% verbatim %}x{% endverbatim %} y' => ["{% verbatim %}x{% endverbatim %}\ny", [['Text', 'xy', 1, 14, []], ['Eof', '', 2, 34, []]]];
        yield 'more 5: x{% verbatim %}y{% endverbatim %}' => ['x{% verbatim %}y{% endverbatim %}', [['Text', 'xy', 1, 0, []], ['Eof', '', 1, 33, []]]];
        yield 'more 6: <x-a><x-slot name="s">y</x-slot></x-a>' => ['<x-a><x-slot name="s">y</x-slot></x-a>', [['ComponentOpen', 'a', 1, 0, ['attributes' => [], 'selfClosing' => false]], ['SlotOpen', 'slot', 1, 5, ['attributes' => ['name' => 's'], 'selfClosing' => false]], ['Text', 'y', 1, 22, []], ['SlotClose', 'slot', 1, 23, []], ['ComponentClose', 'a', 1, 32, []], ['Eof', '', 1, 38, []]]];
        yield 'more 7: <DIV t:if="a">x</div>' => ['<DIV t:if="a">x</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'x', 1, 14, []], ['DirectiveClose', 'div', 1, 15, []], ['Eof', '', 1, 21, []]]];
        yield 'more 8: <div t:if=\'a\'>x</div>' => ['<div t:if=\'a\'>x</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'x', 1, 14, []], ['DirectiveClose', 'div', 1, 15, []], ['Eof', '', 1, 21, []]]];
        yield 'more 9: <p t:if="a"/>' => ['<p t:if="a"/>', [['DirectiveOpen', 'p', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => true, 'void' => false]], ['Eof', '', 1, 13, []]]];
        yield 'more 10: <div t:if="a">x</div><div>y</div>' => ['<div t:if="a">x</div><div>y</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'x', 1, 14, []], ['DirectiveClose', 'div', 1, 15, []], ['Text', '<div>y</div>', 1, 21, []], ['Eof', '', 1, 33, []]]];
        yield 'more 11: <div t:if="a"><div class="x">y</div></di' => ['<div t:if="a"><div class="x">y</div></div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', '<div class="x">y</div>', 1, 14, []], ['DirectiveClose', 'div', 1, 36, []], ['Eof', '', 1, 42, []]]];
        yield 'more 12: <div t:if="a"><div/>x</div>' => ['<div t:if="a"><div/>x</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', '<div/>x', 1, 14, []], ['DirectiveClose', 'div', 1, 21, []], ['Eof', '', 1, 27, []]]];
        yield 'more 13: <div t:if="a"><div><div>x</div></div></d' => ['<div t:if="a"><div><div>x</div></div></div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', '<div><div>x</div></div>', 1, 14, []], ['DirectiveClose', 'div', 1, 37, []], ['Eof', '', 1, 43, []]]];
    }

    /** @param list<array{0: string, 1: string, 2: int, 3: int, 4: array<string, mixed>}> $expected */
    #[Test]
    #[DataProvider('sources')]
    public function tokensCarryTheirPosition(string $source, array $expected): void
    {
        $tokens = array_map(
            static fn(Token $t): array => [$t->type->name, $t->value, $t->line, $t->offset, $t->meta],
            (new TemplateLexer())->tokenize($source),
        );

        self::assertSame($expected, $tokens);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function unclosed(): iterable
    {
        yield 'case 3: {{ "abc }}' => ['{{ "abc }}', '{{'];
        yield 'case 19: {{ x' => ['{{ x', '{{'];
        yield 'case 20: {% if' => ['{% if', '{%'];
        yield 'case 21: {# c' => ['{# c', '{#'];
        yield 'case 22: {!! y' => ['{!! y', '{!!'];
    }

    #[Test]
    #[DataProvider('unclosed')]
    public function anUnclosedDelimiterIsNamed(string $source, string $delimiter): void
    {
        try {
            (new TemplateLexer())->tokenize($source);
            self::fail('no tokenization error');
        } catch (TokenizationException $e) {
            self::assertSame(7010, $e->getCode());
            self::assertSame($delimiter, $e->subject);
            self::assertSame(1, $e->position?->line);
        }
    }

    #[Test]
    public function anUnclosedDirectiveElementIsNamedByItsTag(): void
    {
        try {
            (new TemplateLexer())->tokenize('<section t:if="a">x');
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame(7013, $e->getCode());
            self::assertSame('<section>', $e->subject);
        }
    }

    #[Test]
    public function attributesInEveryQuotingStyle(): void
    {
        self::assertSame(['a' => '1', 'b' => '2', 'c' => '3', 'd' => null], TemplateLexer::parseAttributes(' a="1" b=\'2\' c=3 d'));
    }

    #[Test]
    public function aReusedLexerForgetsThePendingTrim(): void
    {
        $lexer = new TemplateLexer();
        $lexer->tokenize('{{ a -}}');

        self::assertSame(' b', $lexer->tokenize(' b')[0]->value);
    }
}
