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
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\ComponentNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('<x-alert type="info" :count="n + 1">Saved</x-alert>');
 * $alert = $ast->body[0];
 *
 * assert($alert instanceof ComponentNode);
 * assert($alert->componentName === 'alert');
 * assert($alert->props === ['type' => 'info', ':count' => 'n + 1']);
 * assert(isset($alert->slots['default']));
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
