<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% if %}…{% elseif %}…{% else %}…{% endif %}`.
 *
 * Each branch is `array{condition: string, body: list<Node>}`.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new IfNode([['condition' => 'user.admin', 'body' => [new TextNode('Admin')]]], elseBranch: [new TextNode('User')]);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class IfNode extends Node
{
    public function __construct(
        /** @var list<array{condition: string, body: list<Node>}> */
        public readonly array $branches,
        /** @var list<Node>|null */
        public readonly ?array $elseBranch = null,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::If);
    }
}
