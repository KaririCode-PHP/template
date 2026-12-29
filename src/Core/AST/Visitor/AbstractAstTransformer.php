<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Visitor;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\BlockNode;
use KaririCode\Template\Core\AST\Node\ComponentNode;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\IncludeNode;
use KaririCode\Template\Core\AST\Node\MacroNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Node\SlotNode;
use KaririCode\Template\Core\AST\Node\SpacelessNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\Expression\NestingLimit;
use KaririCode\Template\Exception\SyntaxException;

/**
 * Depth-first AST rewriter: rebuilds every container with visited children,
 * then applies the node-level transform from the inherited dispatch.
 *
 * Children mapped to null are removed. Containers are always rebuilt as new
 * instances, so a transform never mutates the tree it received. Optimizers,
 * the inheritance merger and the import resolver all build on this class.
 *
 * Preconditions: subclasses override visit*() only for the nodes they rewrite; returning
 * null deletes the node. A tree that nests deeper than NestingLimit::LEVELS is refused (TM_7014).
 *
 * Thread-safety: keeps a depth counter; do not share one between concurrent
 * visits.
 *
 * Side effects: none: containers are rebuilt and the input tree is never mutated.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\TextNode;
 * use KaririCode\Template\Core\AST\Node;
 * use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $shout = new class extends AbstractAstTransformer {
 *     public function visitText(TextNode $node): ?Node
 *     {
 *         return new TextNode(strtoupper($node->content), $node->line);
 *     }
 * };
 * $ast = (new TemplateParser())->parse('{% if paid %}thank you{% endif %}');
 * $result = $shout->visit($ast);
 *
 * assert($result->body[0]->branches[0]['body'][0]->content === 'THANK YOU');
 * assert($ast->body[0]->branches[0]['body'][0]->content === 'thank you');   // input untouched
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — transformations return new trees; the input is never mutated.
 *
 * Spec V4.3.3 §28 #12 (Composition over Inheritance, max 2 levels): one level below AbstractAstVisitor.
 *
 * References: ADR-007.
 *
 * @see \KaririCode\Template\Core\AST\Visitor\AbstractAstVisitor
 *
 * @api
 */
abstract class AbstractAstTransformer extends AbstractAstVisitor
{
    /** How many nodes are being visited around the current one. */
    private int $nesting = 0;

    /** @throws SyntaxException on nesting deeper than NestingLimit::LEVELS below the root */
    #[\Override]
    public function visit(Node $node): ?Node
    {
        if ($this->nesting > NestingLimit::LEVELS + 1) {
            throw SyntaxException::nestingTooDeep(node: $node->kind->name, line: 0);
        }

        ++$this->nesting;

        try {
            return parent::visit($this->rebuild($node));
        } finally {
            --$this->nesting;
        }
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
            $node instanceof TemplateNode  => new TemplateNode(
                body: $this->visitList($node->body),
                parent: $node->parent,
                line: $node->line,
                origin: $node->origin,
            ),
            $node instanceof IfNode        => new IfNode(
                branches: array_map(
                    fn(array $branch): array => [
                        'condition' => $branch['condition'],
                        'body'      => $this->visitList($branch['body']),
                    ],
                    $node->branches,
                ),
                elseBranch: $node->elseBranch === null ? null : $this->visitList($node->elseBranch),
                line: $node->line,
            ),
            $node instanceof ForNode       => new ForNode(
                valueVar: $node->valueVar,
                keyVar: $node->keyVar,
                collection: $node->collection,
                body: $this->visitList($node->body),
                elseBody: $node->elseBody === null ? null : $this->visitList($node->elseBody),
                line: $node->line,
            ),
            $node instanceof SetNode       => $node->body === null
                ? $node
                : new SetNode(name: $node->name, expression: null, body: $this->visitList($node->body), line: $node->line, origin: $node->origin),
            $node instanceof SpacelessNode => new SpacelessNode($this->visitList($node->body), $node->line),
            $node instanceof BlockNode     => new BlockNode(name: $node->name, body: $this->visitList($node->body), line: $node->line, origin: $node->origin),
            $node instanceof IncludeNode   => $node->inlined === null
                ? $node
                : new IncludeNode(
                    template: $node->template,
                    with: $node->with,
                    only: $node->only,
                    ignoreMissing: $node->ignoreMissing,
                    inlined: $this->visitList($node->inlined),
                    line: $node->line,
                ),
            $node instanceof MacroNode     => new MacroNode(
                name: $node->name,
                parameters: $node->parameters,
                body: $this->visitList($node->body),
                line: $node->line,
                namespace: $node->namespace,
                origin: $node->origin,
            ),
            $node instanceof ComponentNode => new ComponentNode(
                componentName: $node->componentName,
                props: $node->props,
                slots: array_map(fn(array $body): array => $this->visitList($body), $node->slots),
                line: $node->line,
            ),
            $node instanceof SlotNode      => $node->defaultBody === null
                ? $node
                : new SlotNode(name: $node->name, defaultBody: $this->visitList($node->defaultBody), line: $node->line),
            $node instanceof DirectiveNode => new DirectiveNode(
                tag: $node->tag,
                directives: $node->directives,
                attributes: $this->visitList($node->attributes),
                body: $this->visitList($node->body),
                classAttribute: $this->visitList($node->classAttribute),
                selfClosing: $node->selfClosing,
                line: $node->line,
                void: $node->void,
            ),
            default                        => $node,
        };
    }
}
