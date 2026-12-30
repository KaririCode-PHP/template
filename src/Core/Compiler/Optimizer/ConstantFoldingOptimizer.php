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
 * Thread-safety: keeps the depth of its walk; one instance per thread.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\TemplateNode;
 * use KaririCode\Template\Core\AST\Node\TextNode;
 * use KaririCode\Template\Core\Compiler\Optimizer\ConstantFoldingOptimizer;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('Boxes: {{ 2 * 3 + 1 }}');
 *
 * $folded = (new ConstantFoldingOptimizer())->visit($ast);
 *
 * assert($folded instanceof TemplateNode);
 * assert($folded->body[1] instanceof TextNode && $folded->body[1]->content === '7');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — returns a new tree; never mutates its input.
 *
 * Spec V4.3.3 §23 (Injection): the expression is calculated, never run as code.
 *
 * References: SPEC-001 §3.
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

        // Where the value stands decides what an infinite one becomes: null in JSON and in a script.
        return $value === null || !is_finite($value) ? $node : new TextNode((string) $value, $node->line);
    }
}
