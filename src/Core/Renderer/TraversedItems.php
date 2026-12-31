<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

/**
 * The items of a generator or another iterator, all of them and in order.
 *
 * An array has one item for each key, and a key is an integer or a string. An iterator may
 * give a key twice, as `yield from` does with two lists, or give an object as key. Copied
 * into an array, such an iterator loses items or fails. A loop therefore reads this object,
 * which gives every item with the key that came with it, and a filter gets asArray().
 *
 * Preconditions: the source can still be read; a generator that was read before throws here,
 * as PHP does.
 *
 * Thread-safety: keeps the position of the loop that reads it; one reader at a time.
 *
 * Side effects: of() reads the source to its end, once.
 *
 * Example:
 *
 *     $items = TraversedItems::of($generator); // yields 0 => 'a', 0 => 'b'
 *     count($items);                           // 2
 *     $items->asArray();                       // ['a', 'b']
 *
 * ARFA 1.3 P1: Immutable State Transformation — keys and items are copied once and never change.
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): loops and filters read an iterator the same way.
 *
 * References: SPEC-001 §4.3.
 *
 * @see https://www.php.net/manual/en/language.generators.syntax.php
 *
 * @template TKey
 * @template TItem
 *
 * @implements \Iterator<TKey, TItem>
 *
 * @internal used by compiled loops and by CoreExtension
 */
final class TraversedItems implements \Countable, \Iterator
{
    private int $position = 0;

    /**
     * @param list<TKey>  $keys  the key of each item
     * @param list<TItem> $items
     */
    private function __construct(
        private readonly array $keys,
        private readonly array $items,
    ) {}

    /**
     * @template TSourceKey
     * @template TSourceItem
     *
     * @param \Traversable<TSourceKey, TSourceItem> $source
     *
     * @return self<TSourceKey, TSourceItem>
     */
    public static function of(\Traversable $source): self
    {
        $keys  = [];
        $items = [];

        foreach ($source as $key => $item) {
            $keys[]  = $key;
            $items[] = $item;
        }

        return new self($keys, $items);
    }

    /** @return array<TItem> the items under their keys; a list when an array cannot hold every item under its key */
    public function asArray(): array
    {
        $names = array_filter($this->keys, static fn(mixed $key): bool => is_int($key) || is_string($key));

        if (count($names) !== count($this->items)) {
            return $this->items;
        }

        $keyed = array_combine($names, $this->items);

        return count($keyed) === count($this->items) ? $keyed : $this->items;
    }

    #[\Override]
    public function count(): int
    {
        return count($this->items);
    }

    /** @return TItem|null */
    #[\Override]
    public function current(): mixed
    {
        return $this->items[$this->position] ?? null;
    }

    /** @return TKey|null */
    #[\Override]
    public function key(): mixed
    {
        return $this->keys[$this->position] ?? null;
    }

    #[\Override]
    public function next(): void
    {
        ++$this->position;
    }

    #[\Override]
    public function rewind(): void
    {
        $this->position = 0;
    }

    #[\Override]
    public function valid(): bool
    {
        return $this->position < count($this->items);
    }
}
