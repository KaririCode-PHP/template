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
 * Thread-safety: tracks open <pre> and <textarea>; one instance per template.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\TemplateNode;
 * use KaririCode\Template\Core\AST\Node\TextNode;
 * use KaririCode\Template\Core\Compiler\Optimizer\WhitespaceOptimizer;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse("{{ sku }}\n        {{ price }}");
 *
 * $compact = (new WhitespaceOptimizer())->visit($ast);
 *
 * assert($compact instanceof TemplateNode);
 * assert($compact->body[1] instanceof TextNode && $compact->body[1]->content === "\n");
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — returns a new tree; applied to html/email only.
 *
 * Spec V4.3.3 §28 #7 (Keep It Simple): collapses indentation only, never inside <pre>/<textarea>.
 *
 * References: SPEC-001 §3.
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
