<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * Root of a template AST, or an inlined fragment (constant-true branch,
 * `parent()` block content, static include) rendered in place.
 *
 * `$parent` holds the `{% extends %}` target until TemplateCompiler merges
 * the inheritance chain; a fully resolved tree has `$parent === null`.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new TemplateNode([new TextNode('Hi ')], parent: 'layouts/base');
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class TemplateNode extends Node
{
    public function __construct(
        /** @var list<Node> */
        public readonly array $body,
        public readonly ?string $parent = null,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Root);
    }
}
