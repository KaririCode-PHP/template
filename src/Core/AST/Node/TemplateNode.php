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
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\TemplateNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{% extends "layouts/base" %}');
 *
 * assert($ast instanceof TemplateNode);
 * assert($ast->parent === 'layouts/base');   // null once TemplateCompiler has merged the chain
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: ADR-007; SPEC-001 §3.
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
        /** the template that the node was read from; null when the parser was not told */
        public readonly ?string $origin = null,
    ) {
        parent::__construct(NodeKind::Root);
    }
}
