<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

/**
 * Follows JavaScript source far enough to tell whether the next position is
 * inside a string, a template literal or a regular expression (ADR-005).
 *
 * EscapeContextDetector feeds it the literal text of `<script>` bodies and of
 * `on*` attribute values, with character references decoded. An output there
 * is written as a JSON literal: a complete value in code position, but inside
 * a string, template literal or regular expression its quotes would close the
 * author's literal. enclosure() names those positions so the compiler can
 * refuse them (TM_7070).
 *
 *   code ─' or "──────────────────► string ─same quote─► code
 *   code ─`───────────────────────► template ─${─► code ─} at depth 0─► template ─`─► code
 *   code ─//, <!--, --> at line start─► line comment ─line end─► code
 *   code ─/*──────────────────────► block comment ─*\/─► code
 *   code ─/ where a regex may start─► regex ─[─► class ─]─► regex ─/─► code
 *
 * A line end also closes a quoted string or a regular expression, which a
 * valid one never contains, so a misread token cannot reach past its line.
 * Whether a `/` starts a regular expression follows the preceding token, as
 * Go's html/template decides it (nextJSCtx).
 *
 * Preconditions: source is fed in order; valueEmitted() is called after each output.
 *
 * Thread-safety: mutable; use one per script being read.
 *
 * Side effects: mutates only its own state.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Security\JavaScriptScanner;
 *
 * $scanner = new JavaScriptScanner();
 * $scanner->feed('let greeting = "Hello, ');
 * assert($scanner->enclosure() === 'string');   // an output here would be refused
 *
 * $scanner->reset();
 * $scanner->feed('const half = ');
 * $scanner->valueEmitted();                     // an output: the "/" after it divides
 * $scanner->feed(' / ');
 * assert($scanner->enclosure() === null);
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — JavaScript lexing stays inside the HTML adapter.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): positions no escaper makes safe are found at compile time.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://go.googlesource.com/go/+/HEAD/src/html/template/js.go
 *
 * @api
 */
final class JavaScriptScanner
{
    /** Keywords after which `/` starts a regular expression (Go html/template, regexpPrecederKeywords). */
    private const array REGEX_KEYWORDS = [
        'break', 'case', 'continue', 'delete', 'do', 'else', 'finally', 'in',
        'instanceof', 'return', 'throw', 'try', 'typeof', 'void', 'yield',
    ];

    /** Punctuators after which `/` starts a regular expression; `/` here is a division operator. */
    private const string REGEX_PRECEDERS = ',<>=*%&|^?!~([:;{}/';

    /** Code characters kept for the regular-expression decision. */
    private const int TAIL = 64;

    private string $state = 'code';

    /** The last code characters, each whitespace run folded into one space. */
    private string $tail = '';

    /** @var list<int> open braces inside each open `${` substitution */
    private array $substitutions = [];

    private bool $escaped = false;

    /** Only whitespace and comments since the last line end (for `-->` comments). */
    private bool $lineStart = true;

    public function reset(): void
    {
        $this->state         = 'code';
        $this->tail          = '';
        $this->substitutions = [];
        $this->escaped       = false;
        $this->lineStart     = true;
    }

    public function feed(string $source): void
    {
        $length = strlen($source);
        $i      = 0;

        while ($i < $length) {
            $i = match ($this->state) {
                'code'           => $this->inCode($source, $i),
                'slash'          => $this->afterSlash($source, $i),
                '`'              => $this->inTemplate($source, $i),
                'line'           => $this->inLineComment($source, $i),
                'block'          => $this->inBlockComment($source, $i),
                'regex', 'class' => $this->inRegex($source, $i),
                default          => $this->inString($source, $i),
            };
        }
    }

    /**
     * What an output here would sit inside: 'string', 'template literal', 'regular expression', or null.
     *
     * @return 'string'|'template literal'|'regular expression'|null
     */
    public function enclosure(): ?string
    {
        return match ($this->state) {
            '"', "'"         => 'string',
            '`'              => 'template literal',
            'regex', 'class' => 'regular expression',
            'slash'          => $this->regexMayStart() ? 'regular expression' : null,
            default          => null,
        };
    }

    /**
     * What the reading of the source that follows depends on: equal for two scanners that read it alike.
     *
     * @return list<mixed>
     */
    public function place(): array
    {
        return [$this->state, $this->substitutions, $this->escaped, $this->lineStart, $this->lastToken()];
    }

    /** An output was written here; in code it is a complete value. */
    public function valueEmitted(): void
    {
        if ($this->state === 'slash') {
            $this->state = 'code';
        }

        if ($this->state === 'code') {
            $this->append(')');
        }
    }

    // ── States ───────────────────────────────────────────────────────────

    private function inCode(string $source, int $i): int
    {
        $space = $this->space($source, $i);

        if ($space !== 0) {
            return $i + $space;
        }

        $char = $source[$i];

        if ($char === '/' || $this->opensComment($source, $i)) {
            $this->state = $char === '/' ? 'slash' : 'line';

            return $i + 1;
        }

        $this->lineStart = false;

        if (in_array($char, ['"', "'", '`'], true)) {
            $this->state = $char;
        } elseif ($char === '}' && $this->closesSubstitution()) {
            $this->state = '`';
        } else {
            $this->countBrace($char);
            $this->append($char);
        }

        return $i + 1;
    }

    /** Length of the whitespace or line end at $i in code, or 0. */
    private function space(string $source, int $i): int
    {
        $lineEnd = self::lineEndAt($source, $i);

        if ($lineEnd === 0 && !ctype_space($source[$i])) {
            return 0;
        }

        $this->lineStart = $this->lineStart || $lineEnd > 0;
        $this->append(' ');

        return max(1, $lineEnd);
    }

    /** After `/` in code: a comment, a regular expression or a division. */
    private function afterSlash(string $source, int $i): int
    {
        $char = $source[$i];

        if ($char === '/' || $char === '*') {
            $this->state = $char === '/' ? 'line' : 'block';

            return $i + 1;
        }

        $this->state     = $this->regexMayStart() ? 'regex' : 'code';
        $this->lineStart = false;

        if ($this->state === 'code') {
            $this->append('/');
        }

        return $i;
    }

    /** Quoted string; `$this->state` holds its quote. */
    private function inString(string $source, int $i): int
    {
        $char = $source[$i];

        if ($this->escaped) {
            $this->escaped = false;

            return $i + ($char === "\r" && substr_compare($source, "\r\n", $i, 2) === 0 ? 2 : 1);
        }

        if ($char === '\\') {
            $this->escaped = true;
        } elseif ($char === $this->state || $char === "\n" || $char === "\r") {
            $this->close();
        }

        return $i + 1;
    }

    private function inTemplate(string $source, int $i): int
    {
        $char = $source[$i];

        if ($this->escaped) {
            $this->escaped = false;

            return $i + 1;
        }

        if ($char === '$' && substr_compare($source, '${', $i, 2) === 0) {
            $this->substitutions[] = 0;
            $this->state           = 'code';
            $this->append('{');

            return $i + 2;
        }

        if ($char === '\\') {
            $this->escaped = true;
        } elseif ($char === '`') {
            $this->close();
        }

        return $i + 1;
    }

    private function inLineComment(string $source, int $i): int
    {
        $lineEnd = self::lineEndAt($source, $i);

        if ($lineEnd === 0) {
            return $i + 1;
        }

        $this->state     = 'code';
        $this->lineStart = true;
        $this->append(' ');

        return $i + $lineEnd;
    }

    private function inBlockComment(string $source, int $i): int
    {
        if (substr_compare($source, '*/', $i, 2) === 0) {
            $this->state = 'code';
            $this->append(' ');

            return $i + 2;
        }

        $lineEnd         = self::lineEndAt($source, $i);
        $this->lineStart = $this->lineStart || $lineEnd > 0;

        return $i + max(1, $lineEnd);
    }

    /** Regular expression body (`regex`) or character class (`class`). */
    private function inRegex(string $source, int $i): int
    {
        $char    = $source[$i];
        $lineEnd = self::lineEndAt($source, $i);

        if ($lineEnd > 0) {
            $this->close();
            $this->lineStart = true;

            return $i + $lineEnd;
        }

        if ($this->escaped) {
            $this->escaped = false;
        } elseif ($char === '\\') {
            $this->escaped = true;
        } elseif ($char === '[' || $char === ']') {
            $this->state = $char === '[' ? 'class' : 'regex';
        } elseif ($char === '/' && $this->state === 'regex') {
            $this->close();
        }

        return $i + 1;
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** `<!--` anywhere, or `-->` with only whitespace and comments before it on its line (ECMA-262 Annex B). */
    private function opensComment(string $source, int $i): bool
    {
        return substr_compare($source, '<!--', $i, 4) === 0
            || ($this->lineStart && substr_compare($source, '-->', $i, 3) === 0);
    }

    /** A string, template literal or regular expression ended: a value precedes what follows. */
    private function close(): void
    {
        $this->state   = 'code';
        $this->escaped = false;
        $this->append(')');
    }

    private function countBrace(string $char): void
    {
        if ($char === '{' && $this->substitutions !== []) {
            $this->substitutions[] = array_pop($this->substitutions) + 1;
        }
    }

    /** Whether this `}` ends the innermost `${` substitution. */
    private function closesSubstitution(): bool
    {
        $braces = array_pop($this->substitutions);

        if ($braces > 0) {
            $this->substitutions[] = $braces - 1;
        }

        return $braces === 0;
    }

    private function append(string $char): void
    {
        if ($char !== ' ' || !str_ends_with($this->tail, ' ')) {
            $this->tail = substr($this->tail . $char, -self::TAIL);
        }
    }

    /** The part of the tail that regexMayStart() can look at, now or after more characters. */
    private function lastToken(): string
    {
        if (preg_match('/([\w$.\x80-\xff]++) ?\z/', $this->tail, $m) !== 1) {
            return preg_match('/(?:[+]++|-++|.)? ?\z/s', $this->tail, $m) === 1 ? $m[0] : $this->tail;
        }

        $mayBeKeyword = array_any(self::REGEX_KEYWORDS, static fn(string $keyword): bool => str_starts_with($keyword, $m[1]));

        // Every other word or number reads alike, except for a digit at its end: the point after one is part of a number.
        return $mayBeKeyword ? $m[0] : (string) preg_replace(['/\A.*?(\d?\.? ?)\z/s', '/\d/'], ['x$1', '0'], $m[0]);
    }

    /** Whether a `/` here starts a regular expression rather than a division (Go html/template, nextJSCtx). */
    private function regexMayStart(): bool
    {
        $tail = rtrim($this->tail);

        if ($tail === '') {
            return true;
        }

        $last = $tail[-1];

        if ($last === '+' || $last === '-') {
            return strspn(strrev($tail), $last) % 2 === 1;
        }

        if ($last === '.') {
            return strlen($tail) === 1 || !ctype_digit($tail[-2]);
        }

        if (str_contains(self::REGEX_PRECEDERS, $last)) {
            return true;
        }

        // A keyword, not the end of a longer identifier ($ and non-ASCII letters included) or a property name.
        return preg_match('/(?<![\w$\x80-\xff.])(?:' . implode('|', self::REGEX_KEYWORDS) . ')\z/', $tail) === 1;
    }

    /** Length of the line terminator at $i (LF, CR, U+2028, U+2029), or 0. */
    private static function lineEndAt(string $source, int $i): int
    {
        if ($source[$i] === "\n" || $source[$i] === "\r") {
            return 1;
        }

        return in_array(substr($source, $i, 3), ["\u{2028}", "\u{2029}"], true) ? 3 : 0;
    }
}
