<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Compiler;

use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\Compiler\Optimizer\ConstantFoldingOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\DeadCodeOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\StaticIncludeOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\WhitespaceOptimizer;
use KaririCode\Template\Core\Parser\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConstantFoldingOptimizer::class)]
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

    #[Test]
    public function deadCodeRemovesCommentsAndConstantBranches(): void
    {
        $result = (new DeadCodeOptimizer())->visit(self::parse('{# c #}{% if false %}A{% else %}B{% endif %}'));

        self::assertInstanceOf(TemplateNode::class, $result);
        self::assertCount(1, $result->body);
        self::assertInstanceOf(TemplateNode::class, $result->body[0]);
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
}
