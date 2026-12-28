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

    private const string DIRECTIVE = 't:(?:if|foreach|class)\s*=';

    private const array CLOSERS = ['{{' => '}}', '{!!' => '!!}', '{%' => '%}', '{#' => '#}'];

    private string $source = '';
    private int $length = 0;
    private int $cursor = 0;
    private int $line = 1;
    /** @var list<Token> */
    private array $tokens = [];
    private bool $trimNextText = false;
    /** @var list<array{tag: string, depth: int, line: int}> */
    private array $openDirectives = [];
    /** @var list<int> */
    private array $directiveOffsets = [];
    private int $directiveIndex = 0;

    /**
     * @return list<Token>
     *
     * @throws TokenizationException on unclosed delimiters, malformed tags or tags too long for PCRE
     * @throws SyntaxException       on unclosed directive elements
     */
    public function tokenize(string $source): array
    {
        $this->source           = $source;
        $this->length           = strlen($source);
        $this->cursor           = 0;
        $this->line             = 1;
        $this->tokens           = [];
        $this->trimNextText     = false;
        $this->openDirectives   = [];
        $this->directiveOffsets = $this->scanDirectiveOffsets();
        $this->directiveIndex   = 0;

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

        if (preg_match('/\{(?:\{|!!|%|#)/', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1) {
            $best = ['delimiter', $m[0][1], $m[0][0]];
        }

        if (preg_match('/<\/?x-[a-zA-Z0-9]/', $this->source, $m, PREG_OFFSET_CAPTURE, $this->cursor) === 1
            && $m[0][1] < $best[1]
        ) {
            $best = ['component', $m[0][1], ''];
        }

        $directive = $this->nextDirectiveOffset();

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

    /**
     * @return list<int> offsets of opening tags that carry a t:* directive
     *
     * @throws TokenizationException when PCRE gives up on a tag
     */
    private function scanDirectiveOffsets(): array
    {
        if (!str_contains($this->source, 't:')) {
            return [];
        }

        $pattern = '/<[a-zA-Z][a-zA-Z0-9-]*(?=(?:\s++(?!' . self::DIRECTIVE . ')' . self::ATTRIBUTE . ')*+\s++' . self::DIRECTIVE . ')/';

        if (preg_match_all($pattern, $this->source, $m, PREG_OFFSET_CAPTURE) === false) {
            throw TokenizationException::tagTooLong(0);
        }

        return array_map(static fn(array $hit): int => $hit[1], $m[0]);
    }

    private function nextDirectiveOffset(): ?int
    {
        while (isset($this->directiveOffsets[$this->directiveIndex])
            && $this->directiveOffsets[$this->directiveIndex] < $this->cursor
        ) {
            ++$this->directiveIndex;
        }

        return $this->directiveOffsets[$this->directiveIndex] ?? null;
    }

    // ── Delimiters ───────────────────────────────────────────────────────

    private function lexDelimiter(string $opener): void
    {
        $line       = $this->line;
        $closer     = self::CLOSERS[$opener];
        $innerStart = $this->cursor + strlen($opener);
        $end        = $opener === '{#'
            ? strpos($this->source, '#}', $innerStart)
            : $this->findCloser($innerStart, $closer);

        if ($end === false) {
            throw TokenizationException::unclosedDelimiter($opener, $line);
        }

        [$inner, $trimNext] = $this->stripTrimMarkers(substr($this->source, $innerStart, $end - $innerStart));
        $type               = match ($opener) {
            '{{'    => TokenType::Output,
            '{!!'   => TokenType::RawOutput,
            '{%'    => TokenType::Tag,
            default => TokenType::Comment,
        };

        $this->advanceTo($end + strlen($closer));

        if ($type === TokenType::Tag && $inner === 'verbatim') {
            $this->lexVerbatim($line);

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

    /** Find the closing delimiter, skipping quoted strings and balanced braces. */
    private function findCloser(int $from, string $closer): int|false
    {
        $depth = 0;

        for ($i = $from; $i < $this->length; ++$i) {
            $char = $this->source[$i];

            if ($char === '"' || $char === "'") {
                $i = $this->closingQuote($i + 1, $char);

                continue;
            }

            if ($depth === 0 && substr_compare($this->source, $closer, $i, strlen($closer)) === 0) {
                return $i;
            }

            $depth += match (true) {
                $char === '{'                => 1,
                $char === '}' && $depth > 0 => -1,
                default                      => 0,
            };
        }

        return false;
    }

    /** Offset of the quote that closes a string opened before $from, or the source length if none does. */
    private function closingQuote(int $from, string $quote): int
    {
        for ($i = $from; $i < $this->length; ++$i) {
            if ($this->source[$i] === '\\') {
                ++$i;
            } elseif ($this->source[$i] === $quote) {
                return $i;
            }
        }

        return $this->length;
    }

    private function lexVerbatim(int $line): void
    {
        $found = preg_match(
            '/\{%-?\s*endverbatim\s*-?%\}/',
            $this->source,
            $m,
            PREG_OFFSET_CAPTURE,
            $this->cursor,
        );

        if ($found !== 1) {
            throw SyntaxException::unclosedBlock('verbatim', $line);
        }

        $content = substr($this->source, $this->cursor, $m[0][1] - $this->cursor);

        if ($content !== '') {
            $this->tokens[] = new Token(type: TokenType::Text, value: $content, line: $this->line, offset: $this->cursor);
        }

        $this->advanceTo($m[0][1] + strlen($m[0][0]));
        $this->skipNewline();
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

    private function lexDirectiveTag(): void
    {
        $pattern = '/\G<([a-zA-Z][a-zA-Z0-9-]*)(' . self::ATTRIBUTES . ')\s*(\/?)>/';
        $m       = $this->tagAtCursor($pattern);

        if ($m === null) {
            $this->emitTextUntil($this->cursor + 1);

            return;
        }

        $tag        = strtolower($m[1]);
        $directives = [];
        $attributes = preg_replace_callback(
            '/\s+t:(if|foreach|class)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/',
            static function (array $d) use (&$directives): string {
                $directives[$d[1]] = $d[2] ?? $d[3] ?? '';

                return '';
            },
            $m[2],
            flags: PREG_UNMATCHED_AS_NULL,
        ) ?? throw TokenizationException::tagTooLong($this->line);

        $selfClosing = $m[3] === '/';
        $void        = in_array($tag, self::VOID_ELEMENTS, true);
        $line        = $this->line;

        $this->tokens[] = new Token(type: TokenType::DirectiveOpen, value: $tag, line: $line, offset: $this->cursor, meta: [
            'directives'  => $directives,
            'markup'      => $attributes,
            'selfClosing' => $selfClosing,
            'void'        => $void,
        ]);
        $this->advanceTo($this->cursor + strlen($m[0]));

        if (!$selfClosing && !$void) {
            $this->openDirectives[] = ['tag' => $tag, 'depth' => 0, 'line' => $line];
        }
    }

    /**
     * @param non-empty-string $pattern
     *
     * @return array<string>|null the match of $pattern at the cursor, null when there is none
     *
     * @throws TokenizationException when PCRE gives up, so that no directive is ever left as text
     */
    private function tagAtCursor(string $pattern): ?array
    {
        return match (preg_match($pattern, $this->source, $m, 0, $this->cursor)) {
            1     => $m,
            0     => null,
            false => throw TokenizationException::tagTooLong($this->line),
        };
    }

    private function lexNestedOpen(string $lexeme): void
    {
        $pattern = '/\G<[a-zA-Z][a-zA-Z0-9-]*' . self::ATTRIBUTES . '\s*(\/?)>/';
        $tag     = $this->tagAtCursor($pattern);
        $isOpen  = $tag !== null && $tag[1] !== '/';

        $top = array_pop($this->openDirectives);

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

        $this->tokens[$last] = new Token(type: TokenType::Text, value: $trimmed, line: $previous->line, offset: $previous->offset);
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
            $this->line += substr_count($this->source, "\n", $this->cursor, $offset - $this->cursor);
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
            $last = count($merged) - 1;

            if ($last >= 0 && $token->type === TokenType::Text && $merged[$last]->type === TokenType::Text) {
                $previous = $merged[$last];
                array_pop($merged);
                $merged[] = new Token(type: TokenType::Text, value: $previous->value . $token->value, line: $previous->line, offset: $previous->offset);

                continue;
            }

            $merged[] = $token;
        }

        return $merged;
    }
}
