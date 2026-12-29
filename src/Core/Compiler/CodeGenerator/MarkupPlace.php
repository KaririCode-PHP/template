<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\Security\EscapeContextDetector;

/**
 * Where the markup stands while the generator writes a template part by part.
 *
 * Of the branches of a condition, or of a loop and its `else`, the render writes
 * one. So each is read from the place where the construct stands, and after it
 * the markup goes on from wherever one of them ended. The content of a capture is
 * read from there too, but it is not written there, so the markup goes on as if
 * it were not in the template. An output may write it next, so where it leaves the
 * markup at another place, the markup goes on from there as well.
 *
 * Preconditions: each method that opens or enters is followed by the one that
 * closes or leaves.
 *
 * Thread-safety: mutable; one instance per generator.
 *
 * Side effects: mutates only its own state.
 *
 * Example:
 *
 *     $place = new MarkupPlace(new EscapeContextDetector());
 *     $place->openAlternatives();
 *     $place->enterAlternative(['$a' => true]);
 *     $place->here->process('<a href="');
 *     $place->leaveAlternative();
 *     $place->closeAlternatives(['$a' => false]);
 *     $place->here->urlStart(); // true: some render is at the start of a URL
 *
 * ARFA 1.3 P4: Protocol Agnosticism — the generators for HTML and XML share it; the one for text needs none.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): the parts of a template; what each of them does to the
 * markup is EscapeContextDetector's.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://pkg.go.dev/html/template#hdr-Contexts
 *
 * @internal
 */
final class MarkupPlace
{
    /** The place of what is written next. */
    public private(set) EscapeContextDetector $here;

    /** @var list<array{before: EscapeContextDetector, ends: list<EscapeContextDetector>}> the constructs being compiled, innermost last */
    private array $alternatives = [];

    /** @var list<array{EscapeContextDetector, list<array{before: EscapeContextDetector, ends: list<EscapeContextDetector>}>}> the markup around each capture being compiled */
    private array $suspended = [];

    public function __construct(EscapeContextDetector $start)
    {
        $this->here = $start;
    }

    public function reset(): void
    {
        $this->here->reset();
        $this->alternatives = [];
        $this->suspended    = [];
    }

    /** Whether this is inside one of several parts. */
    public function isInAlternative(): bool
    {
        return $this->alternatives !== [];
    }

    /** The place where the construct stands whose part this is. */
    public function start(): EscapeContextDetector
    {
        return $this->alternatives[array_key_last($this->alternatives) ?? 0]['before'] ?? $this->here;
    }

    /** Nothing is written before the first part. */
    public function openAlternatives(): void
    {
        $this->alternatives[] = ['before' => $this->here, 'ends' => []];
    }

    /** @param array<array-key, bool> $conditions what is known of the conditions when the render writes the part */
    public function enterAlternative(array $conditions): void
    {
        $this->here = clone $this->start();
        $this->here->assume($conditions);
    }

    public function leaveAlternative(): void
    {
        $open = array_pop($this->alternatives) ?? ['before' => $this->here, 'ends' => []];

        $this->alternatives[] = ['before' => $open['before'], 'ends' => [...$open['ends'], $this->here]];
    }

    /**
     * @param array<array-key, bool>|null $unless what is known when the render writes none of the parts; null when it always writes one
     *
     * @return bool false when the parts end at too many places
     */
    public function closeAlternatives(?array $unless): bool
    {
        $closed = array_pop($this->alternatives) ?? ['before' => $this->here, 'ends' => []];
        $ends   = $closed['ends'];

        if ($unless !== null || $ends === []) {
            $closed['before']->assume($unless ?? []);
            $ends[] = $closed['before'];
        }

        $next       = EscapeContextDetector::afterOneOf($ends);
        $this->here = $next ?? $closed['before'];

        return $next !== null;
    }

    public function enterCapture(): void
    {
        $this->suspended[]  = [clone $this->here, $this->alternatives];
        $this->alternatives = [];
    }

    public function leaveCapture(): void
    {
        [$this->here, $this->alternatives] = array_pop($this->suspended) ?? [$this->here, []];
    }
}
