<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * Draws the outline of a template source: a copy as long as the source, with
 * an `x` for each character in a place where an HTML parser reads no tag.
 *
 * Those places are comments, CDATA sections, quoted values, the text of a
 * `<script>` and of the elements like it, and what the lexer reads by itself:
 * template delimiters and component tags. A tag that is still there is one, so
 * TemplateLexer looks for the end of an element with a directive in the
 * outline: `</p>` in a comment ends no `<p t:if="…">`.
 *
 * A comment, an element or a tag that never ends covers nothing. Its author
 * forgot the end, and the tags after it are meant as tags.
 *
 * Preconditions: none.
 *
 * Thread-safety: shares nothing between calls.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     TagOutline::of('<p title="</p>">a<!-- </p> --></p>');
 *     // '<p title="xxxx">axxxxxxxxxxxxx</p>'
 *
 * ARFA 1.3 P1: Immutable State Transformation — source in, a new text out.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): where tags stand; what they do is TemplateLexer's.
 *
 * References: ADR-006; SPEC-001 §4.1.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#tokenization
 *
 * @internal
 */
final class TagOutline
{
    /** Elements whose text holds no tag but their own end tag; `<noscript>` where scripts run. */
    public const array TEXT_ELEMENTS = ['title', 'textarea', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript'];

    /** A tag that the lexer accepts as a component. A `{#` in its props opens no comment. */
    private const string COMPONENT = '<x-[a-zA-Z0-9](?:[^"\'<>]++|"[^"]*+"|\'[^\']*+\')*+>';

    private const string NAME_END = '(?=[ \t\n\r\f\/>])';

    /** Up to `-->`, or up to the end tag of the script. A `<script>` in here takes the next `</script>` for itself. */
    private const string ESCAPED_SCRIPT
        = '(?:[^-<]++|-(?!->)|<(?!\/?script' . self::NAME_END . ')|<script' . self::NAME_END
        . '(?:[^-<]++|-(?!->)|<(?!\/script' . self::NAME_END . '))*+(?:<\/script)?+)*+(?:-->)?+';

    private const string SCRIPT = '(?:[^<]++|<(?!!--|\/script' . self::NAME_END . ')|<!(?=--)' . self::ESCAPED_SCRIPT . ')*+';

    private const array ENDS = [
        '<!--'      => '/\G-?>|--!?>/',
        '<![CDATA[' => '/\]\]>/',
        'script'    => '/\G' . self::SCRIPT . '(?=<)/i',
    ];

    private readonly TagReader $tags;

    /** @var non-empty-string the start of an opening tag whose element holds only text */
    private readonly string $textElement;

    /** The outline so far; its length is the offset that the drawing has reached. */
    private string $outline = '';

    /** @var array<string, true> what was searched for up to the end of the text, and not found */
    private array $missing = [];

    /** @param string $text a source without template syntax */
    private function __construct(private readonly string $text)
    {
        $this->tags        = new TagReader($text);
        $this->textElement = '/\A<(?:script|style|' . implode('|', self::TEXT_ELEMENTS) . ')' . self::NAME_END . '/i';
    }

    public static function of(string $source): string
    {
        return (new self(self::withoutTemplateSyntax($source)))->draw();
    }

    private static function withoutTemplateSyntax(string $source): string
    {
        $text = '';

        while (preg_match('/' . Delimiter::OPENER . '|' . self::COMPONENT . '/', $source, $m, PREG_OFFSET_CAPTURE, strlen($text)) === 1) {
            [$mark, $start] = $m[0];
            $end            = $mark[0] === '<' ? $start + strlen($mark) : Delimiter::endAt($source, $start) ?? strlen($source);
            $text          .= substr($source, strlen($text), $start - strlen($text)) . str_repeat('x', $end - $start);
        }

        return $text . substr($source, strlen($text));
    }

    private function draw(): string
    {
        while (preg_match('/<(?:!--|!\[CDATA\[|\/?[a-zA-Z])/', $this->text, $m, PREG_OFFSET_CAPTURE, strlen($this->outline)) === 1) {
            [$mark, $start] = $m[0];
            $this->keep($start);

            if (isset(self::ENDS[$mark])) {
                $end = $this->endOf($mark, $start + strlen($mark));
                $end === null ? $this->keep($start + 1) : $this->cover($end);
            } elseif (!$this->drawPlainTag($start)) {
                $this->drawTag($this->tags->tagAt($start));
            }
        }

        return $this->outline . substr($this->text, strlen($this->outline));
    }

    /** Draws most tags without reading their attributes; false for one that drawTag() has to draw. */
    private function drawPlainTag(int $start): bool
    {
        $tag = $this->tags->plainTagAt($start);

        if ($tag === null || preg_match($this->textElement, $tag) === 1) {
            return false;
        }

        preg_match_all('/"[^"]*+"|\'[^\']*+\'/', $tag, $m, PREG_OFFSET_CAPTURE);

        foreach ($m[0] as [$value, $at]) {
            $this->keep($start + $at + 1);
            $this->cover($start + $at + strlen($value) - 1);
        }

        $this->keep($start + strlen($tag));

        return true;
    }

    private function drawTag(Tag $tag): void
    {
        if ($tag->endedBy === '') {
            $this->keep($tag->start + 1);

            return;
        }

        foreach ($tag->attributes as $attribute) {
            if ($attribute->quoted) {
                $this->keep($attribute->end - strlen((string) $attribute->value) - 1);
                $this->cover($attribute->end - 1);
            }
        }

        $this->keep($tag->end);

        if (self::holdsOnlyText($tag)) {
            $element = strtolower($tag->name);
            $this->cover($this->endOf($element, $tag->end) ?? $tag->end);
        }
    }

    private static function holdsOnlyText(Tag $tag): bool
    {
        return $tag->endedBy === '>' && !$tag->closing && !$tag->selfClosing
            && in_array(strtolower($tag->name), ['script', 'style', ...self::TEXT_ELEMENTS], true);
    }

    /** Where a comment, a CDATA section or the text of an element ends that goes on at $from; null when it never does. */
    private function endOf(string $mark, int $from): ?int
    {
        if (isset($this->missing[$mark])) {
            return null;
        }

        $end = self::ENDS[$mark] ?? '/(?=<\/' . $mark . self::NAME_END . ')/i';

        if (preg_match($end, $this->text, $m, PREG_OFFSET_CAPTURE, $from) !== 1) {
            $this->missing[$mark] = true;

            return null;
        }

        return $m[0][1] + strlen($m[0][0]);
    }

    private function keep(int $end): void
    {
        $this->outline .= substr($this->text, strlen($this->outline), $end - strlen($this->outline));
    }

    private function cover(int $end): void
    {
        $this->outline .= str_repeat('x', $end - strlen($this->outline));
    }
}
