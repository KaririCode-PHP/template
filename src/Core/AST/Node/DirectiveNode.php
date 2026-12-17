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
 * Side effects: none.
 *
 * Example:
 *
 *     new DirectiveNode('li', ['if' => 'item.visible'], body: [new VariableNode('item.name')]);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class DirectiveNode extends Node
{
    public function __construct(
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
    ) {
        parent::__construct(NodeKind::Directive);
    }
}
