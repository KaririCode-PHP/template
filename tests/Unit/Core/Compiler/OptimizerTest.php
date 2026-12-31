<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Compiler;

use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\Compiler\Optimizer\ConstantFoldingOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\DeadCodeOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\NumericExpression;
use KaririCode\Template\Core\Compiler\Optimizer\StaticIncludeOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\WhitespaceOptimizer;
use KaririCode\Template\Core\Parser\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConstantFoldingOptimizer::class)]
#[CoversClass(NumericExpression::class)]
#[CoversClass(DeadCodeOptimizer::class)]
#[CoversClass(WhitespaceOptimizer::class)]
#[CoversClass(StaticIncludeOptimizer::class)]
final class OptimizerTest extends TestCase
{
    private static function parse(string $source): TemplateNode
    {
        return (new TemplateParser())->parse($source);
    }

    #[Test]
    public function constantFoldingFoldsPureArithmetic(): void
    {
        $result = (new ConstantFoldingOptimizer())->visit(self::parse('{{ 2 * 3 + 1 }}'));

        self::assertInstanceOf(TemplateNode::class, $result);
        self::assertEquals(new TextNode('7', 1), $result->body[0]);
    }

    #[Test]
    public function constantFoldingNeverTouchesFloorDivisionRangesOrFilters(): void
    {
        foreach (['{{ 7 // 2 }}', '{{ 1..3 }}', '{{ 2 * 3|abs }}'] as $source) {
            $result = (new ConstantFoldingOptimizer())->visit(self::parse($source));

            self::assertInstanceOf(TemplateNode::class, $result);
            self::assertInstanceOf(VariableNode::class, $result->body[0], $source);
        }
    }

    /** @return iterable<string, array{string, ?string}> the expression, and the text PHP gives it, or null when the node must stay */
    public static function arithmetic(): iterable
    {
        yield 'product before sum' => ['1 + 2 * 3', '7'];
        yield 'parentheses first' => ['(1 + 2) * 3', '9'];
        yield 'nested parentheses' => ['((2 + 3) * (4 - 1))', '15'];
        yield 'subtraction associates to the left' => ['10 - 4 - 3', '3'];
        yield 'division associates to the left' => ['100 / 10 / 2', '5'];
        yield 'product and division in order' => ['8 / 4 * 2', '4'];
        yield 'remainder with the precedence of a product' => ['1 + 7 % 4', '4'];
        yield 'exact division' => ['6 / 2', '3'];
        yield 'division with a fraction' => ['7 / 2', '3.5'];
        yield 'division without an exact decimal' => ['1 / 3', '0.33333333333333'];
        yield 'negative dividend' => ['-7 % 3', '-1'];
        yield 'negative divisor' => ['7 % -3', '1'];
        yield 'smallest integer by minus one' => ['(-9223372036854775807 - 1) % -1', '0'];
        yield 'power' => ['2 ** 10', '1024'];
        yield 'power associates to the right' => ['2 ** 3 ** 2', '512'];
        yield 'power binds tighter than the sign before it' => ['-2 ** 2', '-4'];
        yield 'power of a group' => ['(-2) ** 2', '4'];
        yield 'negative exponent' => ['2 ** -1', '0.5'];
        yield 'signed exponent before a product' => ['2 ** -1 * 4', '2'];
        yield 'power before a product' => ['3 * 2 ** 2', '12'];
        yield 'signs in a row' => ['- - 3 - -2', '5'];
        yield 'plus sign' => ['+5 +- 2', '3'];
        yield 'zero with a sign' => ['-0', '0'];
        yield 'zero float with a sign' => ['-0.0', '-0'];
        yield 'float result that is whole' => ['1.5 + 1.5', '3'];
        yield 'rounding of floats' => ['0.1 + 0.2', '0.3'];
        yield 'decimal without a whole part' => ['.5 * 4', '2'];
        yield 'decimal without a fraction' => ['1. + 1', '2'];
        yield 'decimal with leading zeros' => ['01.50', '1.5'];
        yield 'octal' => ['010 + 1', '9'];
        yield 'octal beyond the integers' => ['07777777777777777777777', '7.3786976294838E+19'];
        yield 'zeros' => ['00', '0'];
        yield 'integer literal beyond the integers' => ['9223372036854775808', '9.2233720368548E+18'];
        yield 'sum beyond the integers' => ['9223372036854775807 + 1', '9.2233720368548E+18'];
        yield 'spaces, tabs and line breaks' => ["1\t+\n2\r\n+ 3", '6'];

        yield 'power beyond the floats' => ['10 ** 400', null];
        yield 'negative power beyond the floats' => ['-10 ** 401', null];
        yield 'no number at all' => ['10 ** 400 - 10 ** 400', null];
        yield 'division by zero' => ['1 / 0', null];
        yield 'remainder by zero' => ['1 % 0', null];
        yield 'division by a zero result' => ['1 / (2 - 2)', null];
        yield 'octal with a wrong digit' => ['08', null];
        yield 'two numbers' => ['1 2', null];
        yield 'two decimal points' => ['1.5.2', null];
        yield 'number without a digit' => ['1 + .', null];
        yield 'two texts joined' => ['1 . 5', null];
        yield 'increment' => ['1 ++ 2', null];
        yield 'decrement' => ['--1', null];
        yield 'operator without its right side' => ['1 +', null];
        yield 'operator without its left side' => ['* 1', null];
        yield 'operators in a row' => ['2 * * 3', null];
        yield 'three stars' => ['2 *** 3', null];
        yield 'open parenthesis' => ['(1', null];
        yield 'closed parenthesis' => ['1)', null];
        yield 'empty parentheses' => ['1 + ()', null];
        yield 'call of a number' => ['1 (2)', null];
        yield 'form feed' => ["1 +\f2", null];
        yield 'floor division' => ['7 // 2', null];
        yield 'range' => ['1..3', null];
        yield 'comment' => ['1 /* 2 */', null];
        yield 'name' => ['1 + a', null];
        yield 'signs only' => ['+ -', null];
        yield 'longest text calculated' => [str_repeat('+ ', 2047) . '10', '10'];
        yield 'text beyond that length' => [str_repeat('+ ', 2047) . '100', null];
    }

    #[Test]
    #[DataProvider('arithmetic')]
    public function constantFoldingGivesTheResultOfPhpOrLeavesTheNode(string $expression, ?string $text): void
    {
        $node   = new VariableNode($expression, line: 4);
        $result = (new ConstantFoldingOptimizer())->visit($node);

        if ($text === null) {
            self::assertSame($node, $result);

            return;
        }

        self::assertInstanceOf(TextNode::class, $result);
        self::assertSame([$text, 4], [$result->content, $result->line]);
    }

    #[Test]
    public function deadCodeRemovesCommentsAndConstantBranches(): void
    {
        $result = (new DeadCodeOptimizer())->visit(self::parse('{# c #}{% if false %}A{% else %}B{% endif %}'));

        self::assertInstanceOf(TemplateNode::class, $result);
        self::assertCount(1, $result->body);
        self::assertInstanceOf(TemplateNode::class, $result->body[0]);
    }

    /** @return iterable<string, array{string, ?string}> template, the text that is left, or null when the condition must stay */
    public static function conditions(): iterable
    {
        yield 'false' => ['{% if false %}A{% endif %}', ''];
        yield 'false with an else' => ['{% if false %}A{% else %}B{% endif %}', 'B'];
        yield 'zero' => ['{% if 0 %}A{% else %}B{% endif %}', 'B'];
        yield 'true' => ['{% if true %}A{% endif %}', 'A'];
        yield 'true with an else' => ['{% if true %}A{% else %}B{% endif %}', 'A'];
        yield 'one' => ['{% if 1 %}A{% else %}B{% endif %}', 'A'];
        yield 'upper case' => ['{% if TRUE %}A{% else %}B{% endif %}', 'A'];

        yield 'name' => ['{% if a %}A{% endif %}', null];
        yield 'calculation' => ['{% if 1 + 1 %}A{% endif %}', null];
        yield 'text that reads false' => ['{% if "false" %}A{% endif %}', null];
        yield 'second condition' => ['{% if false %}A{% elseif a %}B{% endif %}', null];
    }

    #[Test]
    #[DataProvider('conditions')]
    public function onlyAConstantConditionIsDecidedBeforeTheRender(string $template, ?string $text): void
    {
        $before = self::parse($template);
        $result = (new DeadCodeOptimizer())->visit($before);

        self::assertInstanceOf(TemplateNode::class, $result);

        if ($text === null) {
            self::assertEquals($before->body, $result->body);

            return;
        }

        $left = array_merge(...array_map(static fn(TemplateNode $part): array => $part->body, $result->body));

        self::assertSame($text, implode('', array_map(static fn(TextNode $node): string => $node->content, $left)));
    }

    #[Test]
    public function whitespaceOptimizerPreservesInlineSpacesAndPreformattedText(): void
    {
        $result = (new WhitespaceOptimizer())->visit(new TemplateNode([
            new TextNode("<ul>\n    "),
            new TextNode(' '),
            new TextNode('<pre>'),
            new TextNode("\n    "),
            new TextNode('</pre>'),
            new TextNode("\n\n   "),
        ]));

        self::assertInstanceOf(TemplateNode::class, $result);
        self::assertSame(
            ["<ul>\n    ", ' ', '<pre>', "\n    ", '</pre>', "\n"],
            array_map(static fn(TextNode $t): string => $t->content, $result->body),
        );
    }

    #[Test]
    public function staticIncludesAreInlinedThroughTheFragmentLoader(): void
    {
        $optimizer = new StaticIncludeOptimizer(
            static fn(string $name): ?TemplateNode => $name === 'nav' ? self::parse('<nav>{{ x }}</nav>') : null,
        );

        $result = $optimizer->visit(self::parse('{% include "nav" %}{% include dynamic %}{% include "missing" %}'));

        self::assertInstanceOf(TemplateNode::class, $result);
        self::assertNotNull($result->body[0]->inlined);
        self::assertNull($result->body[1]->inlined);
        self::assertNull($result->body[2]->inlined);
        self::assertSame(1, $optimizer->inlinedCount);
    }

    #[Test]
    #[Group('fail-closed')]
    public function includesAreInlinedEightDeep(): void
    {
        $load = static fn(string $name): TemplateNode => self::parse("{% include \"{$name}x\" %}");

        foreach ([8 => new StaticIncludeOptimizer($load), 3 => new StaticIncludeOptimizer(fragmentLoader: $load, maxDepth: 3)] as $depth => $optimizer) {
            $optimizer->visit(self::parse('{% include "x" %}'));

            self::assertSame($depth, $optimizer->inlinedCount);
        }
    }
}
