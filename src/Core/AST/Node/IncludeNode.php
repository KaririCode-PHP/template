<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% include expr [ignore missing] [with expr] [only] %}`.
 *
 * `$template` is expression source (usually a string literal). When the
 * StaticIncludeOptimizer inlines a static partial, `$inlined` carries its
 * body and no runtime include call is emitted.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new IncludeNode('"partials/nav"', with: '{active: "docs"}', only: true);
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class IncludeNode extends Node
{
    public function __construct(
        public readonly string $template,
        public readonly ?string $with = null,
        public readonly bool $only = false,
        public readonly bool $ignoreMissing = false,
        /** @var list<Node>|null */
        public readonly ?array $inlined = null,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Include);
    }
}
