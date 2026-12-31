<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

/**
 * Tells whether a closing tag ends an element where a browser ends it.
 *
 * The lexer looks for the end of an element with a directive in the source of
 * one template. Here the tags count that the page gets, those of a partial, a
 * block or a verbatim part too. A closing tag is the end when a browser reads
 * tags there as it does right behind the opening tag, and when what started in
 * between has ended, and nothing else has. That goes for the elements with the
 * name of this one, and for those with the name of an element with a directive
 * around it.
 *
 * A tag that ends in `/>` opens nothing here: its author means an element
 * without content, although HTML ignores the slash. After a condition or a
 * loop, more or fewer of them may be open: their number lies between two
 * bounds. It counts as 0 when it can be 0.
 *
 * Preconditions: start() and end() come in pairs, the element that started last first.
 *
 * Thread-safety: mutable; one instance for each HtmlTokenizer.
 *
 * Side effects: mutates only its own state.
 *
 * Example:
 *
 *     $elements = new OpenElements();
 *     $elements->start(name: 'div', cover: '');
 *     $elements->read(name: 'div', closing: false, empty: false);
 *     $elements->end(''); // false: the closing tag here is that of the other <div>
 *
 * ARFA 1.3 P4: Protocol Agnosticism — the syntax of HTML stays inside the HTML adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): counts tags; where a tag stands is HtmlTokenizer's.
 *
 * References: ADR-006; ADR-014.
 *
 * @see https://html.spec.whatwg.org/multipage/syntax.html#optional-tags
 *
 * @internal
 */
final class OpenElements
{
    /**
     * The elements whose end is looked for, the innermost last: what a tag was a part of where each of them starts, and by
     * name how many elements that started in it are open: the fewest, the most, and the least that the most has been. Below 0
     * a tag has closed the element itself. Null for an element of which nobody can tell.
     *
     * @var list<array{covers: array<string, true>, counts: array<string, array{int, int, int}>}|null>
     */
    private array $around = [];

    /** @param string $cover what HtmlTokenizer::cover() is behind the opening tag */
    public function start(string $name, string $cover): void
    {
        $last  = $this->around[array_key_last($this->around) ?? 0] ?? null;
        $names = $last === null ? [] : array_keys($last['counts']);

        $this->around[] = ['covers' => [$cover => true], 'counts' => array_fill_keys([...$names, $name], [0, 0, 0])];
    }

    /**
     * @param string $cover what HtmlTokenizer::cover() is before the closing tag
     *
     * @return bool whether that tag ends the element that started last, also when nobody can tell
     */
    public function end(string $cover): bool
    {
        $element = array_pop($this->around);

        if ($element === null) {
            return true;
        }

        $isEnd = isset($element['covers'][$cover]);

        foreach ($element['counts'] as $name => $count) {
            $isEnd = $isEnd && $count[0] <= 0 && $count[2] >= 0;
            $this->add($name, $count);
        }

        return $isEnd;
    }

    /** @param bool|null $empty whether the tag says that its element has no content; null when its `/` may be a part of a value */
    public function read(string $name, bool $closing, ?bool $empty): void
    {
        match (true) {
            $closing         => $this->add($name, [-1, -1, -1]),
            $empty === null  => $this->add($name, [0, 1, 0]),
            $empty === false => $this->add($name, [1, 1, 0]),
            default          => null,
        };
    }

    /** What follows is no tag in a page but may be one in a drawing in it, or the other way round. */
    public function giveUp(): void
    {
        $this->around = array_fill(start_index: 0, count: count($this->around), value: null);
    }

    /**
     * Two ways lead here, and $other holds what is open on the second one.
     *
     * @param bool $areBothTaken whether there is a render for each way: a tag that closes an element on one of them counts then
     */
    public function join(self $other, bool $areBothTaken): void
    {
        foreach ($this->around as $i => $element) {
            $this->around[$i] = self::joined(one: $element, other: $other->around[$i] ?? null, areBothTaken: $areBothTaken);
        }
    }

    /**
     * @param array{covers: array<string, true>, counts: array<string, array{int, int, int}>}|null $one
     * @param array{covers: array<string, true>, counts: array<string, array{int, int, int}>}|null $other
     *
     * @return array{covers: array<string, true>, counts: array<string, array{int, int, int}>}|null
     */
    private static function joined(?array $one, ?array $other, bool $areBothTaken): ?array
    {
        if ($one === $other || $one === null || $other === null) {
            return $other === null ? null : $one;
        }

        foreach ($other['counts'] as $name => $count) {
            $same                 = $one['counts'][$name] ?? $count;
            $least                = $areBothTaken ? min($same[2], $count[2]) : max($same[2], $count[2]);
            $one['counts'][$name] = [min($same[0], $count[0]), max($same[1], $count[1]), $least];
        }

        return ['covers' => $one['covers'] + $other['covers'], 'counts' => $one['counts']];
    }

    /** @param array{int, int, int} $more */
    private function add(string $name, array $more): void
    {
        if ($this->around === []) {
            return;
        }

        $element = array_pop($this->around);
        $count   = $element['counts'][$name] ?? null;

        if ($element !== null && $count !== null) {
            $element['counts'][$name] = [$count[0] + $more[0], $count[1] + $more[1], min($count[2], $count[1] + $more[2])];
        }

        $this->around[] = $element;
    }
}
