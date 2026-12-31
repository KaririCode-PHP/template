<?php

declare(strict_types=1);

namespace KaririCode\Template\Enum;

/**
 * Stable string codes for template AST node kinds.
 *
 * Backed enum because the codes appear in debug dumps and compiled-cache
 * diagnostics, an external contract that must stay stable across releases.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 * use KaririCode\Template\Enum\NodeKind;
 *
 * $ast = (new TemplateParser())->parse('Hi {{ name }}{% if vip %}!{% endif %}');
 * $kinds = array_map(static fn(Node $node): NodeKind => $node->kind, $ast->body);
 *
 * assert($ast->kind === NodeKind::Root);
 * assert($kinds === [NodeKind::Text, NodeKind::Variable, NodeKind::If]);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — discriminator of immutable AST nodes.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum: the kind never leaves the process.
 *
 * References: SPEC-001 §3.
 *
 * @see \KaririCode\Template\Core\AST\Node
 *
 * @api
 */
enum NodeKind
{
    // ── Structure ────────────────────────────────────────────────────────
    case Root;
    case Text;
    case Comment;

    // ── Output ───────────────────────────────────────────────────────────
    case Variable;
    case NullsafeFilter;
    case Filter;

    // ── Control flow ─────────────────────────────────────────────────────
    case If;
    case For;
    case Set;
    case Spaceless;

    // ── Composition ──────────────────────────────────────────────────────
    case Block;
    case Include;
    case Macro;
    case Import;

    // ── Components & directives ──────────────────────────────────────────
    case Component;
    case Slot;
    case Directive;
}
