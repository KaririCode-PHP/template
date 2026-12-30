<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

use KaririCode\Template\Enum\HtmlContext;

/**
 * The markup of a template as one render writes it, read text after text.
 *
 * What prints nothing itself, a template comment or a statement, may stand
 * inside a mark such as `<!--` or `</script>`. So the end of a text that may
 * be the start of a mark is read again together with the next text, unless an
 * output stands between the two.
 *
 * Preconditions: texts are read in the order in which they are written, and
 * valueEmitted() is called after each output.
 *
 * Thread-safety: mutable; one instance per template being compiled.
 *
 * Side effects: mutates only its own state.
 *
 * Example:
 *
 *     $reading = new HtmlReading();
 *     $reading->read('<');
 *     $reading->read('a href="');
 *     $reading->markup->context(); // HtmlContext::Url
 *
 * ARFA 1.3 P4: Protocol Agnosticism — the syntax of HTML stays inside the HTML adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): one way through the conditions of a template; all of
 * them together are EscapeContextDetector's.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#tokenization
 *
 * @internal
 */
final class HtmlReading
{
    /**
     * The end of a text that may be the start of a mark: `<`, `</scr`, `<!-`, `<![CD`, `--`, `&#3`, and in
     * a script `*`, `$` or a carriage return. References in a handler can write marks too, hence `;`.
     */
    private const string UNFINISHED = '/(?:<!\[[A-Z]*+|[-!;*$\r\/\]]|[<&][\/#]?[a-zA-Z0-9]*+)++\z/';

    /** Longer than every mark. */
    private const int LONGEST_MARK = 64;

    /** All that was read so far. */
    public private(set) HtmlTokenizer $markup;

    /** @var array<array-key, bool> the conditions that decided for this way, and what each of them was */
    public array $conditions = [];

    /** Whether the compiled code has noted where the value without quotes starts that is expected here, or may be missing. */
    public bool $isStartNoted = false;

    /** Whether this way goes through a capture as if its content were written where it stands. */
    public bool $isCaptured = false;

    /** The reading before the unfinished end of the last text, and that end. */
    private HtmlTokenizer $known;
    private string $unfinished = '';

    /** @param bool $xml see HtmlTokenizer */
    public function __construct(bool $xml = false)
    {
        $this->markup = new HtmlTokenizer($xml);
        $this->known  = $this->markup;
    }

    public function __clone()
    {
        $known        = $this->known === $this->markup ? null : clone $this->known;
        $this->markup = clone $this->markup;
        $this->known  = $known ?? $this->markup;
    }

    /** @return int|null the offset in $text of the colon of an attribute whose name starts with `t:` in any letter case */
    public function read(string $text): ?int
    {
        $before = strlen($this->unfinished);
        $markup = $this->unfinished . $text;
        $length = strlen($markup) - self::unfinishedLength($markup);

        $this->isStartNoted = $this->isStartNoted && $text === '';
        $this->markup       = $this->known;
        $this->markup->read(substr($markup, 0, $length));
        $colon = $this->markup->directiveAt();
        $this->finish();

        if ($length < strlen($markup)) {
            $this->readUnfinished(substr($markup, $length));
        }

        return $colon === null ? null : $colon - $before;
    }

    private function readUnfinished(string $end): void
    {
        if (!$this->known->goesOnFrom($end)) {
            $this->markup     = clone $this->known;
            $this->unfinished = $end;
        }

        $this->markup->read($end);
    }

    /** An output was written here. Right after `<` or `</` it writes the name of an element, or the start of one. */
    public function valueEmitted(): void
    {
        if ($this->markup->isInText() && preg_match('/<\/?\z/', $this->unfinished) === 1) {
            $this->markup->nameEmitted();
        } else {
            $this->markup->valueEmitted();
        }

        $this->finish();
    }

    /**
     * Where an output stands here, if the escaping of text is safe there: in a text, or in the value of a plain attribute
     * between quotes. Null at any other place, such as a script, a URL, a comment or a name.
     */
    public function placeOfText(): ?HtmlContext
    {
        $context = $this->markup->context();
        $isName  = $this->markup->isInTag() || preg_match('/<\/?\z/', $this->unfinished) === 1;

        return match (true) {
            $context === HtmlContext::Attribute        => $context,
            $context === HtmlContext::Text && !$isName => $context,
            default                                    => null,
        };
    }

    /** What an output here could complete to a character reference, such as `&`, `&#x` or `&qu`; empty when nothing stands open. */
    public function openReference(): string
    {
        return preg_match('/&(?:#[xX][0-9a-fA-F]*+|#[0-9]*+|[a-zA-Z][a-zA-Z0-9]*+)?\z/', $this->unfinished, $m) === 1 ? $m[0] : '';
    }

    /**
     * Whether that character would be more than a part of the value: the document of a `srcdoc` gets it as markup and a
     * `style` as code; so does an event handler, where a value is JSON and completes numbers only. At the start of a URL
     * a tab or a line break, which a browser leaves out, or a character of a scheme can lead to another scheme.
     */
    public function mayReadReference(): bool
    {
        $document = $this->markup->document();
        $open     = $this->openReference();

        return match (true) {
            $open === ''                      => $document?->mayReadReference() === true,
            $document !== null                => true,
            $this->known->urlStart() === true => self::mayChangeScheme($open),
            $this->known->isCodeInAttribute() => $this->known->context() === HtmlContext::Style || str_starts_with($open, '&#'),
            default                           => false,
        };
    }

    /** Of all names of character references only these give a character of a scheme, or one that a browser leaves out. */
    private static function mayChangeScheme(string $open): bool
    {
        return str_starts_with($open, '&#') || array_any(['&Tab', '&NewLine', '&colon', '&period', '&plus', '&fjlig'], static fn(string $reference): bool => str_starts_with($reference, $open));
    }

    /** From here on $start tells whether an output here is at the start of the URL being written. */
    public function assumeUrlStart(bool $start): void
    {
        $this->markup->assumeUrlStart($start);
        $this->known->assumeUrlStart($start);
    }

    /** What stands here may write nothing, also where a value without quotes is expected. */
    public function allowNoValue(): void
    {
        if ($this->markup->isValueExpected()) {
            $this->markup->allowNoValue();
            $this->finish();
        }
    }

    /** Where a value without quotes is expected, or may be missing, nothing was written but $value. */
    public function completeValue(string $value): void
    {
        if ($this->markup->isValueExpected() || $this->markup->isValueOptional()) {
            $this->markup->expectValue();
            $this->finish();
            $this->read($value);
        }
    }

    /** Where a value without quotes may be missing, something was written for it. */
    public function goOnInValue(): void
    {
        $this->markup->goOnInValue();
        $this->isStartNoted = false;
    }

    /** Whether $text ends the comment that is open here, but only if the output before it wrote the dashes. */
    public function mayEndComment(string $text): bool
    {
        return $this->known->isAfterCommentValue() && preg_match('/\A-?!?>/', $this->unfinished . $text) === 1;
    }

    /** The output wrote no dashes: the comment goes on. */
    public function goOnInComment(): void
    {
        $this->known->goOnInComment();
    }

    /** Behind the opening tag of an element with a directive. */
    public function startElement(string $name): void
    {
        foreach ($this->readings() as $markup) {
            $markup->elements->start(name: $name, cover: $markup->cover());
        }
    }

    /** Before its closing tag. */
    public function endElement(): bool
    {
        $ends = false;

        foreach ($this->readings() as $markup) {
            $ends = $markup->elements->end($markup->cover());
        }

        return $ends && !str_ends_with($this->unfinished, '</'); // with the `<` of the closing tag these start a comment
    }

    /** The output after `<` wrote no name: what follows is text. */
    public function goOnInText(): void
    {
        $this->markup->goOnInText();
        $this->finish();
    }

    /**
     * From here on this way stands for $other too, which has come to the same place.
     *
     * @param bool $areBothTaken see OpenElements::join()
     */
    public function join(self $other, bool $areBothTaken): void
    {
        $this->conditions = array_intersect_assoc($this->conditions, $other->conditions);
        $this->isCaptured = $this->isCaptured && $other->isCaptured;

        $others = $other->readings();

        foreach ($this->readings() as $i => $markup) {
            $markup->elements->join(($others[$i] ?? $other->markup)->elements, $areBothTaken);
        }
    }

    /** @return non-empty-list<HtmlTokenizer> the reading without the unfinished end of the last text, if there is one, and the reading with it */
    private function readings(): array
    {
        return $this->known === $this->markup ? [$this->markup] : [$this->known, $this->markup];
    }

    /** What the reading of the text that follows depends on: equal for two readings that go on alike. */
    public function place(): string
    {
        return $this->unfinished . ($this->isStartNoted ? ' noted ' : ' ') . $this->known->place();
    }

    /** What was read so far stands: no later text changes it. */
    private function finish(): void
    {
        $this->known      = $this->markup;
        $this->unfinished = '';
    }

    private static function unfinishedLength(string $markup): int
    {
        // Most texts end with a quote, a space or a `>`, which end every mark.
        return strspn($markup, " \n\"'>=", -1) === 0 && preg_match(self::UNFINISHED, substr($markup, -self::LONGEST_MARK), $m) === 1
            ? strlen($m[0])
            : 0;
    }
}
