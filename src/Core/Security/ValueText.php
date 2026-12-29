<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

/**
 * The text of a value in a compiled template.
 *
 * An array has no text. PHP writes the word `Array` in its place and reports a warning; a
 * template prints nothing, as for a missing variable. The filters `join` and `json` print
 * what an array holds.
 *
 * Preconditions: the code given to expression() is one PHP expression.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none: it returns PHP source and never evaluates it.
 *
 * Example:
 *
 *     $php = ValueText::expression('$name'); // (is_array($__v = $name) ? '' : (string) $__v)
 *
 * ARFA 1.3 P4: Protocol Agnosticism — the same text in every output format.
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): one rule for outputs, attributes and the operator `~`.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://www.php.net/manual/en/language.types.string.php#language.types.string.casting
 *
 * @internal used by EscaperService, ExpressionCompiler and the code generators
 */
final class ValueText
{
    /** PHP for the text of the value of $value. It keeps that value in the scratch variable `$__v`, or finds it there. */
    public static function expression(string $value): string
    {
        $tested = $value === '$__v' ? $value : "\$__v = {$value}";

        return "(is_array({$tested}) ? '' : (string) \$__v)";
    }
}
