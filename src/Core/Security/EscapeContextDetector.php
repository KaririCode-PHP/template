<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

use KaririCode\Template\Enum\HtmlContext;

/**
 * Tracks the HTML context of the template stream at compile time (ADR-005).
 *
 * HtmlCodeGenerator feeds every literal text fragment through process() and
 * asks for the context before emitting an output expression. HtmlTokenizer
 * reads the fragments as a browser reads the page.
 *
 * URL attributes (href, src, action, …) report HtmlContext::Url (or
 * UrlUnquoted) only while the output is at the start of the attribute value
 * — the position where a `javascript:` scheme could be injected; later
 * segments of the same value are plain attribute text (same rule as Latte's
 * checkUrl).
 *
 * `<script>` bodies (unless their type names a data block) and `on*` values,
 * with character references decoded, also go through a JavaScriptScanner:
 * javaScriptEnclosure() reports an output that would sit inside a JavaScript
 * string, template literal or regular expression. The value of `srcdoc` is
 * read as a document of its own: isUnsafeInSrcDoc() reports an output that
 * would stand in it neither in a text nor in a quoted value.
 *
 * Where the render writes one of several parts (the branches of a condition), a clone
 * of the detector reads each part from the same place, and afterOneOf() joins them. From
 * there on the detector follows every way that a render may take: an output gets the
 * escaping that is safe at the place where each of them comes. Ways that come to the
 * same place are one again. A value without quotes that an output may have left empty
 * makes two ways as well, unless the compiled code writes `""` for it (completeValue()).
 *
 * An output may also write a name. Right after `<` that is the name of an element, and
 * between two attributes the name of one: what follows is read as in any other tag.
 *
 * Preconditions: literal text is fed in the order it is written, and markValueEmitted() is
 * called after each output.
 *
 * Thread-safety: mutable; one instance per template being compiled.
 *
 * Side effects: mutates only its own state.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Security\EscapeContextDetector;
 * use KaririCode\Template\Enum\HtmlContext;
 *
 * $detector = new EscapeContextDetector();
 * $detector->process('<a href="');
 * assert($detector->currentContext() === HtmlContext::Url);
 *
 * $detector->process('/orders"><script>let id = "');
 *
 * assert($detector->currentContext() === HtmlContext::Script);
 * assert($detector->javaScriptEnclosure() === 'string');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — HTML encoding decisions confined to the HTML adapter.
 *
 * Spec V4.3.3 §28 #14 (Type Safety over Runtime Checks): contexts are resolved at compile time, not per render.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
 *
 * @api
 */
final class EscapeContextDetector
{
    /** More places than the conditions of a page leave open; it keeps the time to compile a hostile template short. */
    private const int MOST_WAYS = 64;

    /** @var non-empty-list<HtmlReading> one for each way that ends at a place of its own */
    private array $ways;

    private bool $isXml = false;

    /** Whether the conditions leave a way to this place; without one, the ways before them are read on. */
    private bool $isPossible = true;

    /** Where the last text completed the prefix `t:` at the start of an attribute name. */
    private ?int $directive = null;

    public function __construct()
    {
        $this->ways = [new HtmlReading()];
    }

    /** For a format without scripts, styles and other elements whose text HTML reads in a way of its own. */
    public static function forXml(): self
    {
        $detector        = new self();
        $detector->isXml = true;
        $detector->reset();

        return $detector;
    }

    public function __clone()
    {
        $this->ways = array_map(static fn(HtmlReading $way): HtmlReading => clone $way, $this->ways);
    }

    /** The context whose escaping is safe here; Style, whose escaping keeps only letters and digits, where commonContext() is null. */
    public function currentContext(): HtmlContext
    {
        return $this->commonContext() ?? HtmlContext::Style;
    }

    /**
     * The context whose escaping is safe at every place where the render may be: $preferred when it is one of them
     * and safe at all, or else that of text or of an attribute, where a value reads the same, or else that of a place
     * which a capture leaves open. Null when none is safe.
     */
    public function commonContext(?HtmlContext $preferred = null): ?HtmlContext
    {
        $places = $this->places();

        if (count($places) === 1) {
            return $places[0];
        }

        $contexts = [HtmlContext::Text, HtmlContext::Attribute, HtmlContext::AttrUnquoted, HtmlContext::Url, HtmlContext::UrlUnquoted];

        foreach ($this->ways as $way) {
            if ($way->isCaptured) {
                $contexts[] = $way->markup->context();
            }
        }

        foreach (in_array($preferred, $places, true) ? [$preferred, ...$contexts] : $contexts as $context) {
            if (EscaperService::isSafeAt($context, ...$places)) {
                return $context;
            }
        }

        return null;
    }

    /** Whether every way comes to the same place, as after conditions that change nothing in the markup. */
    public function isOnePlace(): bool
    {
        return count($this->ways) === 1;
    }

    /** Whether the ways have come to more places than a page has a reason for. */
    public function hasTooManyPlaces(): bool
    {
        return count($this->ways) > self::MOST_WAYS;
    }

    /** Whether an output here is at the start of a URL value: null when only the render can tell, false outside URLs. */
    public function urlStart(): ?bool
    {
        if (count($this->ways) === 1) {
            return $this->ways[0]->markup->urlStart() === true;
        }

        $starts  = $this->urlStarts();
        $isStart = in_array(true, $starts, true);

        return $isStart && in_array(false, $starts, true) ? null : $isStart;
    }

    /** Whether a URL is being written here on some way. */
    public function isInUrl(): bool
    {
        return array_any($this->ways, static fn(HtmlReading $way): bool => $way->markup->urlStart() !== null);
    }

    /** Whether a list of URLs is being written here on some way, as in the `values` of an SVG animation. */
    public function isInUrlList(): bool
    {
        return array_any($this->ways, static fn(HtmlReading $way): bool => $way->markup->isInUrlList());
    }

    /**
     * Whether an output here would stand in the document of a `srcdoc` attribute where the escaping of text is not
     * enough, such as a script, a URL, a value without quotes or a comment.
     */
    public function isUnsafeInSrcDoc(): bool
    {
        return array_any($this->ways, static function (HtmlReading $way): bool {
            $document = $way->markup->document();

            return $document !== null && $document->placeOfText() === null;
        });
    }

    /**
     * What stands open here of a character reference that an output could complete to more than a part of its value.
     * `&` when it is only that on every way, so that `&amp;` can be written for it; null when it is more; empty when
     * nothing matters.
     */
    public function openReference(): ?string
    {
        if (!array_any($this->ways, static fn(HtmlReading $way): bool => $way->mayReadReference())) {
            return '';
        }

        $isAmpersand = array_all($this->ways, static fn(HtmlReading $way): bool => $way->openReference() === '&' && $way->markup->document()?->mayReadReference() !== true);

        return $isAmpersand ? '&' : null;
    }

    /** Whether an output here would stand in the value of an attribute in such a document. Markup that is safe as text could end the value. */
    public function isValueInSrcDoc(): bool
    {
        return array_any($this->ways, static fn(HtmlReading $way): bool => $way->markup->document()?->placeOfText() === HtmlContext::Attribute);
    }

    /**
     * The offset, in the last text read, of the colon of an attribute whose name starts with `t:` in any
     * letter case; null when there is none. HTML has no such attribute: it is a directive that nobody applied.
     */
    public function directiveAt(): ?int
    {
        return $this->directive;
    }

    /**
     * Whether a value without quotes starts here on every way. Then the compiled code is to note how much was
     * written so far: from that it sees later whether the value is missing.
     */
    public function noteValueStart(): bool
    {
        foreach ($this->ways as $way) {
            if (!$way->markup->isValueExpected()) {
                return false;
            }
        }

        foreach ($this->ways as $way) {
            $way->isStartNoted = true;
        }

        return true;
    }

    /** What the compiled code has noted is of no use from here on, as in a buffer of its own. */
    public function forgetValueStart(): void
    {
        foreach ($this->ways as $way) {
            $way->isStartNoted = false;
        }
    }

    /** What stands here, such as a condition, may write nothing, also where a value is expected. */
    public function allowNoValue(): void
    {
        foreach ($this->ways as $way) {
            $way->allowNoValue();
        }
    }

    /** Whether an output or a condition may have written nothing where a value is expected, and the compiled code can tell. */
    public function mayLackValue(): bool
    {
        foreach ($this->ways as $way) {
            if ($way->isStartNoted && $way->markup->isValueOptional()) {
                return true;
            }
        }

        return false;
    }

    /** Whether a space here separates two parts of a tag on some way: without it they would be one. */
    public function needsSpace(): bool
    {
        return array_any($this->ways, static fn(HtmlReading $way): bool => $way->markup->endsAtSpace());
    }

    /** The compiled code writes `""` here if the value is missing. If it is not, what follows without a space belongs to it. */
    public function completeValue(): void
    {
        foreach ($this->ways as $way) {
            if ($way->isStartNoted && $way->markup->isValueOptional()) {
                $with = clone $way;
                $with->goOnInValue();
                $this->ways[] = $with;
            }

            if ($way->isStartNoted) {
                $way->completeValue('""');
            }
        }

        $this->ways = self::distinct($this->ways);
    }

    /** From here on $start holds, where a URL is being written: null when only the render can tell. */
    public function assumeUrlStart(?bool $start): void
    {
        $ways = [];

        foreach ($this->ways as $way) {
            foreach ($start === null ? [true, false] : [$start] as $isStart) {
                $next = clone $way;
                $next->assumeUrlStart($isStart);
                $ways[] = $next;
            }
        }

        $this->ways = self::distinct($ways);
    }

    /**
     * From here on each condition has the value given for it: a way for which it had the other value ends here.
     *
     * @param array<array-key, bool> $conditions
     */
    public function assume(array $conditions): void
    {
        if ($conditions === []) {
            return;
        }

        $possible = [];

        foreach ($this->ways as $way) {
            if (array_diff_assoc(array_intersect_key($way->conditions, $conditions), $conditions) === []) {
                $way->conditions = $conditions + $way->conditions;
                $possible[]      = $way;
            }
        }

        $this->isPossible = $this->isPossible && $possible !== [];
        $this->ways       = $possible === [] ? $this->ways : $possible;
    }

    /** What was known of the conditions that contain $part no longer holds. */
    public function forget(string $part): void
    {
        foreach ($this->ways as $way) {
            $way->conditions = array_filter($way->conditions, static fn(int|string $condition): bool => !str_contains((string) $condition, $part), ARRAY_FILTER_USE_KEY);
        }
    }

    /** Behind the opening tag of an element that a directive shows, hides or repeats. */
    public function startElement(string $name): void
    {
        foreach ($this->ways as $way) {
            $way->startElement($name);
        }
    }

    /**
     * Before the closing tag of the element that started last: whether a browser takes that tag for its end. It does not
     * where the content leaves open a tag, a comment, a script, a value or an element, or closes one that it has not opened.
     */
    public function endElement(): bool
    {
        $ends = true;

        foreach ($this->ways as $way) {
            $ends = ($way->endElement() || $way->isCaptured) && $ends;
        }

        return $ends;
    }

    /**
     * The detector after parts of which the render writes one: it goes on from the end of each.
     *
     * @param non-empty-list<self> $ends the detector after each part; the one before them where none may be written.
     *                                   They are used up: the next one takes their readings
     *
     * @return self|null null when they end at more places than a page has a reason for
     */
    public static function afterOneOf(array $ends): ?self
    {
        $possible = array_values(array_filter($ends, static fn(self $end): bool => $end->isPossible));
        $possible = $possible === [] ? $ends : $possible;
        $next     = $possible[0];

        $next->ways = self::distinct(array_merge(...array_map(static fn(self $end): array => $end->ways, $possible)), areAllTaken: true);

        return $next->hasTooManyPlaces() ? null : $next;
    }

    /**
     * After a capture, whose content ends at $end. The content is not written here, but an output such as `{!! … !!}`
     * may write it next: what it leaves open, such as a script or a quote, may be open from here on. So the detector
     * goes on from both places. An end counts as known only where a way is there under the same conditions, or fewer.
     *
     * @return bool false when that makes more places than a page has a reason for
     */
    public function mayGoOnFrom(self $end): bool
    {
        $here = clone $this;
        $here->forgetValueStart();
        $known = [];
        $ways  = array_filter($this->ways, static fn(HtmlReading $way): bool => !$way->isCaptured);

        foreach ($here->ways as $way) {
            if (!$way->isCaptured) {
                $known[$way->place()][] = $way->conditions;
            }
        }

        foreach ($end->ways as $way) {
            if (!array_any($known[$way->place()] ?? [], static fn(array $conditions): bool => array_diff_assoc($conditions, $way->conditions) === [])) {
                $way->isCaptured = true;
                $ways[]          = $way;
            }
        }

        $this->ways = $ways === [] ? $this->ways : self::distinct(array_values($ways));

        return !$this->hasTooManyPlaces();
    }

    /**
     * What an output here would sit inside, in JavaScript: 'string', 'template literal' or
     * 'regular expression'; null outside JavaScript or in code position.
     *
     * @return 'string'|'template literal'|'regular expression'|null
     */
    public function javaScriptEnclosure(): ?string
    {
        foreach ($this->ways as $way) {
            $enclosure = $way->markup->javaScriptEnclosure();

            if ($enclosure !== null) {
                return $enclosure;
            }
        }

        return null;
    }

    /**
     * An output expression was emitted. It may print nothing, so a following output with no
     * literal text between them still counts as the value start.
     */
    public function markValueEmitted(): void
    {
        foreach ($this->ways as $way) {
            $way->valueEmitted();
        }

        $this->ways = self::distinct($this->ways);
    }

    public function reset(): void
    {
        $this->ways       = [new HtmlReading($this->isXml)];
        $this->isPossible = true;
        $this->directive  = null;
    }

    public function process(string $text): void
    {
        if (strspn($text, " \t\n\r\f\"'") > 0) {
            $this->followMissingValues();
        } elseif (strspn($text, '-!>') > 0) {
            $this->followOpenComments($text);
        }

        if (str_contains($text, '<')) {
            $this->followMissingNames();
        }

        $starts          = count($this->ways) > 1 ? $this->urlStarts() : [];
        $this->directive = null;

        foreach ($this->ways as $way) {
            $colon = $way->read($text);
            $this->directive ??= $colon;
        }

        if ($starts !== [] && $this->urlStart() === null && $this->urlStarts() !== $starts) {
            // The render knows whether the start of the URL was written before this text, not what the text did on each way.
            $this->assumeUrlStart(true);
        }

        $this->ways = self::distinct($this->ways);
    }

    /**
     * Where a value may be missing and nobody can tell, there are two ways: with it, and without. They differ when a
     * space or a quote follows: a browser takes what comes after the one for the value, and the other begins it.
     */
    private function followMissingValues(): void
    {
        foreach ($this->ways as $way) {
            if ($way->markup->isValueOptional()) {
                $without = clone $way;
                $without->completeValue('');
                $this->ways[] = $without;
            }
        }
    }

    /**
     * Where `>` stands after an output in a comment, there are two ways: the output wrote the dashes before it, which
     * ends the comment, or it did not, and the comment goes on.
     */
    private function followOpenComments(string $text): void
    {
        foreach ($this->ways as $way) {
            if ($way->mayEndComment($text)) {
                $open = clone $way;
                $open->goOnInComment();
                $this->ways[] = $open;
            }
        }
    }

    /**
     * Where an output after `<` wrote no name but a number, as in `a <{{ b }}`, no tag was opened. What an output gets in a
     * tag is safe in text too, but the next `<` opens another one there: from it on there are two ways.
     */
    private function followMissingNames(): void
    {
        foreach ($this->ways as $way) {
            if ($way->markup->isTagOfOutput()) {
                $text = clone $way;
                $text->goOnInText();
                $this->ways[] = $text;
            }
        }
    }

    /**
     * The contexts at the ends of the ways, each of them once. A comment does not count beside another place:
     * nobody reads it, and every escaping is safe in it.
     *
     * @return non-empty-list<HtmlContext>
     */
    private function places(): array
    {
        if (count($this->ways) === 1) {
            return [$this->ways[0]->markup->context()];
        }

        $shown  = array_filter($this->ways, static fn(HtmlReading $way): bool => $way->markup->context() !== HtmlContext::HtmlComment);
        $isText = array_all($shown, static fn(HtmlReading $way): bool => $way->markup->context() === HtmlContext::Text);
        $places = [];

        foreach ($shown as $way) {
            // An output that writes the names of a tag gets the escaping of text. Where it may be a value instead, it must stay one word.
            $place                = !$isText && $way->markup->isInTag() ? HtmlContext::AttrUnquoted : $way->markup->context();
            $places[$place->name] = $place;
        }

        return $places === [] ? [HtmlContext::HtmlComment] : array_values($places);
    }

    /** @return list<bool|null> for each way, whether an output here is at the start of the URL being written; null outside a URL */
    private function urlStarts(): array
    {
        return array_map(static fn(HtmlReading $way): ?bool => $way->markup->urlStart(), $this->ways);
    }

    /**
     * @param non-empty-list<HtmlReading> $ways
     * @param bool                        $areAllTaken whether there is a render for each way; otherwise one may be there only because
     *                                                 nobody can tell what an output wrote
     *
     * @return non-empty-list<HtmlReading> one for those that have come to the same place, with the conditions that
     *                                     were the same for them
     */
    private static function distinct(array $ways, bool $areAllTaken = false): array
    {
        if (count($ways) === 1) {
            return $ways;
        }

        $distinct = [];

        foreach ($ways as $way) {
            $same = $distinct[$way->place()] ??= $way;

            if ($same !== $way) {
                $same->join($way, $areAllTaken);
            }
        }

        return array_values($distinct);
    }
}
