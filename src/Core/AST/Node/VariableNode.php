<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Enum\NodeKind;

/**
 * Output statement: `{{ expr|filter }}` (escaped) or `{!! expr !!}` (raw).
 *
 * `$expression` is template-expression source, compiled by
 * ExpressionCompiler; filters are applied left to right before escaping.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new VariableNode('user.name', [new FilterNode('upper')], EscapeStrategy::Html, line: 5);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class VariableNode extends Node
{
    public function __construct(
        public readonly string $expression,
        /** @var list<FilterNode> */
        public readonly array $filters = [],
        public readonly EscapeStrategy $escape = EscapeStrategy::Html,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Variable);
    }
}
