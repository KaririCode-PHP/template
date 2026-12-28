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
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\NullsafeFilterNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{{ user.bio?|upper }}');
 * $bio = $ast->body[0];
 *
 * assert($bio instanceof NullsafeFilterNode);
 * assert($bio->expression === 'user.bio');
 * assert($bio->filters[0]->name === 'upper');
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
