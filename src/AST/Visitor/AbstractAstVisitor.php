<?php

declare(strict_types=1);

namespace KaririCode\Template\AST\Visitor;

use KaririCode\Template\AST\Node;
use KaririCode\Template\AST\Node\BlockNode;
use KaririCode\Template\AST\Node\CommentNode;
use KaririCode\Template\AST\Node\ComponentNode;
use KaririCode\Template\AST\Node\DirectiveNode;
use KaririCode\Template\AST\Node\ForNode;
use KaririCode\Template\AST\Node\IfNode;
use KaririCode\Template\AST\Node\ImportNode;
use KaririCode\Template\AST\Node\IncludeNode;
use KaririCode\Template\AST\Node\MacroNode;
use KaririCode\Template\AST\Node\NullsafeFilterNode;
use KaririCode\Template\AST\Node\SetNode;
use KaririCode\Template\AST\Node\SlotNode;
use KaririCode\Template\AST\Node\SpacelessNode;
use KaririCode\Template\AST\Node\TemplateNode;
use KaririCode\Template\AST\Node\TextNode;
use KaririCode\Template\AST\Node\VariableNode;

/**
 * Dispatch-only visitor: routes each node to its typed `visit*()` method
 * (instanceof dispatch, so every override receives a precisely typed node).
 *
 * Performs no traversal on its own — CodeGenerators descend manually while
 * emitting code; optimizers use AbstractAstTransformer, which adds
 * depth-first reconstruction. Every default is the identity transform.
 *
 * Preconditions: dispatch is by instanceof; node types without a visit*() override are
 * returned unchanged.
 *
 * Side effects: none in the base class; subclasses may accumulate state of their own.
 *
 * Example:
 *
 *     final class TextCounter extends AbstractAstVisitor
 *     {
 *         public int $count = 0;
 *
 *         public function visitText(TextNode $node): ?Node
 *         {
 *             ++$this->count;
 *
 *             return $node;
 *         }
 *     }
 *
 * ARFA 1.3 P1: Immutable State Transformation — visits map nodes to nodes without mutating them.
 *
 * Spec V4.3.3 §28 #2 (Open/Closed): extended by overriding precisely typed visit methods.
 *
 * @see https://refactoring.guru/design-patterns/visitor
 *
 * @api
 */
abstract class AbstractAstVisitor
{
    public function visit(Node $node): ?Node
    {
        return match (true) {
            $node instanceof TemplateNode       => $this->visitTemplate($node),
            $node instanceof TextNode           => $this->visitText($node),
            $node instanceof VariableNode       => $this->visitVariable($node),
            $node instanceof NullsafeFilterNode => $this->visitNullsafeFilter($node),
            $node instanceof CommentNode        => $this->visitComment($node),
            $node instanceof IfNode             => $this->visitIf($node),
            $node instanceof ForNode            => $this->visitFor($node),
            $node instanceof SetNode            => $this->visitSet($node),
            $node instanceof SpacelessNode      => $this->visitSpaceless($node),
            $node instanceof BlockNode          => $this->visitBlock($node),
            $node instanceof IncludeNode        => $this->visitInclude($node),
            $node instanceof MacroNode          => $this->visitMacro($node),
            $node instanceof ImportNode         => $this->visitImport($node),
            $node instanceof ComponentNode      => $this->visitComponent($node),
            $node instanceof SlotNode           => $this->visitSlot($node),
            $node instanceof DirectiveNode      => $this->visitDirective($node),
            default                             => $node,
        };
    }

    // ── Identity defaults ────────────────────────────────────────────────

    public function visitTemplate(TemplateNode $node): ?Node
    {
        return $node;
    }

    public function visitText(TextNode $node): ?Node
    {
        return $node;
    }

    public function visitVariable(VariableNode $node): ?Node
    {
        return $node;
    }

    public function visitNullsafeFilter(NullsafeFilterNode $node): ?Node
    {
        return $node;
    }

    public function visitComment(CommentNode $node): ?Node
    {
        return $node;
    }

    public function visitIf(IfNode $node): ?Node
    {
        return $node;
    }

    public function visitFor(ForNode $node): ?Node
    {
        return $node;
    }

    public function visitSet(SetNode $node): ?Node
    {
        return $node;
    }

    public function visitSpaceless(SpacelessNode $node): ?Node
    {
        return $node;
    }

    public function visitBlock(BlockNode $node): ?Node
    {
        return $node;
    }

    public function visitInclude(IncludeNode $node): ?Node
    {
        return $node;
    }

    public function visitMacro(MacroNode $node): ?Node
    {
        return $node;
    }

    public function visitImport(ImportNode $node): ?Node
    {
        return $node;
    }

    public function visitComponent(ComponentNode $node): ?Node
    {
        return $node;
    }

    public function visitSlot(SlotNode $node): ?Node
    {
        return $node;
    }

    public function visitDirective(DirectiveNode $node): ?Node
    {
        return $node;
    }
}
