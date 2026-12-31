<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\AST;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\BlockNode;
use KaririCode\Template\Core\AST\Node\CommentNode;
use KaririCode\Template\Core\AST\Node\ComponentNode;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\ImportNode;
use KaririCode\Template\Core\AST\Node\IncludeNode;
use KaririCode\Template\Core\AST\Node\MacroNode;
use KaririCode\Template\Core\AST\Node\NullsafeFilterNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Node\SlotNode;
use KaririCode\Template\Core\AST\Node\SpacelessNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstVisitor;
use KaririCode\Template\Core\Parser\TemplateParser;
use KaririCode\Template\Enum\NodeKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The visitor an application extends: what it does with the nodes whose method it does not override. */
#[CoversClass(AbstractAstVisitor::class)]
final class AbstractAstVisitorTest extends TestCase
{
    /** @return iterable<string, array{string, class-string<Node>}> template, the type of its only node */
    public static function constructs(): iterable
    {
        yield 'text' => ['Hi', TextNode::class];
        yield 'output' => ['{{ a }}', VariableNode::class];
        yield 'filters of a value that may be null' => ['{{ a?|upper }}', NullsafeFilterNode::class];
        yield 'comment' => ['{# a #}', CommentNode::class];
        yield 'if' => ['{% if a %}x{% endif %}', IfNode::class];
        yield 'for' => ['{% for a in b %}x{% endfor %}', ForNode::class];
        yield 'set' => ['{% set a = 1 %}', SetNode::class];
        yield 'spaceless' => ['{% spaceless %}x{% endspaceless %}', SpacelessNode::class];
        yield 'block' => ['{% block a %}x{% endblock %}', BlockNode::class];
        yield 'include' => ['{% include "a" %}', IncludeNode::class];
        yield 'macro' => ['{% macro a() %}x{% endmacro %}', MacroNode::class];
        yield 'import' => ['{% import "a" as b %}', ImportNode::class];
        yield 'component' => ['<x-a>x</x-a>', ComponentNode::class];
        yield 'slot' => ['{% slot a %}x{% endslot %}', SlotNode::class];
        yield 'element with a directive' => ['<p t:if="a">x</p>', DirectiveNode::class];
    }

    /** @param class-string<Node> $type */
    #[Test]
    #[DataProvider('constructs')]
    public function aNodeWithoutAMethodOfItsOwnIsHandedBack(string $template, string $type): void
    {
        $tree    = (new TemplateParser())->parse($template);
        $visitor = new class extends AbstractAstVisitor {};

        self::assertCount(1, $tree->body);
        self::assertInstanceOf($type, $tree->body[0]);
        self::assertSame($tree->body[0], $visitor->visit($tree->body[0]));
        self::assertSame($tree, $visitor->visit($tree));
    }

    #[Test]
    public function aNodeOfTheApplicationIsHandedBack(): void
    {
        $node = new readonly class (NodeKind::Text) extends Node {};

        self::assertSame($node, (new class extends AbstractAstVisitor {})->visit($node));
    }

    #[Test]
    public function anOverriddenMethodReceivesOnlyTheNodesOfItsType(): void
    {
        $visitor = new class extends AbstractAstVisitor {
            /** @var list<string> */
            public array $names = [];

            public function visitImport(ImportNode $node): ?Node
            {
                $this->names[] = $node->template;

                return null;
            }
        };
        $tree = (new TemplateParser())->parse('{% import "forms" as f %}{% include "nav" %}{% from "icons" import star %}');
        $left = array_values(array_filter(array_map($visitor->visit(...), $tree->body)));

        self::assertSame(['forms', 'icons'], $visitor->names);
        self::assertSame([$tree->body[1]], $left);
        self::assertInstanceOf(TemplateNode::class, $visitor->visit($tree));
    }
}
