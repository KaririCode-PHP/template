<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * HTML element carrying `t:*` directives, e.g.
 * `<li t:foreach="items as item" t:if="item.visible" t:class="{on: item.active}">`.
 *
 * Evaluation order mirrors Latte n:attributes: foreach (outer) → if →
 * element with class composition. `$attributes` is the remaining opening-tag
 * attribute markup parsed as template nodes; `foreach` is normalised by the
 * parser into `foreach` (collection), `foreach.key` and `foreach.value`.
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
 * use KaririCode\Template\Core\AST\Node\DirectiveNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('<li t:if="item.visible">{{ item.name }}</li>');
 * $item = $ast->body[0];
 *
 * assert($item instanceof DirectiveNode);
 * assert($item->tag === 'li');
 * assert($item->directives === ['if' => 'item.visible']);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: ADR-006; SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class DirectiveNode extends Node
{
    public function __construct(
        /** The name of the element as written, which matters in XML */
        public readonly string $tag,
        /** @var array<string, string> directive name → expression source */
        public readonly array $directives,
        /** @var list<Node> */
        public readonly array $attributes = [],
        /** @var list<Node> */
        public readonly array $body = [],
        /** @var list<Node> static `class="…"` value merged with t:class */
        public readonly array $classAttribute = [],
        public readonly bool $selfClosing = false,
        public readonly int $line = 0,
        /** Whether the element has no content and no closing tag, as `<br>`; null when its name decides */
        public readonly ?bool $void = null,
    ) {
        parent::__construct(NodeKind::Directive);
    }
}
