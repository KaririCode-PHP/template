<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;
use KaririCode\Template\Core\Lexer\Delimiter;
use KaririCode\Template\Core\Lexer\DirectiveReader;
use KaririCode\Template\Core\Lexer\SourceText;
use KaririCode\Template\Core\Lexer\TagOutline;
use KaririCode\Template\Core\Lexer\TagReader;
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
#[CoversClass(Delimiter::class)]
#[CoversClass(DirectiveReader::class)]
#[CoversClass(TagReader::class)]
#[CoversClass(TagOutline::class)]
#[CoversClass(SourceText::class)]
final class TemplateLexerTokensTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: list<array{0: string, 1: string, 2: int, 3: int, 4: array<string, mixed>}>}> */
    public static function sources(): iterable
    {
        yield 'case 1: {{ "a\\"}}" }}' => ['{{ "a\\"}}" }}', [['Output', '"a\\"}}"', 1, 2, []], ['Eof', '', 1, 13, []]]];
        yield 'case 2: {{ \'it\\\'s\' }}' => ['{{ \'it\\\'s\' }}', [['Output', '\'it\\\'s\'', 1, 2, []], ['Eof', '', 1, 13, []]]];
        yield 'case 4: {#- c -#} x' => ["{#- c -#}\n x", [['Comment', 'c', 1, 2, []], ['Text', 'x', 2, 11, []], ['Eof', '', 2, 12, []]]];
        yield 'case 5: a {%- if a -%} b' => ["a {%- if a -%} \n b", [['Text', 'a', 1, 0, []], ['Tag', 'if a', 1, 4, []], ['Text', 'b', 2, 17, []], ['Eof', '', 2, 18, []]]];
        yield 'case 6: a {!!- y -!!} b' => ['a {!!- y -!!} b', [['Text', 'a', 1, 0, []], ['RawOutput', 'y', 1, 5, []], ['Text', 'b', 1, 14, []], ['Eof', '', 1, 15, []]]];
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
        yield 'case 28: {{ x -}} y' => ['{{ x -}}   y', [['Output', 'x', 1, 2, []], ['Text', 'y', 1, 11, []], ['Eof', '', 1, 12, []]]];
        yield 'case 29: x {{- y }}' => ['x  {{- y }}', [['Text', 'x', 1, 0, []], ['Output', 'y', 1, 5, []], ['Eof', '', 1, 11, []]]];
        yield 'case 30: <div t:foreach="items as i" class="c">{{' => ['<div t:foreach="items as i" class="c">{{ i }}</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['foreach' => 'items as i'], 'markup' => ' class="c"', 'selfClosing' => false, 'void' => false]], ['Output', 'i', 1, 40, []], ['DirectiveClose', 'div', 1, 45, []], ['Eof', '', 1, 51, []]]];
        yield 'case 31: <section t:if="a">x</SECTION>' => ['<section t:if="a">x</SECTION>', [['DirectiveOpen', 'section', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'x', 1, 18, []], ['DirectiveClose', 'section', 1, 19, []], ['Eof', '', 1, 29, []]]];
        yield 'more 1: a {{-x-}} b' => ['a {{-x-}} b', [['Text', 'a', 1, 0, []], ['Output', 'x', 1, 4, []], ['Text', 'b', 1, 10, []], ['Eof', '', 1, 11, []]]];
        yield 'more 2: {{ "" ~ x }}' => ['{{ "" ~ x }}', [['Output', '"" ~ x', 1, 2, []], ['Eof', '', 1, 12, []]]];
        yield 'more 3: {% if a } %}' => ['{% if a } %}', [['Tag', 'if a }', 1, 2, []], ['Eof', '', 1, 12, []]]];
        yield 'more 4: {% verbatim %}x{% endverbatim %} y' => ["{% verbatim %}x{% endverbatim %}\ny", [['Text', 'xy', 1, 14, []], ['Eof', '', 2, 34, []]]];
        yield 'more 5: x{% verbatim %}y{% endverbatim %}' => ['x{% verbatim %}y{% endverbatim %}', [['Text', 'xy', 1, 0, []], ['Eof', '', 1, 33, []]]];
        yield 'more 6: <x-a><x-slot name="s">y</x-slot></x-a>' => ['<x-a><x-slot name="s">y</x-slot></x-a>', [['ComponentOpen', 'a', 1, 0, ['attributes' => [], 'selfClosing' => false]], ['SlotOpen', 'slot', 1, 5, ['attributes' => ['name' => 's'], 'selfClosing' => false]], ['Text', 'y', 1, 22, []], ['SlotClose', 'slot', 1, 23, []], ['ComponentClose', 'a', 1, 32, []], ['Eof', '', 1, 38, []]]];
        yield 'more 7: <DIV t:if="a">x</div>' => ['<DIV t:if="a">x</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false, 'name' => 'DIV']], ['Text', 'x', 1, 14, []], ['DirectiveClose', 'div', 1, 15, []], ['Eof', '', 1, 21, []]]];
        yield 'more 8: <div t:if=\'a\'>x</div>' => ['<div t:if=\'a\'>x</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'x', 1, 14, []], ['DirectiveClose', 'div', 1, 15, []], ['Eof', '', 1, 21, []]]];
        yield 'more 9: <p t:if="a"/>' => ['<p t:if="a"/>', [['DirectiveOpen', 'p', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => true, 'void' => false]], ['Eof', '', 1, 13, []]]];
        yield 'more 10: <div t:if="a">x</div><div>y</div>' => ['<div t:if="a">x</div><div>y</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'x', 1, 14, []], ['DirectiveClose', 'div', 1, 15, []], ['Text', '<div>y</div>', 1, 21, []], ['Eof', '', 1, 33, []]]];
        yield 'more 11: <div t:if="a"><div class="x">y</div></di' => ['<div t:if="a"><div class="x">y</div></div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', '<div class="x">y</div>', 1, 14, []], ['DirectiveClose', 'div', 1, 36, []], ['Eof', '', 1, 42, []]]];
        yield 'more 12: <div t:if="a"><div/>x</div>' => ['<div t:if="a"><div/>x</div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', '<div/>x', 1, 14, []], ['DirectiveClose', 'div', 1, 21, []], ['Eof', '', 1, 27, []]]];
        yield 'more 13: <div t:if="a"><div><div>x</div></div></d' => ['<div t:if="a"><div><div>x</div></div></div>', [['DirectiveOpen', 'div', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', '<div><div>x</div></div>', 1, 14, []], ['DirectiveClose', 'div', 1, 37, []], ['Eof', '', 1, 43, []]]];
        yield 'hash right before the end of an output' => ['{{ {a: {b: 1}}}}', [['Output', '{a: {b: 1}}', 1, 2, []], ['Eof', '', 1, 16, []]]];
        yield 'string right before the end of an output' => ['{{ "a"}}', [['Output', '"a"', 1, 2, []], ['Eof', '', 1, 8, []]]];
        yield 'backslash at the end of a string' => ['{{ "a\\\\" }}', [['Output', '"a\\\\"', 1, 2, []], ['Eof', '', 1, 11, []]]];
        yield 'key in quotes right after a brace' => ['{{ {"}}": 1} }}', [['Output', '{"}}": 1}', 1, 2, []], ['Eof', '', 1, 15, []]]];
        yield 'trim marker with nothing before it' => ['{{- x }}', [['Output', 'x', 1, 2, []], ['Eof', '', 1, 8, []]]];
        yield 'trim marker after an output' => ['{{ x }}{{- y }}', [['Output', 'x', 1, 2, []], ['Output', 'y', 1, 9, []], ['Eof', '', 1, 15, []]]];
        yield 'trim marker that removes a blank text' => ["{{ x }} \n {{- y }}", [['Output', 'x', 1, 2, []], ['Output', 'y', 2, 12, []], ['Eof', '', 2, 18, []]]];
        yield 'trim marker with no text after it' => ['{{ x -}}{{ y }} z', [['Output', 'x', 1, 2, []], ['Output', 'y', 1, 10, []], ['Text', ' z', 1, 15, []], ['Eof', '', 1, 17, []]]];
        yield 'empty verbatim' => ['{% verbatim %}{% endverbatim %}x', [['Text', 'x', 1, 31, []], ['Eof', '', 1, 32, []]]];
        yield 'verbatim with trim markers' => ["{% verbatim -%}\n\n x {%- endverbatim -%}\n y", [['Text', 'xy', 3, 18, []], ['Eof', '', 4, 42, []]]];
        yield 'verbatim that holds only space' => ["{% verbatim -%}\n {% endverbatim -%}\n y", [['Text', 'y', 3, 37, []], ['Eof', '', 3, 38, []]]];
        yield 'verbatim over lines' => ["a\n{% verbatim %}\n{{ x }}\n{% endverbatim %}\r\n{{ y }}", [['Text', "a\n\n{{ x }}\n", 1, 0, []], ['Output', 'y', 5, 46, []], ['Eof', '', 5, 51, []]]];
        yield 'space in a closing component tag' => ['<x-a>y</x-a >', [['ComponentOpen', 'a', 1, 0, ['attributes' => [], 'selfClosing' => false]], ['Text', 'y', 1, 5, []], ['ComponentClose', 'a', 1, 6, []], ['Eof', '', 1, 13, []]]];
        yield 'output, component and directive in a row' => ['{{ a }}<x-b/><p t:if="c">d</p>', [['Output', 'a', 1, 2, []], ['ComponentOpen', 'b', 1, 7, ['attributes' => [], 'selfClosing' => true]], ['DirectiveOpen', 'p', 1, 13, ['directives' => ['if' => 'c'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Text', 'd', 1, 25, []], ['DirectiveClose', 'p', 1, 26, []], ['Eof', '', 1, 30, []]]];
        yield 'same tag after an output' => ['<p t:if="a">{{ b }}<p>c</p>d</p>', [['DirectiveOpen', 'p', 1, 0, ['directives' => ['if' => 'a'], 'markup' => '', 'selfClosing' => false, 'void' => false]], ['Output', 'b', 1, 14, []], ['Text', '<p>c</p>d', 1, 19, []], ['DirectiveClose', 'p', 1, 28, []], ['Eof', '', 1, 32, []]]];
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

    /** @return iterable<string, array{0: string, 1: string, 2?: int}> source, delimiter, line */
    public static function unclosed(): iterable
    {
        yield 'case 3: {{ "abc }}' => ['{{ "abc }}', '{{'];
        yield 'case 19: {{ x' => ['{{ x', '{{'];
        yield 'case 20: {% if' => ['{% if', '{%'];
        yield 'case 21: {# c' => ['{# c', '{#'];
        yield 'case 22: {!! y' => ['{!! y', '{!!'];
        yield 'text before it' => ["a\n{{ x }}\n{% if y", '{%', 3];
        yield 'closer inside a string that never ends' => ["{% set a = 'b %}", '{%'];
        yield 'output in the tag of a directive' => ["\n<p t:if=\"a\"\n title=\"{{ b\">c</p>", '{{', 3];
    }

    #[Test]
    #[DataProvider('unclosed')]
    public function anUnclosedDelimiterIsNamed(string $source, string $delimiter, int $line = 1): void
    {
        try {
            (new TemplateLexer())->tokenize($source);
            self::fail('no tokenization error');
        } catch (TokenizationException $e) {
            self::assertSame(7010, $e->getCode());
            self::assertSame($delimiter, $e->subject);
            self::assertSame($line, $e->position?->line);
        }
    }

    #[Test]
    public function aVerbatimThatNeverEndsIsNamedWithItsLine(): void
    {
        try {
            (new TemplateLexer())->tokenize("a\n{% verbatim %}\n{{ x }} {% endif %}");
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame(7013, $e->getCode());
            self::assertSame('verbatim', $e->subject);
            self::assertSame(2, $e->position?->line);
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: int}> source, subject, line */
    public static function malformedComponentTags(): iterable
    {
        yield 'a value without a name'     => ['<x-a "b">', '<x-a "b">', 1];
        yield 'a quote that never ends'    => ["\n<x-a b=\"1>", '<x-a b="1>', 2];
        yield 'an equals sign and nothing' => ['<x-a b=>', '<x-a b=>', 1];
        yield 'no end of the tag'          => ["a\n\n<x-a", '<x-a', 3];
        yield 'an attribute when it ends'  => ['<x-a>b</x-a c>', '</x-a c>', 1];
        yield 'a long tag, first part'     => ['<x-card ' . str_repeat('a', 60), '<x-card ' . str_repeat('a', 32), 1];
    }

    #[Test]
    #[DataProvider('malformedComponentTags')]
    public function aComponentTagThatCannotBeReadFailsWithCode7011(string $source, string $subject, int $line): void
    {
        try {
            (new TemplateLexer())->tokenize($source);
            self::fail('no tokenization error');
        } catch (TokenizationException $e) {
            self::assertSame(7011, $e->getCode());
            self::assertSame("[TM_7011] Malformed component tag at line {$line}", $e->getMessage());
            self::assertSame($subject, $e->subject);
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
