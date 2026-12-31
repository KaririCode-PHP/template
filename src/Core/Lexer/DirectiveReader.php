<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;

/**
 * Finds the tags of a template source that carry a `t:*` directive, and reads
 * the directives of each.
 *
 * A directive that nobody applies would be written to the page as an
 * attribute, together with the content that it should hide. So every place
 * where one stands in a tag is either read or refused: an attribute with a
 * quoted value is read; one without a value or without quotes, given twice, on
 * a closing tag, or in a tag whose quotes do not add up is an error, and so is
 * the text of a directive in a name or an unquoted value.
 *
 * Preconditions: next() gets offsets that grow, each outside a delimiter, and
 * read() an offset that next() gave.
 *
 * Thread-safety: mutable while searching; one instance per source.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $reader = new DirectiveReader('<b>a</b><p id="c" t:if="d">');
 *     $reader->next(0);          // 8
 *     $reader->read(8, line: 1); // [Tag p, directives: ['if' => 'd'], markup: SourceText ' id="c"']
 *
 * ARFA 1.3 P1: Immutable State Transformation — the source never changes.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): a directive that cannot be applied stops the compilation.
 *
 * @see https://latte.nette.org/en/syntax#toc-n-attributes
 *
 * @internal
 */
final class DirectiveReader
{
    /** The text of a directive; after a character that belongs to a name, as in `data-t:if`, it is another attribute. */
    private const string DIRECTIVE = '(?<![\w.:@#-])t:(?:if|foreach|class)';

    private const string TAG = '<\/?(?:[a-zA-Z]|' . Delimiter::OPENER . ')';

    private const string ELEMENT = '/\A[a-zA-Z][\w:.\x80-\xff-]*\z/';

    private readonly TagReader $tags;

    /** The tag that the last search found, and how far it went. */
    private ?Tag $next = null;
    private int $searched = -1;

    /** The next text of a directive, wherever it stands: past the end of the source when there is none. */
    private int $directive = -1;

    /** @var list<int>|null where the texts of directives with an equals sign start, in order; null before the first question */
    private ?array $assigned = null;

    /** The number of those before the last question. */
    private int $passed = 0;

    public function __construct(private readonly string $source)
    {
        $this->tags = new TagReader($source);
    }

    /** The offset of the next tag at or after $from that carries a directive, null when none does. */
    public function next(int $from): ?int
    {
        if ($from > $this->searched) {
            $this->next = $this->search($from);
        }

        return $this->next?->start;
    }

    /**
     * The tag at $offset, its directives by name, and its markup without them.
     *
     * @param int $line the line of the tag
     *
     * @return array{tag: Tag, directives: array<string, string>, markup: SourceText}
     *
     * @throws TokenizationException when the tag cannot be read, or a directive has no value in quotes
     * @throws SyntaxException       when a directive is unknown, given twice or on a closing tag
     */
    public function read(int $offset, int $line): array
    {
        $tag = $this->tagAt($offset);

        if ($tag->closing) {
            throw SyntaxException::directiveMisplaced($this->excerpt($tag), $line);
        }

        if (!$tag->isReadable() || preg_match(self::ELEMENT, $tag->name) !== 1) {
            throw TokenizationException::directiveTagMalformed($this->excerpt($tag), $line);
        }

        $directives = [];
        $cuts       = [];
        $from       = $tag->start + 1 + strlen($tag->name);
        $end        = $from;

        foreach ($tag->attributes as $attribute) {
            $end = $attribute->end;

            if (strncasecmp($attribute->name, 't:', 2) !== 0 && !$this->hasDirectiveText($attribute)) {
                continue;
            }

            $at   = $line + substr_count($this->source, "\n", $tag->start, $attribute->at - $tag->start);
            $name = self::directiveName($attribute, $at);

            if (isset($directives[$name])) {
                throw SyntaxException::directiveRepeated($attribute->name, $at);
            }

            $directives[$name] = $attribute->value ?? '';
            $cuts[]            = [$this->cutBefore($attribute) - $from, $end - $from];
        }

        $markup = new SourceText(substr($this->source, $from, $end - $from), [0 => $line]);

        // From the last to the first, so that the offsets of the others stay right.
        foreach (array_reverse($cuts) as [$cut, $cutEnd]) {
            $markup = $markup->without($cut, $cutEnd);
        }

        return ['tag' => $tag, 'directives' => $directives, 'markup' => $markup];
    }

    // ── Search ───────────────────────────────────────────────────────────

    private function search(int $from): ?Tag
    {
        while (($offset = $this->nextMark($from)) !== null) {
            $this->searched = $offset;
            $isDelimiter    = $this->source[$offset] === '{';
            $isComponent    = $this->isComponentAt($offset);
            $tag            = $isDelimiter || $isComponent || $this->endsBeforeDirective($offset) ? null : $this->tags->tagAt($offset);

            if ($tag !== null && $tag->endedBy !== '{' && $this->carries($tag)) {
                return $tag;
            }

            $next = match (true) {
                $isDelimiter                         => Delimiter::endAt($this->source, $offset),
                $isComponent, $tag?->endedBy === '{' => null,
                default                              => $offset + 1,
            };

            // The lexer reads a component itself and reports a delimiter that never closes.
            if ($next === null) {
                return null;
            }

            $from = $next;
        }

        $this->searched = strlen($this->source);

        return null;
    }

    /** A component prefix is at most five bytes; never search the rest of the source for it. */
    private function isComponentAt(int $offset): bool
    {
        $start = $offset + (($this->source[$offset + 1] ?? '') === '/' ? 2 : 1);

        return $this->source[$offset] === '<'
            && substr_compare($this->source, 'x-', $start, 2) === 0
            && strspn($this->source, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', $start + 2, 1) === 1;
    }

    /** The next tag or delimiter at or after $from, null when no directive stands after $from. */
    private function nextMark(int $from): ?int
    {
        if ($this->directive < $from) {
            $this->directive = $this->find('/' . self::DIRECTIVE . '/i', $from) ?? PHP_INT_MAX;
        }

        return $this->directive === PHP_INT_MAX
            ? null
            : $this->find('/' . self::TAG . '|' . Delimiter::OPENER . '/', $from);
    }

    /** Whether the tag at $offset is a plain one that ends before the next text of a directive. */
    private function endsBeforeDirective(int $offset): bool
    {
        $tag = $this->tags->plainTagAt($offset);

        return $tag !== null && $offset + strlen($tag) <= $this->directive;
    }

    private function carries(Tag $tag): bool
    {
        if ($this->directive >= $tag->end) {
            return false;
        }

        $name = $tag->start + ($tag->closing ? 2 : 1);

        // The text at the start of the name is the name of an element, as in `<t:if>`.
        return array_any($tag->attributes, $this->hasDirectiveText(...))
            || preg_match('/.' . self::DIRECTIVE . '\z/is', $tag->name) === 1
            || $this->hides($name + 1, $name + strlen($tag->name))
            || (!$tag->isReadable() && $this->hides($name, $tag->end));
    }

    /**
     * Whether an attribute is a directive, or has the text of one where a browser would not see it as an attribute.
     */
    private function hasDirectiveText(TagAttribute $attribute): bool
    {
        $value = $attribute->quoted ? '' : (string) $attribute->value;

        return preg_match('/' . self::DIRECTIVE . '\z/i', $attribute->name) === 1
            || (preg_match('/' . self::DIRECTIVE . '\s*=/i', $value) === 1 && $this->hides($attribute->end - strlen($value), $attribute->end));
    }

    /**
     * Whether a directive stands in a part of a tag where a browser would not see it: in the name, in a value without
     * quotes, or in the quoted values of a tag that cannot be read, whose quotes may not be where the author thinks. It
     * counts there, unless it belongs to another tag that starts in the part, or to a delimiter: a comment and a verbatim
     * block turn a directive off.
     */
    private function hides(int $from, int $end): bool
    {
        while (($directive = $this->nextAssigned($from)) !== null && $directive < $end) {
            $after = $this->endAround($directive, $from);

            if ($after === null) {
                return true;
            }

            $from = $after;
        }

        return false;
    }

    /**
     * The next text of a directive with an equals sign at or after $from. All of them are found at once: a search for each
     * tag would go on to the end of the source every time. The next question is about a place near the last one.
     */
    private function nextAssigned(int $from): ?int
    {
        if ($this->assigned === null) {
            preg_match_all('/' . self::DIRECTIVE . '\s*=/i', $this->source, $m, PREG_OFFSET_CAPTURE);
            $this->assigned = array_column($m[0], 1);
        }

        while ($this->passed > 0 && $this->assigned[$this->passed - 1] >= $from) {
            --$this->passed;
        }

        while (($this->assigned[$this->passed] ?? $from) < $from) {
            ++$this->passed;
        }

        return $this->assigned[$this->passed] ?? null;
    }

    /** The end of the first tag or delimiter from $from on that reaches over $offset, null when none does. */
    private function endAround(int $offset, int $from): ?int
    {
        while (($start = $this->find('/' . Delimiter::OPENER . '|' . self::TAG . '/', $from)) !== null && $start < $offset) {
            $isDelimiter = $this->source[$start] === '{';
            $end         = $isDelimiter
                ? Delimiter::endAt($this->source, $start) ?? strlen($this->source)
                : $this->tags->tagAt($start)->end;

            if ($end > $offset) {
                return $end;
            }

            $from = $isDelimiter ? $end : $start + 1;
        }

        return null;
    }

    /**
     * The offset of the first match at or after $from.
     *
     * @param non-empty-string $pattern
     */
    private function find(string $pattern, int $from): ?int
    {
        return preg_match($pattern, $this->source, $m, PREG_OFFSET_CAPTURE, $from) === 1 ? $m[0][1] : null;
    }

    // ── Reading ──────────────────────────────────────────────────────────

    /** The search has read the tag that it found: there is no need to read it again. */
    private function tagAt(int $offset): Tag
    {
        $found = $this->next;

        return $found !== null && $found->start === $offset ? $found : $this->tags->tagAt($offset);
    }

    /** The directive in lower case, without its prefix. */
    private static function directiveName(TagAttribute $attribute, int $line): string
    {
        $name = strtolower($attribute->name);

        return match (true) {
            !str_starts_with($name, 't:')                            => throw TokenizationException::directiveTagMalformed($attribute->name, $line),
            !in_array($name, ['t:if', 't:foreach', 't:class'], true) => throw SyntaxException::directiveUnknown($attribute->name, $line),
            !$attribute->quoted                                      => throw TokenizationException::directiveWithoutQuotes($attribute->name, $line),
            default                                                  => substr($name, 2),
        };
    }

    /**
     * Where the markup before a directive ends: without the whitespace before it, unless what follows needs it.
     */
    private function cutBefore(TagAttribute $attribute): int
    {
        if (strspn($this->source, TagReader::SPACE . '/>', $attribute->end, 1) === 0) {
            return $attribute->at;
        }

        $before = substr($this->source, $attribute->start, $attribute->at - $attribute->start);

        return $attribute->start + strlen(rtrim($before, TagReader::SPACE));
    }

    private function excerpt(Tag $tag): string
    {
        return substr($this->source, $tag->start, min(40, $tag->end - $tag->start));
    }
}
