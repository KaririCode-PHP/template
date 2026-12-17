<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * Token categories produced by TemplateLexer and ExpressionLexer.
 *
 * Template-level tokens carry raw inner source (`{{ … }}`, `{% … %}`);
 * expression-level tokens are produced on demand when a tag or output
 * expression is parsed. Pure enum: the values never leave the process.
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $isOutput = $token->is(TokenType::Output);
 *
 * ARFA 1.3 P1: Immutable State Transformation — discriminator of immutable tokens.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * @see https://twig.symfony.com/doc/3.x/internals.html#the-lexer
 *
 * @api
 */
enum TokenType
{
    // ── Template level ───────────────────────────────────────────────────
    case Text;
    case Output;
    case RawOutput;
    case Tag;
    case Comment;
    case ComponentOpen;
    case ComponentClose;
    case SlotOpen;
    case SlotClose;
    case DirectiveOpen;
    case DirectiveClose;
    case Eof;

    // ── Expression level ─────────────────────────────────────────────────
    case Name;
    case Number;
    case String;
    case Operator;
    case Punctuation;
    case End;
}
