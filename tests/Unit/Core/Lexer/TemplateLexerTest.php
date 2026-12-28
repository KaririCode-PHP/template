<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;
use KaririCode\Template\Core\Lexer\TemplateLexer;
use KaririCode\Template\Core\Lexer\Token;
use KaririCode\Template\Core\Lexer\TokenType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TemplateLexer::class)]
final class TemplateLexerTest extends TestCase
{
    /** @return list<array{0: string, 1: string}> [type name, value] */
    private function lex(string $source): array
    {
        return array_map(
            static fn(Token $t): array => [$t->type->name, $t->value],
            (new TemplateLexer())->tokenize($source),
        );
    }

    #[Test]
    public function itSplitsTextAndAllDelimiterKinds(): void
    {
        self::assertSame([
            ['Text', 'a '], ['Output', 'x'], ['Text', ' '], ['RawOutput', 'y'],
            ['Tag', 'if z'], ['Comment', 'c'], ['Eof', ''],
        ], $this->lex('a {{ x }} {!! y !!}{% if z %}{# c #}'));
    }

    #[Test]
    public function closersInsideStringsAndNestedBracesDoNotTerminateTheTag(): void
    {
        self::assertSame(
            [['Output', "'}}' ~ {a: {b: 1}}"], ['Eof', '']],
            $this->lex("{{ '}}' ~ {a: {b: 1}} }}"),
        );
    }

    #[Test]
    public function whitespaceControlTrimsAdjacentText(): void
    {
        self::assertSame(
            [['Text', 'a'], ['Output', 'x'], ['Text', 'b'], ['Eof', '']],
            $this->lex("a \n {{- x -}} \n b"),
        );
    }

    #[Test]
    public function firstNewlineAfterBlockTagIsDropped(): void
    {
        self::assertSame(
            [['Tag', 'if a'], ['Text', "x\n"], ['Tag', 'endif'], ['Text', 'y'], ['Eof', '']],
            $this->lex("{% if a %}\nx\n{% endif %}\ny"),
        );
    }

    #[Test]
    public function verbatimContentIsEmittedAsText(): void
    {
        self::assertSame(
            [['Text', '{{ vue }}{% raw %}'], ['Eof', '']],
            $this->lex('{% verbatim %}{{ vue }}{% raw %}{% endverbatim %}'),
        );
    }

    #[Test]
    public function componentTagsCarryParsedAttributes(): void
    {
        $tokens = (new TemplateLexer())->tokenize('<x-alert type="warning" :count="n + 1" dismissible>Hi</x-alert><x-icon name="star"/>');

        self::assertSame(TokenType::ComponentOpen, $tokens[0]->type);
        self::assertSame('alert', $tokens[0]->value);
        self::assertSame(['type' => 'warning', ':count' => 'n + 1', 'dismissible' => null], $tokens[0]->meta['attributes']);
        self::assertFalse($tokens[0]->meta['selfClosing']);
        self::assertSame(TokenType::ComponentClose, $tokens[2]->type);
        self::assertTrue($tokens[3]->meta['selfClosing']);
    }

    #[Test]
    public function directiveElementsCloseAtTheMatchingEndTag(): void
    {
        $types = array_map(
            static fn(Token $t): string => $t->type->name,
            (new TemplateLexer())->tokenize('<div t:if="a"><div>in</div></div><p>after</p>'),
        );

        self::assertSame(['DirectiveOpen', 'Text', 'DirectiveClose', 'Text', 'Eof'], $types);
    }

    #[Test]
    public function lineNumbersAreTracked(): void
    {
        $tokens = (new TemplateLexer())->tokenize("a\nb\n{{ x }}");

        self::assertSame(3, $tokens[1]->line);
    }

    #[Test]
    public function unclosedDelimiterFailsWithCode7010(): void
    {
        $this->expectException(TokenizationException::class);
        $this->expectExceptionCode(7010);

        (new TemplateLexer())->tokenize('a {{ b');
    }

    #[Test]
    #[Group('fail-closed')]
    public function directivesAreFoundInAndAfterATagWithThousandsOfAttributes(): void
    {
        $attributes = str_repeat('b=1 ', 20_000);
        $tokens     = (new TemplateLexer())->tokenize(
            "<a {$attributes}>q</a><p {$attributes} t:if=\"a\"><p {$attributes}>x</p>y</p><x-card {$attributes}/>z",
        );

        self::assertSame(
            ['Text', 'DirectiveOpen', 'Text', 'DirectiveClose', 'ComponentOpen', 'Text', 'Eof'],
            array_map(static fn(Token $t): string => $t->type->name, $tokens),
        );
        self::assertSame(['if' => 'a'], $tokens[1]->meta['directives'] ?? null);
        self::assertStringEndsWith('</p>y', $tokens[2]->value);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTagTooLongToSearchForDirectivesFailsWithCode7011(): void
    {
        $this->expectException(TokenizationException::class);
        $this->expectExceptionCode(7011);
        $this->expectExceptionMessage('Tag too long');

        (new TemplateLexer())->tokenize('<a ' . str_repeat('b=1 ', 500_000) . '>q</a><p t:if="false">secret</p>');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDirectiveInATagTooLongToReadFailsWithItsLine(): void
    {
        $this->expectException(TokenizationException::class);
        $this->expectExceptionCode(7011);
        $this->expectExceptionMessage('Tag too long to read its attributes at line 2');

        (new TemplateLexer())->tokenize("\n<p t:if=\"false\" " . str_repeat('b=1 ', 500_000) . '>secret</p>');
    }

    #[Test]
    public function aTagOfAnyLengthIsTextWhenTheTemplateHasNoDirective(): void
    {
        $source = '<a ' . str_repeat('b=1 ', 500_000) . '>q</a>';

        self::assertSame([['Text', $source], ['Eof', '']], $this->lex($source));
    }

    #[Test]
    public function unclosedDirectiveElementFailsWithCode7013(): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionCode(7013);

        (new TemplateLexer())->tokenize('<ul t:if="a"><li>x</li>');
    }
}
