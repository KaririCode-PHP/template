<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% for [key,] value in collection %}…{% else %}…{% endfor %}`.
 *
 * Loop variables and `loop` metadata are scoped to the loop body; the
 * `else` body renders when the collection is empty.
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
 * use KaririCode\Template\Core\AST\Node\ForNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse(
 *     '{% for sku, qty in cart %}{{ sku }}{% else %}Empty cart{% endfor %}',
 * );
 * $loop = $ast->body[0];
 *
 * assert($loop instanceof ForNode);
 * assert([$loop->keyVar, $loop->valueVar, $loop->collection] === ['sku', 'qty', 'cart']);
 * assert($loop->elseBody !== null);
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
final readonly class ForNode extends Node
{
    public function __construct(
        public readonly string $valueVar,
        public readonly ?string $keyVar,
        public readonly string $collection,
        /** @var list<Node> */
        public readonly array $body,
        /** @var list<Node>|null */
        public readonly ?array $elseBody = null,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::For);
    }
}
