<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * Finds the tags with the name of an element, and tells which of them have
 * content after them.
 *
 * A closing tag may hold what an opening tag holds: a browser ignores it. A tag
 * whose name goes on behind template syntax is unclear when the element may be
 * meant, as in `<d{# a #}iv>` or `<div{% if a %}class="b"{% endif %}>`, and when
 * it may be one that holds only text: what stands in it would count as tags.
 *
 * Two readings exist for a tag that ends in `/>` right after an output in a
 * value without quotes. For a browser the `/` is a part of the value, as in
 * `<a href=/u/{{ id }}/>name</a>`. The author of `<circle cx={{ x }}/>` meant
 * an element without content. The closing tags tell them apart: such a tag has
 * content when more of them follow than the elements around it need.
 *
 * Preconditions: names come in any letter case; the markup is an outline that
 * TagOutline drew from the source that is given with it, or what it draws from.
 *
 * Thread-safety: shares nothing between calls.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     ElementTags::after(offset: 1, element: 'p', markup: '<p>a</p>'); // ['nestedClose', 4, '</p>']
 *
 * ARFA 1.3 P1: Immutable State Transformation — source in, offsets out.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): the tags of one element; the tokens are TemplateLexer's.
 *
 * References: ADR-006; ADR-014.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#attribute-value-(unquoted)-state
 *
 * @internal
 */
final class ElementTags
{
    private function __construct() {}

    /**
     * The next tag of an element, or the next that may be one.
     *
     * @return array{0: 'nestedOpen'|'nestedClose'|'unclear'|null, 1: int, 2: string} its kind, its offset, and the start of
     *                                                                                 an opening tag or the whole closing tag
     */
    public static function after(int $offset, string $element, string $markup): array
    {
        $syntax  = '\0*+';
        $name    = $syntax . implode($syntax, array_map(static fn(string $byte): string => preg_quote($byte, '/'), str_split($element)));
        $pattern = "/<\\/{$name}(?:[\\s\\/][^<>]*+)?+>|<{$name}(?=[\\s>\\/])|<\\/?+{$name}\\0|<\\0++(?=[\\s>\\/])/i";

        if (preg_match($pattern, $markup, $m, PREG_OFFSET_CAPTURE, $offset) !== 1) {
            return [null, PHP_INT_MAX, ''];
        }

        [$tag, $start] = $m[0];

        return match (true) {
            str_contains($tag, TagOutline::UNCLEAR) => ['unclear', $start, $tag],
            $tag[1] === '/'                         => ['nestedClose', $start, $tag],
            default                                 => ['nestedOpen', $start, $tag],
        };
    }

    /**
     * Of the tags that may close themselves (Tag::mayCloseItself()), those that have content. A closing tag that is left
     * over belongs to a tag with a directive, or to one inside its element, before any other.
     *
     * @param string $markup the source, or its outline
     *
     * @return array<int, true> by the offset of the tag
     */
    public static function withContent(string $element, string $markup, string $source): array
    {
        $tags    = self::all(element: $element, markup: $markup, source: $source);
        $closers = self::closersAfter($tags);
        $content = [];
        $depth   = 0;
        $around  = PHP_INT_MAX; // the depth around the outermost open element with a directive

        foreach ($tags as $offset => $tag) {
            $step   = self::stepOf($tag);
            $around = $depth > $around ? $around : PHP_INT_MAX;

            if ($step === null && $closers[$offset] > $depth && ($tag->hasDirective() || $depth > $around)) {
                $content[$offset] = true;
                $step             = 1;
            }

            $around = $step === 1 && $tag->hasDirective() ? min($around, $depth) : $around;
            $depth  = max(0, $depth + ($step ?? 0));
        }

        return $content;
    }

    /** @return array<int, Tag> the tags of an element by offset */
    private static function all(string $element, string $markup, string $source): array
    {
        $reader          = new TagReader($source);
        $tags            = [];
        [$kind, $offset] = self::after(offset: 0, element: $element, markup: $markup);

        while ($kind !== null) {
            if ($kind !== 'unclear') {
                $tags[$offset] = $reader->tagAt($offset);
            }

            [$kind, $offset] = self::after(offset: $offset + 1, element: $element, markup: $markup);
        }

        return $tags;
    }

    /** How a tag changes the depth; null for one of which only the tags after it tell. */
    private static function stepOf(Tag $tag): ?int
    {
        return match (true) {
            $tag->closing                            => -1,
            $tag->mayCloseItself()                   => null,
            $tag->selfClosing, $tag->endedBy === '<' => 0,
            default                                  => 1,
        };
    }

    /**
     * @param array<int, Tag> $tags
     *
     * @return array<int, int> by offset, how many of the closing tags after each tag close no element that starts after it
     */
    private static function closersAfter(array $tags): array
    {
        $closers = [];
        $count   = 0;

        foreach (array_reverse($tags, true) as $offset => $tag) {
            $closers[$offset] = $count;
            $count            = max(0, $count - (self::stepOf($tag) ?? 0));
        }

        return $closers;
    }
}
