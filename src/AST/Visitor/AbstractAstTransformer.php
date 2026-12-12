<?php

declare(strict_types=1);

namespace KaririCode\Template\AST\Visitor;

use KaririCode\Template\AST\Node;
use KaririCode\Template\AST\Node\BlockNode;
use KaririCode\Template\AST\Node\ComponentNode;
use KaririCode\Template\AST\Node\DirectiveNode;
use KaririCode\Template\AST\Node\ForNode;
use KaririCode\Template\AST\Node\IfNode;
use KaririCode\Template\AST\Node\IncludeNode;
use KaririCode\Template\AST\Node\MacroNode;
use KaririCode\Template\AST\Node\SetNode;
use KaririCode\Template\AST\Node\SlotNode;
use KaririCode\Template\AST\Node\SpacelessNode;
use KaririCode\Template\AST\Node\TemplateNode;

/**
 * Depth-first AST rewriter: rebuilds every container with visited children,
 * then applies the node-level transform from the inherited dispatch.
 *
 * Children mapped to null are removed. Containers are always rebuilt as new
 * instances, so a transform never mutates the tree it received. Optimizers,
 * the inheritance merger and the import resolver all build on this class.
 *
 * Preconditions: subclasses override visit*() only for the nodes they rewrite; returning
 * null deletes the node.
 *
 * Side effects: none: containers are rebuilt and the input tree is never mutated.
 *
 * Example:
 *
 *     $upper = new class extends AbstractAstTransformer {
 *         public function visitText(TextNode $node): ?Node
 *         {
 *             return new TextNode(strtoupper($node->content), $node->line);
 *         }
 *     };
 *     $ast = $upper->visit($ast);
 *
 * ARFA 1.3 P1: Immutable State Transformation — transformations return new trees; the input is never mutated.
 *
 * Spec V4.3.3 §28 #12 (Composition over Inheritance, max 2 levels): one level below AbstractAstVisitor.
 *
 * @see \KaririCode\Template\AST\Visitor\AbstractAstVisitor
 *
 * @api
 */
abstract class AbstractAstTransformer extends AbstractAstVisitor
{
    #[\Override]
    public function visit(Node $node): ?Node
    {
        return parent::visit($this->rebuild($node));
    }

    /**
     * @param list<Node> $nodes
     *
     * @return list<Node>
     */
    protected function visitList(array $nodes): array
    {
        $result = [];

        foreach ($nodes as $child) {
            $visited = $this->visit($child);

            if ($visited !== null) {
                $result[] = $visited;
            }
        }

        return $result;
    }

    private function rebuild(Node $node): Node
    {
        return match (true) {
            $node instanceof TemplateNode  => new TemplateNode($this->visitList($node->body), $node->parent, $node->line),
            $node instanceof IfNode        => new IfNode(
                array_map(
                    fn(array $branch): array => [
                        'condition' => $branch['condition'],
                        'body'      => $this->visitList($branch['body']),
                    ],
                    $node->branches,
                ),
                $node->elseBranch === null ? null : $this->visitList($node->elseBranch),
                $node->line,
            ),
            $node instanceof ForNode       => new ForNode(
                $node->valueVar,
                $node->keyVar,
                $node->collection,
                $this->visitList($node->body),
                $node->elseBody === null ? null : $this->visitList($node->elseBody),
                $node->line,
            ),
            $node instanceof SetNode       => $node->body === null
                ? $node
                : new SetNode($node->name, null, $this->visitList($node->body), $node->line),
            $node instanceof SpacelessNode => new SpacelessNode($this->visitList($node->body), $node->line),
            $node instanceof BlockNode     => new BlockNode($node->name, $this->visitList($node->body), $node->line),
            $node instanceof IncludeNode   => $node->inlined === null
                ? $node
                : new IncludeNode(
                    $node->template,
                    $node->with,
                    $node->only,
                    $node->ignoreMissing,
                    $this->visitList($node->inlined),
                    $node->line,
                ),
            $node instanceof MacroNode     => new MacroNode(
                $node->name,
                $node->parameters,
                $this->visitList($node->body),
                $node->line,
                $node->namespace,
            ),
            $node instanceof ComponentNode => new ComponentNode(
                $node->componentName,
                $node->props,
                array_map(fn(array $body): array => $this->visitList($body), $node->slots),
                $node->line,
            ),
            $node instanceof SlotNode      => $node->defaultBody === null
                ? $node
                : new SlotNode($node->name, $this->visitList($node->defaultBody), $node->line),
            $node instanceof DirectiveNode => new DirectiveNode(
                $node->tag,
                $node->directives,
                $this->visitList($node->attributes),
                $this->visitList($node->body),
                $this->visitList($node->classAttribute),
                $node->selfClosing,
                $node->line,
            ),
            default                        => $node,
        };
    }
}
