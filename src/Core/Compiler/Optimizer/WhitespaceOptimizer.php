<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\Optimizer;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;

/**
 * Last pass (html/email) — collapses inter-line indentation to one "\n".
 *
 * Only whitespace-only text that contains a line break is collapsed, so a
 * space separating two inline outputs (`{{ a }} {{ b }}`) is preserved.
 * Content inside <pre> and <textarea> is never touched: the pass follows
 * the literal text in document order and tracks those elements.
 *
 * Preconditions: applied to html and email output only.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $ast = (new WhitespaceOptimizer())->visit($ast);
 *
 * ARFA 1.3 P1: Immutable State Transformation — returns a new tree; applied to html/email only.
 *
 * Spec V4.3.3 §28 #7 (Keep It Simple): collapses indentation only, never inside <pre>/<textarea>.
 *
 * @see https://html.spec.whatwg.org/multipage/dom.html#inter-element-whitespace
 *
 * @api
 */
final class WhitespaceOptimizer extends AbstractAstTransformer
{
    private int $preformatted = 0;

    #[\Override]
    public function visitText(TextNode $node): Node
    {
        $collapsible = $this->preformatted === 0
            && $node->content !== "\n"
            && str_contains($node->content, "\n")
            && trim($node->content) === '';

        $opened              = preg_match_all('/<(?:pre|textarea)(?=[\s>])/i', $node->content);
        $closed              = preg_match_all('/<\/(?:pre|textarea)\s*>/i', $node->content);
        $this->preformatted  = max(0, $this->preformatted + (int) $opened - (int) $closed);

        return $collapsible ? new TextNode("\n", $node->line) : $node;
    }
}
