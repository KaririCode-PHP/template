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
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\SlotNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{% slot "footer" %}No footer{% endslot %}');
 * $slot = $ast->body[0];
 *
 * assert($slot instanceof SlotNode);
 * assert($slot->name === 'footer');
 * assert($slot->defaultBody !== null);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: SPEC-001 §4.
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
