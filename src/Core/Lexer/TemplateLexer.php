<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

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
 * matching end tag, counting nested elements of the same name. The first
 * newline after `%}` / `#}` is dropped, as in Twig.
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
    /** @var list<string> HTML void elements — never have a closing tag. */
    public const array VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
        'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    /** Possessive, so that a tag with thousands of attributes does not exhaust the stack of PCRE's JIT. */
    private const string ATTRIBUTES = '(?:\s++' . self::ATTRIBUTE . ')*+';

    private const string ATTRIBUTE
        = '[^\s"\'<>\/=]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'=<>`]++))?+';

    private string $source = '';
    private SourceText $text;
    private int $length = 0;
    private int $cursor = 0;
    private int $line = 1;
    /** @var list<Token> */
    private array $tokens = [];
    private bool $trimNextText = false;
    /** @var list<array{tag: string, depth: int, line: int}> */
    private array $openDirectives = [];
    private DirectiveReader $directives;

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
                default       => $this->lexNestedClose($lexeme),
            };
        }

        $this->assertNoOpenDirective();

        $this->tokens[] = new Token(type: TokenType::Eof, value: '', line: $this->line, offset: $this->length);

        return $this->mergeAdjacentText($this->tokens);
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
        $best = [null, PHP_INT_MAX, ''];

        if (preg_match('/' . Delimiter::OPENER . '/', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1) {
            $best = ['delimiter', $m[0][1], $m[0][0]];
        }

        if (preg_match('/<\/?x-[a-zA-Z0-9]/', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1
            && $m[0][1] < $best[1]
        ) {
            $best = ['component', $m[0][1], ''];
        }

        $directive = $this->directives->next($this->cursor);

        if ($directive !== null && $directive < $best[1]) {
            $best = ['directive', $directive, ''];
        }

        if ($this->openDirectives !== []) {
            $best = $this->nearestNestedTag($best, $this->openDirectives[array_key_last($this->openDirectives)]['tag']);
        }

        return $best[0] === null ? [null, 0, ''] : $best;
    }

    /**
     * The open or close tag of the innermost directive element, when it comes
     * before the best candidate so far.
     *
     * @param array{0: ?string, 1: int, 2: string} $best
     *
     * @return array{0: ?string, 1: int, 2: string}
     */
    private function nearestNestedTag(array $best, string $element): array
    {
        $tag = preg_quote($element, '/');

        if (preg_match('/<\/' . $tag . '\s*>/i', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1
            && $m[0][1] < $best[1]
        ) {
            $best = ['nestedClose', $m[0][1], $m[0][0]];
        }

        if (preg_match('/<' . $tag . '(?=[\s>\/])/i', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1
            && $m[0][1] < $best[1]
        ) {
            $best = ['nestedOpen', $m[0][1], $m[0][0]];
        }

        return $best;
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

        $content = substr($this->source, $this->cursor, $m[0][1] - $this->cursor);
        $content = $trimStart ? ltrim($content) : $content;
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
        $void    = in_array($element, self::VOID_ELEMENTS, true);
        $line    = $this->line;
        $meta    = [
            'directives'  => $directives,
            'markup'      => $markup->text,
            'selfClosing' => $tag->selfClosing,
            'void'        => $void,
        ];

        if ($markup->lines !== [0 => $line]) {
            $meta['lines'] = $markup->lines;
        }

        $this->tokens[] = new Token(type: TokenType::DirectiveOpen, value: $element, line: $line, offset: $this->cursor, meta: $meta);
        $this->advanceTo($tag->end);

        if (!$tag->selfClosing && !$void) {
            $this->openDirectives[] = ['tag' => $element, 'depth' => 0, 'line' => $line];
        }
    }

    /**
     * A tag with the name of the innermost directive element. It counts as open even when its quotes do not
     * add up; one that another tag cuts off does not, because that one counts.
     */
    private function lexNestedOpen(string $lexeme): void
    {
        $tag    = (new TagReader($this->source))->tagAt($this->cursor);
        $isOpen = !$tag->selfClosing && $tag->endedBy !== '<';
        $top    = array_pop($this->openDirectives);

        if ($top !== null) {
            $this->openDirectives[] = ['tag' => $top['tag'], 'depth' => $top['depth'] + ($isOpen ? 1 : 0), 'line' => $top['line']];
        }

        $this->emitTextUntil($this->cursor + strlen($lexeme));
    }

    private function lexNestedClose(string $lexeme): void
    {
        $top = array_pop($this->openDirectives);

        if ($top === null) {
            $this->emitTextUntil($this->cursor + strlen($lexeme));

            return;
        }

        if ($top['depth'] > 0) {
            $this->openDirectives[] = ['tag' => $top['tag'], 'depth' => $top['depth'] - 1, 'line' => $top['line']];
            $this->emitTextUntil($this->cursor + strlen($lexeme));

            return;
        }

        $this->tokens[] = new Token(type: TokenType::DirectiveClose, value: $top['tag'], line: $this->line, offset: $this->cursor);
        $this->advanceTo($this->cursor + strlen($lexeme));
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
        if ($offset <= $this->cursor) {
            $this->trimNextText = false;

            return;
        }

        $raw                = substr($this->source, $this->cursor, $offset - $this->cursor);
        $text               = $this->trimNextText ? ltrim($raw) : $raw;
        $this->trimNextText = false;

        if ($text !== '') {
            $this->tokens[] = new Token(type: TokenType::Text, value: $text, line: $this->line, offset: $this->cursor);
        }

        $this->advanceTo($offset);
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
