<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;

/**
 * Template-level tokenizer: splits source into text, delimiter, component
 * and directive tokens.
 *
 * Recognised syntax:
 *   {{ expr }}  {!! expr !!}  {% tag %}  {# comment #}
 *   {{- … -}}   whitespace control (trims adjacent text), Twig-compatible
 *   {% verbatim %}…{% endverbatim %}   raw passthrough (Vue/Alpine friendly)
 *   <x-name …/> <x-name …>…</x-name>   components; <x-slot name="…">
 *   <tag t:if="…" t:foreach="…" t:class="…">…</tag>   element directives
 *
 * Delimiter scanning is quote- and brace-aware, so `{{ {a: {b: 1}} }}` and
 * `{{ '}}' }}` are tokenized correctly. Directive elements are closed at the
 * matching end tag, counting nested elements of the same name; a tag in a
 * comment, a script or a quoted value is none (TagOutline), and each branch of
 * a condition counts from the same depth. The first newline after `%}` / `#}`
 * is dropped, as in Twig.
 *
 * Preconditions: the input is a complete template source; every delimiter must be closed
 * (TM_7010).
 *
 * Thread-safety: mutable while tokenizing; one instance per thread.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Lexer\TemplateLexer;
 * use KaririCode\Template\Core\Lexer\TokenType;
 *
 * $tokens = (new TemplateLexer())->tokenize('Hi {{ name }}');
 *
 * assert($tokens[0]->is(TokenType::Text, 'Hi '));
 * assert($tokens[1]->is(TokenType::Output, 'name'));
 * assert(TemplateLexer::parseAttributes('type="warning" closable')
 *     === ['type' => 'warning', 'closable' => null]);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — produces immutable tokens; no state survives between calls.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): tokenizing only.
 *
 * References: ADR-008; SPEC-001 §4.1.
 *
 * @see https://twig.symfony.com/doc/3.x/templates.html#whitespace-control
 *
 * @api
 */
final class TemplateLexer
{
    /** @var list<string> elements that have no content and no closing tag in HTML; in a feed they may have both */
    public const array VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
        'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** Possessive, so that a tag with thousands of attributes does not exhaust the stack of PCRE's JIT. */
    private const string ATTRIBUTES = '(?:\s++' . self::ATTRIBUTE . ')*+';

    private const string ATTRIBUTE
        = '[^\s"\'<>\/=]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'=<>`]++))?+';

    /** What the `-` of a delimiter leaves out: the characters of trim(). */
    private const string TRIMMED = " \n\r\t\v\0";

    private string $source = '';
    private SourceText $text;
    private int $length = 0;
    private int $cursor = 0;
    private int $line = 1;
    /** @var list<Token> */
    private array $tokens = [];
    private bool $trimNextText = false;
    /** @var list<array{tag: string, depth: int, branches: list<array{int, int}>, line: int, markup: string, next: array{0: ?string, 1: int, 2: string}}> the last one is the innermost */
    private array $openDirectives = [];
    private DirectiveReader $directives;

    /** The next tag of a component, wherever it stands: past the end of the source when there is none. */
    private int $component = -1;

    /** The next delimiter, retained until the cursor passes its offset. */
    private int $delimiter = -1;
    private string $delimiterOpener = '';

    /** The TagOutline of the source, drawn for the first element with a directive. */
    private ?string $outline = null;

    /** The source without template syntax, made for the first tag in a comment or a script that needs it. */
    private ?string $markup = null;

    /** @var array<string, array<int, true>> by element and markup, what ElementTags::withContent() found */
    private array $withContent = [];

    public function __construct()
    {
        $this->text       = new SourceText('');
        $this->directives = new DirectiveReader('');
    }

    /**
     * @param array<int, int> $lines for a source made of parts of a template: the line of the template at each offset
     *                               where a part starts, in order
     *
     * @return list<Token>
     *
     * @throws TokenizationException on unclosed delimiters, and on malformed tags of components and directives
     * @throws SyntaxException       on unclosed directive elements, and on directives that are unknown, repeated or misplaced
     */
    public function tokenize(string $source, array $lines = [0 => 1]): array
    {
        $this->source         = $source;
        $this->text           = new SourceText($source, $lines);
        $this->length         = strlen($source);
        $this->cursor         = 0;
        $this->line           = $this->text->lineAt(0);
        $this->tokens         = [];
        $this->trimNextText   = false;
        $this->openDirectives = [];
        $this->directives     = new DirectiveReader($source);
        $this->component      = -1;
        $this->delimiter      = -1;
        $this->delimiterOpener = '';
        $this->outline        = null;
        $this->markup         = null;
        $this->withContent    = [];

        while ($this->cursor < $this->length) {
            [$kind, $offset, $lexeme] = $this->nextSpecial();

            if ($kind === null) {
                $this->emitTextUntil($this->length);
                break;
            }

            $this->emitTextUntil($offset);

            match ($kind) {
                'delimiter'   => $this->lexDelimiter($lexeme),
                'component'   => $this->lexComponentTag(),
                'directive'   => $this->lexDirectiveTag(),
                'nestedOpen'  => $this->lexNestedOpen($lexeme),
                'nestedClose' => $this->lexNestedClose($lexeme),
                default       => throw TokenizationException::nameInterrupted(substr($this->source, $offset, 40), $this->line),
            };
        }

        $this->assertNoOpenDirective();

        $this->tokens[] = new Token(type: TokenType::Eof, value: '', line: $this->line, offset: $this->length);

        return $this->mergeAdjacentText($this->tokens);
    }

    /**
     * Return the tokens emitted before the first lexical failure for advisory diagnostics.
     * The ordinary tokenizer remains authoritative and still throws on malformed input.
     * No continuation is attempted beyond an ambiguous delimiter or structural boundary.
     *
     * @return list<Token>
     * @internal Used by the opt-in compile diagnostics; never a compiler input.
     */
    public function diagnosticPrefix(string $source): array
    {
        try {
            return $this->tokenize($source);
        } catch (CompilationException) {
            return $this->tokens;
        }
    }

    /**
     * Parse an HTML attribute list into name → value (null for boolean attributes).
     *
     * @return array<string, string|null>
     */
    public static function parseAttributes(string $raw): array
    {
        preg_match_all(
            '/([^\s"\'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/',
            $raw,
            $matches,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
        );

        $attributes = [];

        foreach ($matches as $m) {
            $attributes[(string) $m[1]] = $m[2] ?? $m[3] ?? $m[4] ?? null;
        }

        return $attributes;
    }

    // ── Scanning ─────────────────────────────────────────────────────────

    /** @return array{0: ?string, 1: int, 2: string} */
    private function nextSpecial(): array
    {
        $best = $this->nextDelimiter();

        if ($this->component < $this->cursor) {
            $found           = preg_match('/<\/?x-[a-zA-Z0-9]/', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1;
            $this->component = $found ? $m[0][1] : PHP_INT_MAX;
        }

        if ($this->component < $best[1]) {
            $best = ['component', $this->component, ''];
        }

        $directive = $this->directives->next($this->cursor);

        if ($directive !== null && $directive < $best[1]) {
            $best = ['directive', $directive, ''];
        }

        $nested = $this->nextNestedTag();

        if ($nested[1] < $best[1]) {
            $best = $nested;
        }

        return $best[0] === null ? [null, 0, ''] : $best;
    }

    /** @return array{0: ?string, 1: int, 2: string} */
    private function nextDelimiter(): array
    {
        if ($this->delimiter < $this->cursor) {
            $found = preg_match('/' . Delimiter::OPENER . '/', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1;
            $this->delimiter = $found ? $m[0][1] : PHP_INT_MAX;
            $this->delimiterOpener = $found ? $m[0][0] : '';
        }

        return $this->delimiter === PHP_INT_MAX
            ? [null, PHP_INT_MAX, '']
            : ['delimiter', $this->delimiter, $this->delimiterOpener];
    }

    /**
     * The next tag with the name of the innermost directive element, searched for again only when the cursor has passed it.
     *
     * @return array{0: ?string, 1: int, 2: string}
     */
    private function nextNestedTag(): array
    {
        $top = array_pop($this->openDirectives);

        if ($top === null) {
            return [null, PHP_INT_MAX, ''];
        }

        if ($top['next'][1] < $this->cursor) {
            $top['next'] = ElementTags::after(offset: $this->cursor, element: $top['tag'], markup: $top['markup']);
        }

        $this->openDirectives[] = $top;

        return $top['next'];
    }

    // ── Delimiters ───────────────────────────────────────────────────────

    private function lexDelimiter(string $opener): void
    {
        $line       = $this->line;
        $innerStart = $this->cursor + strlen($opener);
        $end        = Delimiter::closerOf(opener: $opener, source: $this->source, from: $innerStart)
            ?? throw TokenizationException::unclosedDelimiter($opener, $line);

        [$inner, $trimNext] = $this->stripTrimMarkers(substr($this->source, $innerStart, $end - $innerStart));
        $type               = match ($opener) {
            '{{'    => TokenType::Output,
            '{!!'   => TokenType::RawOutput,
            '{%'    => TokenType::Tag,
            default => TokenType::Comment,
        };

        $this->advanceTo($end + strlen($opener)); // a closer is as long as its opener

        if ($type === TokenType::Tag && $inner === 'verbatim') {
            $this->lexVerbatim($line, $trimNext);

            return;
        }

        $this->tokens[] = new Token(type: $type, value: $inner, line: $line, offset: $innerStart);

        if ($type === TokenType::Tag) {
            $this->followBranches($inner);
        }

        if ($trimNext) {
            $this->trimNextText = true;
        } elseif ($type === TokenType::Tag || $type === TokenType::Comment) {
            $this->skipNewline();
        }
    }

    /**
     * `-` at either end of a delimiter's content trims the whitespace next to
     * it: the text before is trimmed now, the text after when it is read.
     *
     * @return array{0: string, 1: bool} trimmed content, whether to trim the next text
     */
    private function stripTrimMarkers(string $inner): array
    {
        $trimNext = false;

        if (str_starts_with($inner, '-')) {
            $inner = substr($inner, 1);
            $this->trimPreviousText();
        }

        if (str_ends_with($inner, '-')) {
            $inner    = substr($inner, 0, -1);
            $trimNext = true;
        }

        return [trim($inner), $trimNext];
    }

    /** @param bool $trimStart whether the opening tag ends with `-` */
    private function lexVerbatim(int $line, bool $trimStart): void
    {
        $found = preg_match(
            '/\{%(-?)\s*endverbatim\s*(-?)%\}/',
            $this->source,
            $m,
            PREG_OFFSET_CAPTURE,
            $this->cursor,
        );

        if ($found !== 1) {
            throw SyntaxException::unclosedBlock('verbatim', $line);
        }

        if ($trimStart) {
            $this->skipTrimmed($m[0][1]);
        }

        $content = substr($this->source, $this->cursor, $m[0][1] - $this->cursor);
        $content = $m[1][0] === '-' ? rtrim($content) : $content;

        if ($content !== '') {
            // Marked only where it matters, so that other text stays one token.
            $meta           = preg_match('/(?<![\w.:@#-])t:/i', $content) === 1 ? ['verbatim' => true] : [];
            $this->tokens[] = new Token(type: TokenType::Text, value: $content, line: $this->line, offset: $this->cursor, meta: $meta);
        }

        $this->advanceTo($m[0][1] + strlen($m[0][0]));

        if ($m[2][0] === '-') {
            $this->trimNextText = true;
        } else {
            $this->skipNewline();
        }
    }

    // ── Components & directives ──────────────────────────────────────────

    private function lexComponentTag(): void
    {
        if (preg_match('/\G<\/x-([a-zA-Z0-9][a-zA-Z0-9.:_-]*)\s*>/', $this->source, $m, 0, $this->cursor) === 1) {
            $type = $m[1] === 'slot' ? TokenType::SlotClose : TokenType::ComponentClose;
            $this->tokens[] = new Token(type: $type, value: $m[1], line: $this->line, offset: $this->cursor);
            $this->advanceTo($this->cursor + strlen($m[0]));

            return;
        }

        $open = '/\G<x-([a-zA-Z0-9][a-zA-Z0-9.:_-]*)(' . self::ATTRIBUTES . ')\s*(\/?)>/';

        if (preg_match($open, $this->source, $m, 0, $this->cursor) === 1) {
            $this->refuseDirectives($m[0]);
            $type = $m[1] === 'slot' ? TokenType::SlotOpen : TokenType::ComponentOpen;
            $this->tokens[] = new Token(type: $type, value: $m[1], line: $this->line, offset: $this->cursor, meta: [
                'attributes'  => self::parseAttributes($m[2]),
                'selfClosing' => $m[3] === '/',
            ]);
            $this->advanceTo($this->cursor + strlen($m[0]));

            return;
        }

        throw TokenizationException::malformedTag(substr($this->source, $this->cursor, 40), $this->line);
    }

    /** A component is no element: a directive would reach it as a prop that hides nothing. */
    private function refuseDirectives(string $tag): void
    {
        foreach (stripos($tag, 't:') === false ? [] : (new TagReader($tag))->tagAt(0)->attributes as $attribute) {
            if (strncasecmp($attribute->name, 't:', 2) === 0) {
                throw SyntaxException::directiveMisplaced($attribute->name, $this->line + substr_count($tag, "\n", 0, $attribute->at));
            }
        }
    }

    private function lexDirectiveTag(): void
    {
        ['tag' => $tag, 'directives' => $directives, 'markup' => $markup] = $this->directives->read($this->cursor, $this->line);

        $element = strtolower($tag->name);
        $isEmpty = $this->isEmpty($tag, $element);
        $content = $isEmpty ? null : $this->contentOf($tag, $element);

        if ($isEmpty && !$tag->selfClosing) {
            $length = strlen($markup->text);
            $markup = $markup->without($length - 1, $length); // the `/` that is no part of the value
        }

        $meta = [
            'directives'  => $directives,
            'markup'      => $markup->text,
            'selfClosing' => $isEmpty,
            'void'        => $content === null && in_array($element, self::VOID_ELEMENTS, true),
        ];

        if ($markup->lines !== [0 => $this->line]) {
            $meta['lines'] = $markup->lines;
        }

        if ($element !== $tag->name) {
            $meta['name'] = $tag->name;
        }

        $this->tokens[] = new Token(type: TokenType::DirectiveOpen, value: $element, line: $this->line, offset: $this->cursor, meta: $meta);
        $this->advanceTo($tag->end);

        if ($content !== null) {
            $this->openDirectives[] = $content;
        }
    }

    /**
     * What $openDirectives holds for an element, null when it has no content. A `<link>` or another element
     * that is void in a page has some when its closing tag is the next tag with its name, as in a feed.
     *
     * @return array{tag: string, depth: int, branches: list<array{int, int}>, line: int, markup: string, next: array{0: ?string, 1: int, 2: string}}|null
     */
    private function contentOf(Tag $tag, string $element): ?array
    {
        $markup = $this->markupAround($tag);
        $next   = ElementTags::after(offset: $tag->end, element: $element, markup: $markup);
        $isVoid = in_array($element, self::VOID_ELEMENTS, true) && $next[0] !== 'nestedClose';

        return $isVoid ? null : ['tag' => $element, 'depth' => 0, 'branches' => [], 'line' => $this->line, 'markup' => $markup, 'next' => $next];
    }

    /** Whether a tag of $element ends in a `/>` that says that it has no content. */
    private function isEmpty(Tag $tag, string $element): bool
    {
        if (!$tag->mayCloseItself()) {
            return $tag->selfClosing;
        }

        $markup = $this->markupAround($tag);
        $key    = $element . ($markup === $this->outline ? '' : ' in text');

        $this->withContent[$key] ??= ElementTags::withContent(element: $element, markup: $markup, source: $this->source);

        return !isset($this->withContent[$key][$tag->start]);
    }

    /** Where the other tags of an element stand: in the outline, or in all of the markup for a tag that itself is in a comment or a script. */
    private function markupAround(Tag $tag): string
    {
        $this->outline ??= TagOutline::of($this->source);

        return $this->outline[$tag->start] === '<' ? $this->outline : $this->markup ??= TagOutline::withoutTemplateSyntax($this->source);
    }

    /**
     * A render writes one branch of a condition, so the tags in each of them count from the depth where the
     * condition starts. Behind it the depth is that of the branch that changed it most.
     *
     * @param string $statement what stands in the delimiter
     */
    private function followBranches(string $statement): void
    {
        $top = array_pop($this->openDirectives);

        if ($top === null) {
            return;
        }

        $word = preg_match('/\A(?:if|elseif|else|endif|for|endfor)\b/i', $statement, $m) === 1 ? strtolower($m[0]) : '';

        if ($word === 'if' || $word === 'for') {
            $top['branches'][] = [$top['depth'], $top['depth']];
        } elseif ($word !== '' && $top['branches'] !== []) {
            [$before, $furthest] = array_pop($top['branches']);

            $furthest = self::furthest(before: $before, one: $furthest, other: $top['depth'])
                ?? throw SyntaxException::branchesOpposed("<{$top['tag']}>", $this->line);
            $isLast = str_starts_with($word, 'end');

            $top['depth']    = $isLast ? $furthest : $before;
            $top['branches'] = $isLast ? $top['branches'] : [...$top['branches'], [$before, $furthest]];
        }

        $this->openDirectives[] = $top;
    }

    /** Which of two depths is further from $before; null when one of them is above it and the other one below. */
    private static function furthest(int $before, int $one, int $other): ?int
    {
        return match (true) {
            ($one - $before) * ($other - $before) < 0   => null,
            abs($other - $before) > abs($one - $before) => $other,
            default                                     => $one,
        };
    }

    /**
     * A tag with the name of the innermost directive element. It counts as open even when its quotes do not
     * add up; one that another tag cuts off does not, because that one counts.
     */
    private function lexNestedOpen(string $lexeme): void
    {
        $tag = (new TagReader($this->source))->tagAt($this->cursor);
        $top = array_pop($this->openDirectives);

        if ($top !== null) {
            $top['depth']          += $tag->endedBy !== '<' && !$this->isEmpty($tag, $top['tag']) ? 1 : 0;
            $this->openDirectives[] = $top;
        }

        $this->emitTextUntil($this->cursor + strlen($lexeme));
    }

    /** A closing tag with the name of the innermost directive element. What stands in it behind the name is dropped when it closes that element. */
    private function lexNestedClose(string $lexeme): void
    {
        $top = array_pop($this->openDirectives);

        if ($top !== null && $top['depth'] === 0) {
            $this->refuseStatements(substr($this->source, $this->cursor, strlen($lexeme)));
            $this->tokens[] = new Token(type: TokenType::DirectiveClose, value: $top['tag'], line: $this->line, offset: $this->cursor);
            $this->advanceTo($this->cursor + strlen($lexeme));

            return;
        }

        if ($top !== null) {
            --$top['depth'];
            $this->openDirectives[] = $top;
        }

        $this->emitTextUntil($this->cursor + 1); // the rest of the tag may hold template syntax
    }

    /** @param string $tag a closing tag that is dropped: of template syntax it may hold comments only */
    private function refuseStatements(string $tag): void
    {
        $from = 0;

        while (preg_match('/' . Delimiter::OPENER . '/', $tag, $m, PREG_OFFSET_CAPTURE, $from) === 1) {
            if ($m[0][0] !== '{#') {
                throw TokenizationException::directiveTagMalformed($tag, $this->line);
            }

            $from = Delimiter::endAt($tag, $m[0][1]) ?? strlen($tag);
        }
    }

    /** @throws SyntaxException when a directive element was never closed */
    private function assertNoOpenDirective(): void
    {
        $open = $this->openDirectives[0] ?? null;

        if ($open !== null) {
            throw SyntaxException::unclosedBlock('<' . $open['tag'] . '>', $open['line']);
        }
    }

    // ── Text & cursor helpers ────────────────────────────────────────────

    private function emitTextUntil(int $offset): void
    {
        if ($this->trimNextText) {
            $this->trimNextText = false;
            $this->skipTrimmed($offset);
        }

        if ($offset <= $this->cursor) {
            return;
        }

        $text           = substr($this->source, $this->cursor, $offset - $this->cursor);
        $this->tokens[] = new Token(type: TokenType::Text, value: $text, line: $this->line, offset: $this->cursor);
        $this->advanceTo($offset);
    }

    /** Passes the whitespace that a `-` leaves out: the text after it starts at $offset at the latest. */
    private function skipTrimmed(int $offset): void
    {
        $this->advanceTo(min($offset, $this->cursor + strspn($this->source, self::TRIMMED, $this->cursor)));
    }

    private function trimPreviousText(): void
    {
        $last = array_key_last($this->tokens);

        if ($last === null || $this->tokens[$last]->type !== TokenType::Text) {
            return;
        }

        $previous = $this->tokens[$last];
        $trimmed  = rtrim($previous->value);

        if ($trimmed === '') {
            array_pop($this->tokens);

            return;
        }

        $this->tokens[$last] = new Token(type: TokenType::Text, value: $trimmed, line: $previous->line, offset: $previous->offset, meta: $previous->meta);
    }

    private function skipNewline(): void
    {
        if (substr($this->source, $this->cursor, 2) === "\r\n") {
            $this->advanceTo($this->cursor + 2);
        } elseif (($this->source[$this->cursor] ?? '') === "\n") {
            $this->advanceTo($this->cursor + 1);
        }
    }

    private function advanceTo(int $offset): void
    {
        if ($offset > $this->cursor) {
            $this->line = $this->text->lineAt(offset: $offset, from: $this->cursor, line: $this->line);
        }

        $this->cursor = $offset;
    }

    /**
     * @param list<Token> $tokens
     *
     * @return list<Token>
     */
    private function mergeAdjacentText(array $tokens): array
    {
        $merged = [];

        foreach ($tokens as $token) {
            $last     = count($merged) - 1;
            $previous = $merged[$last] ?? null;

            if ($token->type === TokenType::Text && $previous?->type === TokenType::Text && $previous->meta === $token->meta) {
                array_pop($merged);
                $merged[] = new Token(type: TokenType::Text, value: $previous->value . $token->value, line: $previous->line, offset: $previous->offset, meta: $previous->meta);

                continue;
            }

            $merged[] = $token;
        }

        return $merged;
    }
}
