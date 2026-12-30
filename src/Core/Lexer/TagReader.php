<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * Reads one tag of a template source as an HTML parser does.
 *
 * After the name come the attributes, separated by whitespace or `/`. A value
 * stands between quotes or goes on to the next whitespace or `>`. Template
 * delimiters are passed as a whole, so a quote or a `>` inside one ends
 * nothing. A `<` outside quotes stops the reading: there another tag starts.
 *
 * An HTML parser finds some tag in any text. Where a stray quote or equals
 * sign makes it probable that the author meant another one, the tag is marked
 * as malformed.
 *
 * Preconditions: tagAt() gets the offset of a `<` that a letter or a delimiter
 * follows, with or without a `/` between them.
 *
 * Thread-safety: mutable while reading; one instance per thread.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $tag = (new TagReader('<p title="{{ a|default(">") }}" t:if="b">'))->tagAt(0);
 *     $tag->attributes[1]->name; // t:if
 *
 * ARFA 1.3 P1: Immutable State Transformation — source in, an immutable Tag out.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): the syntax of a tag; what its attributes mean is DirectiveReader's.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#before-attribute-name-state
 *
 * @internal
 */
final class TagReader
{
    public const string SPACE = " \t\n\r\v\f";

    private const string SPACES = '[ \t\n\r\x0B\f]*+';

    /** A value of a plain tag, up to what may follow it. An output in it holds no quote and no brace. */
    private const string PLAIN_VALUE
        = '(?:"(?:[^"{]++|\{\{[^"\'{}]*+}})*+"|\'(?:[^\'{]++|\{\{[^"\'{}]*+}})*+\'|[^ \t\n\r\x0B\f><{"\']++)(?=[ \t\n\r\x0B\f\/>])';

    /** Most tags: no quote or equals sign where none belongs, and template syntax in quoted values only. */
    private const string PLAIN = '/\G<\/?[a-zA-Z][^ \t\n\r\x0B\f\/><{"\']*+(?:[ \t\n\r\x0B\f\/]++(?:[^ \t\n\r\x0B\f\/>=<{"\']++'
        . '(?:' . self::SPACES . '=' . self::SPACES . self::PLAIN_VALUE . ')?+)?+)*+>/';

    private readonly int $length;
    private int $cursor = 0;

    /** Whether a quote or an equals sign stood where none belongs. */
    private bool $malformed = false;

    /** Whether the reading reached a delimiter that never closes. */
    private bool $unclosed = false;

    public function __construct(private readonly string $source)
    {
        $this->length = strlen($source);
    }

    /**
     * The text of a plain tag, faster than reading its attributes; null for any other. A plain tag is
     * readable, ends at the `>` after its last attribute, and has quotes around values only.
     */
    public function plainTagAt(int $offset): ?string
    {
        return preg_match(self::PLAIN, $this->source, $m, 0, $offset) === 1 ? $m[0] : null;
    }

    /** The name of the tag at $offset as it is written, with the template syntax in it. */
    public function nameAt(int $offset): string
    {
        $start        = $offset + ($this->charAt($offset + 1) === '/' ? 2 : 1);
        $this->cursor = $start;
        $this->skipTo(self::SPACE . '/><');

        return substr($this->source, $start, $this->cursor - $start);
    }

    public function tagAt(int $offset): Tag
    {
        $closing         = $this->charAt($offset + 1) === '/';
        $start           = $offset + ($closing ? 2 : 1);
        $this->malformed = false;
        $this->unclosed  = false;

        $name       = $this->nameAt($offset);
        $attributes = $this->attributes();
        $endedBy    = $this->ending();
        $last       = $attributes === [] ? $start + strlen($name) : $attributes[count($attributes) - 1]->end;

        return new Tag(
            name: $name,
            start: $offset,
            end: $endedBy === '>' ? $this->cursor + 1 : $this->cursor,
            endedBy: $endedBy,
            closing: $closing,
            selfClosing: $endedBy === '>' && $last < $this->cursor && $this->charAt($this->cursor - 1) === '/',
            malformed: $this->malformed,
            attributes: $attributes,
        );
    }

    /**
     * The attributes from the cursor to the end of the tag, or of the source: a new reader
     * reads the inside of a tag from its first character.
     *
     * @return list<TagAttribute>
     */
    public function attributes(): array
    {
        $attributes = [];
        $start      = $this->skipSeparators();

        while (!in_array($this->charAt($this->cursor), ['>', '<', ''], true)) {
            $attributes[] = $this->attribute($start);
            $start        = $this->skipSeparators();
        }

        return $attributes;
    }

    private function attribute(int $start): TagAttribute
    {
        // A statement and a comment print nothing themselves, so the name starts after them.
        while (in_array(Delimiter::openerAt($this->source, $this->cursor), ['{%', '{#'], true)) {
            $this->skipDelimiter();
        }

        $at = $this->cursor;

        if ($this->charAt($at) === '=') {
            $this->malformed = true;
            ++$this->cursor;
        }

        $this->skipWord(self::SPACE . '/>=<');
        $name             = substr($this->source, $at, $this->cursor - $at);
        $equals           = $this->cursor + strspn($this->source, self::SPACE, $this->cursor);
        [$value, $quoted] = $this->charAt($equals) === '=' ? $this->value($equals + 1) : [null, false];

        return new TagAttribute(name: $name, value: $value, quoted: $quoted, start: $start, at: $at, end: $this->cursor);
    }

    /** @return array{string, bool} the value after an equals sign, and whether quotes surround it */
    private function value(int $from): array
    {
        $start        = $from + strspn($this->source, self::SPACE, $from);
        $quote        = $this->charAt($start);
        $this->cursor = $start;

        if ($quote !== '"' && $quote !== "'") {
            $this->skipWord(self::SPACE . '><');

            return [substr($this->source, $start, $this->cursor - $start), false];
        }

        ++$this->cursor;
        $this->skipTo($quote);
        $value        = substr($this->source, $start + 1, $this->cursor - $start - 1);
        $this->cursor = min($this->cursor + 1, $this->length);

        // Text right after a closing quote: the quotes are not where the author thinks.
        if ($this->cursor < $this->length && strspn($this->source, self::SPACE . '/><{', $this->cursor, 1) === 0) {
            $this->malformed = true;
        }

        return [$value, true];
    }

    /** Goes to the next of $stop outside delimiters, over quotes, which do not belong in a word. */
    private function skipWord(string $stop): void
    {
        $this->skipTo($stop . '"\'');

        while (in_array($this->charAt($this->cursor), ['"', "'"], true)) {
            $this->malformed = true;
            ++$this->cursor;
            $this->skipTo($stop . '"\'');
        }
    }

    /** Goes to the next of $stop outside delimiters, or to the end of the source. */
    private function skipTo(string $stop): void
    {
        $this->cursor += strcspn($this->source, $stop . '{', $this->cursor);

        while ($this->charAt($this->cursor) === '{') {
            $this->skipDelimiter();
            $this->cursor += strcspn($this->source, $stop . '{', $this->cursor);
        }
    }

    /** Passes the delimiter at the cursor, or the brace where none opens. */
    private function skipDelimiter(): void
    {
        $end = Delimiter::openerAt($this->source, $this->cursor) === null
            ? $this->cursor + 1
            : Delimiter::endAt($this->source, $this->cursor);

        $this->unclosed = $this->unclosed || $end === null;
        $this->cursor   = $end ?? $this->length;
    }

    /**
     * Passes what stands between two attributes.
     *
     * @return int where it started
     */
    private function skipSeparators(): int
    {
        $start         = $this->cursor;
        $this->cursor += strspn($this->source, self::SPACE . '/', $start);

        return $start;
    }

    /** What stopped the reading, as Tag::$endedBy names it. */
    private function ending(): string
    {
        return $this->unclosed ? '{' : $this->charAt($this->cursor);
    }

    private function charAt(int $offset): string
    {
        return $this->source[$offset] ?? '';
    }
}
