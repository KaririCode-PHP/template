<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\Optimizer;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\CommentNode;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;

/**
 * Pass 2 — removes nodes that can never produce output.
 *
 *   {# comment #}                 → removed
 *   {% if false %}…{% else %}X    → X (inlined fragment)
 *   {% if true %}X{% endif %}     → X (inlined fragment)
 *
 * Inlined fragments are TemplateNodes that CodeGenerators render in place.
 *
 * Preconditions: a constant condition is the literal true, false, 1 or 0.
 *
 * Thread-safety: keeps the depth of its walk; one instance per thread.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\TemplateNode;
 * use KaririCode\Template\Core\AST\Node\TextNode;
 * use KaririCode\Template\Core\Compiler\Optimizer\DeadCodeOptimizer;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{# draft #}{% if false %}Old price{% endif %}Total');
 *
 * $lean = (new DeadCodeOptimizer())->visit($ast);
 *
 * assert($lean instanceof TemplateNode && count($lean->body) === 1);
 * assert($lean->body[0] instanceof TextNode && $lean->body[0]->content === 'Total');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — returns a new tree; never mutates its input.
 *
 * Spec V4.3.3 §28 #7 (Keep It Simple): behaviour-preserving removals only.
 *
 * References: SPEC-001 §3.
 *
 * @see https://en.wikipedia.org/wiki/Dead-code_elimination
 *
 * @api
 */
final class DeadCodeOptimizer extends AbstractAstTransformer
{
    #[\Override]
    public function visitComment(CommentNode $node): ?Node
    {
        return null;
    }

    #[\Override]
    public function visitIf(IfNode $node): ?Node
    {
        if (count($node->branches) !== 1) {
            return $node;
        }

        $condition = strtolower(trim($node->branches[0]['condition']));

        if ($condition === 'false' || $condition === '0') {
            return $node->elseBranch === null ? null : new TemplateNode($node->elseBranch);
        }

        if ($condition === 'true' || $condition === '1') {
            return new TemplateNode($node->branches[0]['body']);
        }

        return $node;
    }
}
