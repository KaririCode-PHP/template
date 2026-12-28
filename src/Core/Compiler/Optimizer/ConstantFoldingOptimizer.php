<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\Optimizer;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;

/**
 * Pass 1 — folds pure numeric arithmetic into text: `{{ 2 * 3 + 1 }}` → "7".
 *
 * NumericExpression decides what qualifies and calculates it as PHP does.
 * Everything else stays for the runtime, `//` (floor division in the
 * template language) and `..` (range) included, and so does arithmetic
 * without a result, such as a division by zero. Nodes with filters are left
 * alone — folding would silently drop the filter chain.
 *
 * Preconditions: none: a node that does not qualify is returned as it is.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $ast = (new ConstantFoldingOptimizer())->visit($ast); // {{ 2 * 3 }} becomes the text 6
 *
 * ARFA 1.3 P1: Immutable State Transformation — returns a new tree; never mutates its input.
 *
 * Spec V4.3.3 §23 (Injection): the expression is calculated, never run as code.
 *
 * @see https://en.wikipedia.org/wiki/Constant_folding
 *
 * @api
 */
final class ConstantFoldingOptimizer extends AbstractAstTransformer
{
    #[\Override]
    public function visitVariable(VariableNode $node): Node
    {
        if ($node->filters !== []) {
            return $node;
        }

        $value = NumericExpression::evaluate($node->expression);

        return $value === null ? $node : new TextNode((string) $value, $node->line);
    }
}
