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
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\IncludeNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse(
 *     '{% include "partials/nav" with {active: "docs"} only %}',
 * );
 * $include = $ast->body[0];
 *
 * assert($include instanceof IncludeNode);
 * assert($include->template === '"partials/nav"');   // expression source, quotes included
 * assert($include->with === '{active: "docs"}');
 * assert($include->only);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: ADR-007; SPEC-001 §4.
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
