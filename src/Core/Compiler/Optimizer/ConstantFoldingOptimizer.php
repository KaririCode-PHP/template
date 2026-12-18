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
 * Only digits, whitespace, `+ - * / % ( ) .` qualify; `//` (floor division
 * in the template language, a comment in PHP) and `..` (range) are
 * excluded so folding can never diverge from runtime semantics. Nodes with
 * filters are left alone — folding would silently drop the filter chain.
 *
 * Preconditions: only filterless expressions made of digits and arithmetic operators are
 * folded.
 *
 * Side effects: none: eval() runs only on that whitelisted numeric grammar.
 *
 * Example:
 *
 *     $ast = (new ConstantFoldingOptimizer())->visit($ast); // {{ 2 * 3 }} becomes the text 6
 *
 * ARFA 1.3 P1: Immutable State Transformation — returns a new tree; never mutates its input.
 *
 * Spec V4.3.3 §28 #7 (Keep It Simple): eval() confined to a whitelisted numeric grammar.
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
        if ($node->filters !== [] || !self::isFoldable($node->expression)) {
            return $node;
        }

        try {
            /** @var mixed $value whitelisted numeric grammar (isFoldable); Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
            $value = eval('return ' . $node->expression . ';');
        } catch (\Throwable) {
            return $node;
        }

        return is_int($value) || is_float($value) ? new TextNode((string) $value, $node->line) : $node;
    }

    private static function isFoldable(string $expression): bool
    {
        return preg_match('/^[\d\s+\-*\/%().]+$/', $expression) === 1
            && preg_match('/\d/', $expression) === 1
            && !str_contains($expression, '//')
            && !str_contains($expression, '..')
            && !str_contains($expression, '/*');
    }
}
