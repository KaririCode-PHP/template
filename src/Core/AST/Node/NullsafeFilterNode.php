<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * Nullsafe output `{{ expr?|filter }}`: when `expr` is null the whole
 * filter chain is skipped and nothing is emitted (mirrors PHP `?->`).
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new NullsafeFilterNode('user.bio', [new FilterNode('markdown')]);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class NullsafeFilterNode extends Node
{
    public function __construct(
        public readonly string $expression,
        /** @var list<FilterNode> */
        public readonly array $filters = [],
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::NullsafeFilter);
    }
}
