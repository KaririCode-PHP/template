<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * One HTML tag of a template source, with its attributes.
 *
 * Preconditions: built by TagReader.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $tag = (new TagReader('<a href="/x" t:if="b">'))->tagAt(0);
 *     $tag->name;                // a
 *     $tag->attributes[1]->name; // t:if
 *
 * ARFA 1.3 P1: Immutable State Transformation — a reading that nobody changes.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): compared by value, not identity.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#tag-name-state
 *
 * @internal
 */
final readonly class Tag
{
    /**
     * @param string             $name       as written
     * @param int                $start      the offset of its `<`
     * @param int                $end        the offset after its `>`, or where the reading stopped
     * @param string             $endedBy    `>`; else `<` of another tag, `{` of a delimiter that never closes, or nothing at the end of the source
     * @param bool               $malformed  whether a quote or an equals sign stands where none belongs
     * @param list<TagAttribute> $attributes
     */
    public function __construct(
        public string $name,
        public int $start,
        public int $end,
        public string $endedBy,
        public bool $closing,
        public bool $selfClosing,
        public bool $malformed,
        public array $attributes,
    ) {}

    /** Whether its attributes are what its author meant: it ends, and each quote opens or closes a value. */
    public function isReadable(): bool
    {
        return $this->endedBy === '>' && !$this->malformed;
    }

    /** Whether an attribute of it has the name of a directive. */
    public function hasDirective(): bool
    {
        return array_any($this->attributes, static fn(TagAttribute $attribute): bool => strncasecmp($attribute->name, 't:', 2) === 0);
    }

    /**
     * Whether it ends as `x={{ a }}/>` does. For a browser the `/` is a part of the value without quotes; its author may
     * have meant that the element has no content. The `/` of `x=a/>` and of `x={{a}}/>` always belongs to the value.
     */
    public function mayCloseItself(): bool
    {
        $last = $this->attributes === [] ? null : $this->attributes[count($this->attributes) - 1];

        return $this->endedBy === '>' && $last !== null && !$last->quoted && $last->end === $this->end - 1
            && preg_match('/\s[^\s=]*\/\z/', (string) $last->value) === 1;
    }
}
