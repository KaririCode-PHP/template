<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * Slot outlet inside a template-backed component:
 * `{{ slot("name") }}` or `{% slot "name" %}default{% endslot %}`.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new SlotNode('footer', defaultBody: [new TextNode('no footer')]);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class SlotNode extends Node
{
    public function __construct(
        public readonly string $name,
        /** @var list<Node>|null */
        public readonly ?array $defaultBody = null,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Slot);
    }
}
