<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * Finds where the text of a `<script>` or a `<style>` ends: at its end tag,
 * whatever else stands in it.
 *
 * In a script, `<!--` escapes what follows up to `-->`: a `<script>` in there
 * takes the next `</script>` for itself.
 *
 * Preconditions: each text goes on where the one before it ended, and no text
 * ends inside `<!--`, `-->` or a tag.
 *
 * Thread-safety: mutable while reading; one instance per element.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new RawText('script'))->endIn('f("</div>")</script>'); // 11
 *
 * ARFA 1.3 P1: Immutable State Transformation — text in, an offset out.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): one reading for the lexer and for the escaping.
 *
 * References: ADR-005; ADR-006.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#script-data-escaped-state
 *
 * @internal
 */
final class RawText
{
    private const string NAME_END = '(?=[ \t\n\r\f\/>])';

    /** In a script: 1 after `<!--`, 2 after a `<script>` in there, otherwise 0. */
    public private(set) int $escaped = 0;

    /** @param 'script'|'style' $element */
    public function __construct(private readonly string $element) {}

    /** The offset of the end tag; null when the text does not hold it. */
    public function endIn(string $text, int $from = 0): ?int
    {
        while (preg_match($this->marks(), $text, $m, PREG_OFFSET_CAPTURE, $from) === 1) {
            [$mark, $at] = $m[0];
            $isEndTag    = str_starts_with($mark, '</');

            if ($isEndTag && $this->escaped < 2) {
                return $at;
            }

            $this->escaped = match (true) {
                $mark === '-->' => 0,
                $isEndTag       => 1,
                default         => $this->escaped + 1,
            };
            $from = $at + strlen($mark);
        }

        return null;
    }

    /** @return non-empty-string what ends the text of the element, or changes what ends it */
    private function marks(): string
    {
        $endTag = '<\/' . $this->element . self::NAME_END;

        return match (true) {
            $this->element !== 'script' => "/{$endTag}/i",
            $this->escaped === 0        => "/{$endTag}|<!(?=--)/i", // the dashes count for a `-->` too
            $this->escaped === 1        => "/{$endTag}|-->|<script" . self::NAME_END . '/i',
            default                     => "/{$endTag}|-->/i",
        };
    }
}
