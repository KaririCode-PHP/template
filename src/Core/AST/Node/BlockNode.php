<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% block name %}…{% endblock %}` — an overridable region.
 *
 * After inheritance resolution a block renders its (possibly overridden)
 * body in place.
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
 * use KaririCode\Template\Core\AST\Node\BlockNode;
 * use KaririCode\Template\Core\AST\Node\TextNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{% block content %}Hello{% endblock %}');
 * $block = $ast->body[0];
 *
 * assert($block instanceof BlockNode);
 * assert($block->name === 'content');
 * assert($block->body[0] instanceof TextNode && $block->body[0]->content === 'Hello');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: ADR-007; SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class BlockNode extends Node
{
    public function __construct(
        public readonly string $name,
        /** @var list<Node> */
        public readonly array $body,
        public readonly int $line = 0,
        /** the template that the node was read from; null when the parser was not told */
        public readonly ?string $origin = null,
    ) {
        parent::__construct(NodeKind::Block);
    }
}
