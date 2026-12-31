<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * One attribute of a Tag: its text and where it stands in the source.
 *
 * Preconditions: built by TagReader.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $attribute = (new TagReader('<a  t:if="b">'))->tagAt(0)->attributes[0];
 *     [$attribute->name, $attribute->value];                  // ['t:if', 'b']
 *     [$attribute->start, $attribute->at, $attribute->end];   // [2, 4, 12]
 *
 * ARFA 1.3 P1: Immutable State Transformation — a reading that nobody changes.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): compared by value, not identity.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#attribute-name-state
 *
 * @internal
 */
final readonly class TagAttribute
{
    /**
     * @param string      $name   as written, after any statement or comment that stands before it
     * @param string|null $value  as written between its quotes, null when it has none
     * @param bool        $quoted whether quotes surround the value
     * @param int         $start  the offset after the attribute or the name of the tag before it
     * @param int         $at     the offset of the first character of the name
     * @param int         $end    the offset after the attribute
     */
    public function __construct(
        public string $name,
        public ?string $value,
        public bool $quoted,
        public int $start,
        public int $at,
        public int $end,
    ) {}
}
