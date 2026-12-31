<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% set name = expr %}` or capture form `{% set name %}…{% endset %}`.
 *
 * Exactly one of `$expression` / `$body` is non-null.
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
 * use KaririCode\Template\Core\AST\Node\SetNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{% set total = price * qty %}');
 * $set = $ast->body[0];
 *
 * assert($set instanceof SetNode);
 * assert([$set->name, $set->expression] === ['total', 'price * qty']);
 * assert($set->body === null);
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
final readonly class SetNode extends Node
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $expression,
        /** @var list<Node>|null */
        public readonly ?array $body = null,
        public readonly int $line = 0,
        /** the template that the node was read from; null when the parser was not told */
        public readonly ?string $origin = null,
    ) {
        parent::__construct(NodeKind::Set);
    }
}
