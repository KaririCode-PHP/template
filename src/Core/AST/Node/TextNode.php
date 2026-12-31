<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * Static text fragment emitted verbatim (after format-specific handling).
 *
 * `$verbatim` marks text of a `{% verbatim %}` block that holds a `t:*`
 * attribute: the author wants it on the page, so no generator refuses it.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\TextNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('<h1>Your order</h1>');
 * $text = $ast->body[0];
 *
 * assert($text instanceof TextNode);
 * assert($text->content === '<h1>Your order</h1>');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: SPEC-001 §3.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class TextNode extends Node
{
    public function __construct(
        public readonly string $content,
        public readonly int $line = 0,
        public readonly bool $verbatim = false,
    ) {
        parent::__construct(NodeKind::Text);
    }
}
