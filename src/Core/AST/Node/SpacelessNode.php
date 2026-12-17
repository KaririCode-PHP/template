<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% spaceless %}…{% endspaceless %}` — removes whitespace between tags.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new SpacelessNode([new TextNode('<p> x </p>')]);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class SpacelessNode extends Node
{
    public function __construct(
        /** @var list<Node> */
        public readonly array $body,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Spaceless);
    }
}
