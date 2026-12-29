<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

use KaririCode\Template\Enum\HtmlContext;

/**
 * Tracks the HTML context of the template stream at compile time (ADR-005).
 *
 * HtmlCodeGenerator feeds every literal text fragment through process() and
 * asks currentContext() before emitting an output expression. HtmlTokenizer
 * reads the fragments as a browser reads the page.
 *
 * What the template writes nothing for, a comment or a statement, may stand
 * inside a mark such as `<!--` or `</script>`. So the end of a fragment is
 * read again together with the next one, unless an output stands between them.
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
 * string, template literal or regular expression.
 *
 * Where the render writes at most one of several parts (the branches of a condition), a
 * clone of the detector reads each part from the same place, and afterOneOf() says where
 * the markup goes on.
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
    /**
     * The end of a text that may be the start of a mark: `<`, `</scr`, `<!-`, `--`, `&#3`, and in a
     * script `*`, `$` or a carriage return. References in a handler can write marks too, hence `;`.
     */
    private const string UNFINISHED = '/(?:[-!;*$\r\/]|[<&][\/#]?[a-zA-Z0-9]*+)++\z/';

    /** Longer than every mark. */
    private const int LONGEST_MARK = 64;

    private HtmlTokenizer $markup;

    /** The reading before the unfinished end of the last text, and that end. */
    private HtmlTokenizer $known;
    private string $unfinished = '';

    private bool $isXml = false;

    /** Grows with every text and output, so that equal numbers mean that nothing was written between. */
    private int $written = 0;

    /** Where the last text completed the prefix `t:` at the start of an attribute name. */
    private ?int $directive = null;

    public function __construct()
    {
        $this->markup = new HtmlTokenizer();
        $this->known  = $this->markup;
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
        $known        = $this->known === $this->markup ? null : clone $this->known;
        $this->markup = clone $this->markup;
        $this->known  = $known ?? $this->markup;
    }

    public function currentContext(): HtmlContext
    {
        return $this->markup->context();
    }

    /** Whether an output here is at the start of a URL value: null when only the render can tell, false outside URLs. */
    public function urlStart(): ?bool
    {
        return $this->markup->urlStart();
    }

    /**
     * The offset, in the last text read, of the colon of an attribute whose name starts with `t:` in any
     * letter case; null when there is none. HTML has no such attribute: it is a directive that nobody applied.
     */
    public function directiveAt(): ?int
    {
        return $this->directive;
    }

    /** From here on $start holds: true, or null when only the render can tell. */
    public function assumeUrlStart(?bool $start): void
    {
        $this->markup->assumeUrlStart($start);
        $this->finish();
    }

    /**
     * Where the markup goes on after parts of which the render writes one. The parts of a balanced template
     * end at the same place; some may have written the start of the attribute value and others not, and then
     * urlStart() is null. Where they end at different places, an event handler or a URL counts before a plain
     * attribute, and among equals the last part that moved on from $before.
     *
     * @param non-empty-list<self> $ends the detector after each part; $before itself where none may be written
     */
    public static function afterOneOf(self $before, array $ends): self
    {
        $next = clone $before;

        if (array_any($ends, static fn(self $end): bool => $end->written !== $before->written)) {
            $next->markup = HtmlTokenizer::afterOneOf($before->markup, array_map(static fn(self $end): HtmlTokenizer => $end->markup, $ends));
            $next->finish();
        }

        return $next;
    }

    /**
     * What an output here would sit inside, in JavaScript: 'string', 'template literal' or
     * 'regular expression'; null outside JavaScript or in code position.
     *
     * @return 'string'|'template literal'|'regular expression'|null
     */
    public function javaScriptEnclosure(): ?string
    {
        return $this->markup->javaScriptEnclosure();
    }

    /**
     * An output expression was emitted. It may print nothing, so a following output with no
     * literal text between them still counts as the value start.
     */
    public function markValueEmitted(): void
    {
        $this->markup->valueEmitted();
        $this->finish();
    }

    public function reset(): void
    {
        $this->markup    = new HtmlTokenizer($this->isXml);
        $this->directive = null;
        $this->finish();
    }

    public function process(string $text): void
    {
        $markup = $this->unfinished . $text;
        $length = strlen($markup) - self::unfinishedLength($markup);

        $this->markup = $this->known;
        $this->markup->read(substr($markup, 0, $length));

        $colon           = $this->markup->directiveAt();
        $this->directive = $colon === null ? null : $colon - strlen($this->unfinished);

        $this->finish();

        if ($length < strlen($markup)) {
            $this->markup     = clone $this->known;
            $this->unfinished = substr($markup, $length);
            $this->markup->read($this->unfinished);
        }
    }

    /** What was read so far stands: no later text changes it. */
    private function finish(): void
    {
        $this->known      = $this->markup;
        $this->unfinished = '';
        ++$this->written;
    }

    private static function unfinishedLength(string $markup): int
    {
        return preg_match(self::UNFINISHED, substr($markup, -self::LONGEST_MARK), $m) === 1 ? strlen($m[0]) : 0;
    }
}
