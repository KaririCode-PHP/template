<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% macro name(a, b = default) %}…{% endmacro %}`.
 *
 * `$parameters` maps parameter name to default-value expression source
 * (null when the parameter has no default). Imported macros carry the
 * namespace of their library so sibling calls (`_self.x()`, `x()`) keep
 * resolving inside the importing template.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new MacroNode('input', ['name' => null, 'type' => '"text"'], [new VariableNode('name')]);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class MacroNode extends Node
{
    public function __construct(
        public readonly string $name,
        /** @var array<string, string|null> */
        public readonly array $parameters,
        /** @var list<Node> */
        public readonly array $body,
        public readonly int $line = 0,
        /** namespace used to resolve macro calls inside the body ("" = template-local) */
        public readonly string $namespace = '',
    ) {
        parent::__construct(NodeKind::Macro);
    }
}
