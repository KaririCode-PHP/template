<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `<x-name prop="literal" :prop="expr">…slots…</x-name>`.
 *
 * Props prefixed with `:` hold expression source; slot bodies are keyed by
 * slot name (`default` for content outside `<x-slot>`).
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new ComponentNode('alert', ['type' => 'info', ':count' => 'n + 1'], ['default' => [new TextNode('Saved')]]);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class ComponentNode extends Node
{
    public function __construct(
        public readonly string $componentName,
        /** @var array<string, string> */
        public readonly array $props = [],
        /** @var array<string, list<Node>> */
        public readonly array $slots = [],
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Component);
    }
}
