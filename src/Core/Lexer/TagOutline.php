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
 * A name ends where template syntax stands right behind it, as in
 * `<li{% if a %} class="b"{% endif %}>`: a space follows it in the outline.
 * When the name goes on behind the syntax, as in `<l{# a #}i>`, it has a
 * character there that no name has (UNCLEAR), and ElementTags tells whether
 * that matters.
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
 *     TagOutline::of('<p{% if a %} id="b"{% endif %}>');
 *     // '<p xxxxxxxxx id="x"xxxxxxxxxxx>'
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

    /**
     * In the name of a tag: here stands template syntax, and the name goes on behind it. A name of nothing else may be
     * that of an element that holds only text.
     */
    public const string UNCLEAR = "\0";

    /** What the lexer reads by itself: the start of a component tag or of a delimiter, with the start of the name that the delimiter stands in. */
    private const string SYNTAX = '/<x-(?=[a-zA-Z0-9])|(?:<\/?+(?=[a-zA-Z{])[^ \t\n\r\f\/><{]*+)?+' . Delimiter::OPENER . '/';

    private const string NAME_END = '(?=[ \t\n\r\f\/>])';

    private const array ENDS = [
        '<!--'      => '/\G-?>|--!?>/',
        '<![CDATA[' => '/\]\]>/',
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

    /** The source with an `x` for each character of what the lexer reads by itself: an outline in which comments and quoted values still hold tags. */
    public static function withoutTemplateSyntax(string $source): string
    {
        $tags = new TagReader($source);
        $text = '';

        while (preg_match(self::SYNTAX, $source, $m, PREG_OFFSET_CAPTURE, strlen($text)) === 1) {
            [$mark, $start] = $m[0];
            $text          .= substr($source, strlen($text), $start - strlen($text));

            if ($mark[0] === '{') {
                $text .= str_repeat('x', (Delimiter::endAt($source, $start) ?? strlen($source)) - $start);
            } elseif ($mark === '<x-') {
                $text .= str_repeat('x', self::lengthOfComponent($source, $start)) ?: '<';
            } else {
                $text .= substr($mark, 0, strspn($mark, '</')) . self::nameWithoutSyntax($tags->nameAt($start));
            }
        }

        return $text . substr($source, strlen($text));
    }

    /** How long a tag is that the lexer accepts as a component; 0 for any other. A `{#` in its props opens no comment. */
    private static function lengthOfComponent(string $source, int $start): int
    {
        $i  = $start + 1;
        $i += strcspn($source, '"\'<>', $i);

        while (in_array($source[$i] ?? '', ['"', "'"], true)) {
            $quote = strpos($source, $source[$i], $i + 1);
            $i     = $quote === false ? strlen($source) : $quote + 1;
            $i    += strcspn($source, '"\'<>', $i);
        }

        return ($source[$i] ?? '') === '>' ? $i + 1 - $start : 0;
    }

    /** @param string $name the name of a tag, with the template syntax that stands in it */
    private static function nameWithoutSyntax(string $name): string
    {
        $text = '';

        while (preg_match('/' . Delimiter::OPENER . '/', $name, $m, PREG_OFFSET_CAPTURE, strlen($text)) === 1) {
            $start = $m[0][1];
            $end   = Delimiter::endAt($name, $start) ?? strlen($name);
            $text .= substr($name, strlen($text), $start - strlen($text)) . str_repeat(self::UNCLEAR, $end - $start);
        }

        $text  .= substr($name, strlen($text));
        $before = strstr($text, self::UNCLEAR, true);
        $length = strlen($text);

        if (rtrim($text, self::UNCLEAR) === $before) {
            return $before === '' ? str_repeat('x', $length) : str_pad("{$before} ", $length, 'x');
        }

        return self::isTextElement((string) $before) || self::isTextElement(str_replace(self::UNCLEAR, '', $text))
            ? str_repeat(self::UNCLEAR, $length)
            : $text;
    }

    private static function isTextElement(string $name): bool
    {
        return in_array(strtolower($name), ['script', 'style', ...self::TEXT_ELEMENTS], true);
    }

    private function draw(): string
    {
        while (preg_match('/<(?:!--|!\[CDATA\[|\/?[a-zA-Z' . self::UNCLEAR . '])/', $this->text, $m, PREG_OFFSET_CAPTURE, strlen($this->outline)) === 1) {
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
        return $tag->endedBy === '>' && !$tag->closing && !$tag->selfClosing && self::isTextElement($tag->name);
    }

    /** Where a comment, a CDATA section or the text of an element ends that goes on at $from; null when it never does. */
    private function endOf(string $mark, int $from): ?int
    {
        if (isset($this->missing[$mark])) {
            return null;
        }

        $end = $mark === 'script' ? (new RawText($mark))->endIn($this->text, $from) : $this->endOfMatch(self::ENDS[$mark] ?? '/(?=<\/' . $mark . self::NAME_END . ')/i', $from);

        if ($end === null) {
            $this->missing[$mark] = true;
        }

        return $end;
    }

    /** @param non-empty-string $pattern */
    private function endOfMatch(string $pattern, int $from): ?int
    {
        return preg_match($pattern, $this->text, $m, PREG_OFFSET_CAPTURE, $from) === 1 ? $m[0][1] + strlen($m[0][0]) : null;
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
