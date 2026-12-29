<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * A text of a template that parts were cut out of, and the line of the
 * template for each of its offsets.
 *
 * The attributes of a tag lose their directives, and the static `class` that
 * `t:class` merges with, before they are parsed. An error in the rest still
 * has to name the line that the author sees.
 *
 * Preconditions: offsets lie inside the text, and a cut starts before it ends.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $text = new SourceText("\n t:if=\"a\"\n id=\"b\"", [0 => 5]);
 *     $rest = $text->without(0, 10); // "\n id=\"b\""
 *     $rest->lineAt(0);              // 6
 *     $rest->lineAt(1);              // 7
 *
 * ARFA 1.3 P1: Immutable State Transformation — a cut gives a new text.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): compared by value, not identity.
 *
 * @see https://www.php.net/manual/en/function.substr-count.php
 *
 * @internal
 */
final readonly class SourceText
{
    /**
     * @param array<int, int> $lines the line of the template at each offset where a part of the text starts, in order
     */
    public function __construct(public string $text, public array $lines = [0 => 1]) {}

    /**
     * The line of the template at $offset, counted from an offset before it whose line is known.
     */
    public function lineAt(int $offset, int $from = 0, int $line = 1): int
    {
        foreach ($this->lines as $start => $startLine) {
            if ($start >= $from && $start <= $offset) {
                [$from, $line] = [$start, $startLine];
            }
        }

        return $line + substr_count($this->text, "\n", $from, $offset - $from);
    }

    /** The text without what stands from $start up to $end. */
    public function without(int $start, int $end): self
    {
        $lines = array_filter($this->lines, static fn(int $at): bool => $at <= $start, ARRAY_FILTER_USE_KEY);
        $line  = $this->lineAt($end);

        // A cut inside one line moves nothing.
        if ($line !== $this->lineAt($start)) {
            $lines[$start] = $line;
        }

        foreach ($this->lines as $at => $startLine) {
            if ($at > $end) {
                $lines[$at - $end + $start] = $startLine;
            }
        }

        return new self(substr_replace($this->text, '', $start, $end - $start), $lines);
    }
}
