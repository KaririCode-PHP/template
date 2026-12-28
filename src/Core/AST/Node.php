<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST;

use KaririCode\Template\Enum\NodeKind;

/**
 * Base type of every template AST node.
 *
 * Subclasses expose their data exclusively through promoted `readonly`
 * properties; optimizers build new nodes instead of mutating existing ones
 * (see AbstractAstTransformer). The `kind` discriminator drives visitor
 * dispatch with a single `match` — no reflection, no `instanceof` chains.
 *
 * Preconditions: subclasses pass their own NodeKind; nodes are built by TemplateParser
 * and transformers and are never mutated.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Parser\TemplateParser;
 * use KaririCode\Template\Enum\NodeKind;
 *
 * $ast = (new TemplateParser())->parse('Total: {{ total }}');
 *
 * assert($ast->body[0]->kind === NodeKind::Text);
 * assert($ast->body[1]->kind === NodeKind::Variable);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — a node never changes after construction.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type without identity or behaviour.
 *
 * References: ADR-007; SPEC-001 §3.
 *
 * @see \KaririCode\Template\Core\AST\Visitor\AbstractAstVisitor
 *
 * @api
 */
abstract readonly class Node
{
    public function __construct(
        public readonly NodeKind $kind,
    ) {}
}
