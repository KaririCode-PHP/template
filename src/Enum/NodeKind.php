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
 * Side effects: none.
 *
 * Example:
 *
 *     $isText = $node->kind === NodeKind::Text;
 *
 * ARFA 1.3 P1: Immutable State Transformation — discriminator of immutable AST nodes.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum: the kind never leaves the process.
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
