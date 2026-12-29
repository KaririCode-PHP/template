<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * Finds where a template delimiter ends: `{{ … }}`, `{!! … !!}`, `{% … %}`,
 * `{# … #}`, and a verbatim block as a whole.
 *
 * Quoted strings and balanced braces inside a delimiter hide its closer, so
 * `{{ {a: {b: 1}} }}` and `{{ '}}' }}` end at their last two braces.
 * TemplateLexer and TagReader share this reading, so no tag ends inside a
 * delimiter.
 *
 * Preconditions: none.
 *
 * Thread-safety: shares nothing between calls.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $end = Delimiter::endAt('<p {{ a|default(">") }}>', 3); // the offset of the last ">"
 *
 * ARFA 1.3 P1: Immutable State Transformation — source in, an offset out.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): one reading of the delimiters for every caller.
 *
 * @see https://twig.symfony.com/doc/3.x/templates.html
 *
 * @internal
 */
final class Delimiter
{
    /** What opens a delimiter, as a part of a pattern. */
    public const string OPENER = '\{(?:\{|!!|%|#)';

    private const array CLOSERS = ['{{' => '}}', '{!!' => '!!}', '{%' => '%}', '{#' => '#}'];

    /** What can end a delimiter, hide its end or nest inside it. */
    private const string MARKS = '"\'{}!%';

    private function __construct() {}

    /** The delimiter that opens at $offset, null when none does. */
    public static function openerAt(string $source, int $offset): ?string
    {
        return preg_match('/\G' . self::OPENER . '/', $source, $m, 0, $offset) === 1 ? $m[0] : null;
    }

    /** The offset of what closes a delimiter whose content starts at $from, null when nothing does. */
    public static function closerOf(string $opener, string $source, int $from): ?int
    {
        if ($opener === '{#') {
            $end = strpos($source, '#}', $from);

            return $end === false ? null : $end;
        }

        $closer = self::CLOSERS[$opener];
        $depth  = 0;
        $i      = $from + strcspn($source, self::MARKS, $from);

        while ($i < strlen($source)) {
            if ($depth === 0 && substr_compare($source, $closer, $i, strlen($closer)) === 0) {
                return $i;
            }

            $char  = $source[$i];
            $depth = match ($char) {
                '{'     => $depth + 1,
                '}'     => max(0, $depth - 1),
                default => $depth,
            };
            $i     = $char === '"' || $char === "'" ? self::endOfString($source, $i) : $i + 1;
            $i    += strcspn($source, self::MARKS, $i);
        }

        return null;
    }

    /**
     * The offset after the delimiter that opens at $offset, null when nothing closes it. Nothing inside
     * a verbatim block is template syntax, so the block goes up to its end tag.
     *
     * @param int $offset where openerAt() found one
     */
    public static function endAt(string $source, int $offset): ?int
    {
        $opener = self::openerAt($source, $offset) ?? '{{';
        $from   = $offset + strlen($opener);
        $closer = self::closerOf(opener: $opener, source: $source, from: $from);

        if ($closer === null) {
            return null;
        }

        $end = $closer + strlen(self::CLOSERS[$opener]);

        return $opener === '{%' && preg_match('/\A-?\s*verbatim\s*-?\z/', substr($source, $from, $closer - $from)) === 1
            ? self::endOfVerbatim($source, $end)
            : $end;
    }

    private static function endOfVerbatim(string $source, int $from): ?int
    {
        $found = preg_match('/\{%-?\s*endverbatim\s*-?%\}/', $source, $m, PREG_OFFSET_CAPTURE, $from) === 1;

        return $found ? $m[0][1] + strlen($m[0][0]) : null;
    }

    /** The offset after the string whose quote stands at $start, or the source length when it never closes. */
    private static function endOfString(string $source, int $start): int
    {
        $length = strlen($source);
        $marks  = '\\' . $source[$start];
        $i      = $start + 1;
        $i     += strcspn($source, $marks, $i);

        while ($i < $length && $source[$i] === '\\') {
            $i  = min($i + 2, $length);
            $i += strcspn($source, $marks, $i);
        }

        return min($i + 1, $length);
    }
}
