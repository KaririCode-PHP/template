<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

use KaririCode\Template\Core\Lexer\TagOutline;
use KaririCode\Template\Enum\HtmlContext;

/**
 * Follows markup as the tokenizer of the HTML standard does, as far as the
 * escaping of an output depends on it (ADR-005).
 *
 *   text ──"<!--"──▶ comment ──"-->" or "--!>"──▶ text
 *   text ──"<!", "<?", "</" before no letter──▶ comment ──">"──▶ text
 *   text ──"<name"──▶ tag ──name="──▶ value ──quote──▶ tag ──">"──▶ text
 *   tag(script|style) ──">"──▶ script|style ──"</script" or "</style"──▶ tag
 *
 * `<!-->` and `<!--->` are whole comments. In a script, `<!--` escapes what
 * follows up to `-->`: a `<script>` in there takes the next `</script>` for
 * itself. The text of `<title>`, `<textarea>` and the elements like them ends
 * at their end tag, whatever stands before it; until there it is read as
 * markup, so that a script in a code sample still gets JavaScript literals.
 *
 * Preconditions: no text ends inside a mark such as `<!--` or `&quot;` that
 * the next one goes on with; HtmlReading sees to that.
 *
 * Thread-safety: mutable; one instance per template being compiled.
 *
 * Side effects: mutates only its own state.
 *
 * Example:
 *
 *     $html = new HtmlTokenizer();
 *     $html->read('<!--> <a href="');
 *     $html->context(); // HtmlContext::Url
 *
 * ARFA 1.3 P4: Protocol Agnosticism — the syntax of HTML stays inside the HTML adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): one text after another; what a comment of the template
 * does to it is HtmlReading's, and what a condition does EscapeContextDetector's.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#tokenization
 *
 * @internal
 */
final class HtmlTokenizer
{
    private const array URL_ATTRIBUTES = [
        'href', 'src', 'action', 'formaction', 'data', 'poster', 'manifest', 'cite',
        'background', 'longdesc', 'profile', 'codebase', 'classid', 'usemap', 'icon',
        'srcset', 'ping', 'xlink:href',
    ];

    /** ASCII whitespace of the standard. A vertical tab is not part of it. */
    private const string SPACE = " \t\n\r\f";

    private const string NAME_END = '(?=[ \t\n\r\f\/>])';

    private HtmlContext $context = HtmlContext::Text;
    private string $state = 'text';
    private string $quote = '';
    private string $attribute = '';

    /** The name of the last tag, and whether it was an end tag. */
    private string $tag = '';
    private bool $closing = false;

    /** The open element of TagOutline::TEXT_ELEMENTS; empty outside one. */
    private string $textElement = '';

    /** In a script: 1 after `<!--`, 2 after a `<script>` in there, otherwise 0. */
    private int $escaped = 0;

    /** Whether an output would be at the start of the attribute value. */
    private bool $valueStart = false;

    /** The `type` of the `<script>` tag being read; null once an output wrote part of it. */
    private ?string $scriptType = '';

    /** Whether the current `<script>` body is JavaScript or JSON, so its literals are tracked. */
    private bool $scriptIsCode = false;

    /** Where the last text completed the prefix `t:` at the start of an attribute name. */
    private ?int $directive = null;

    private readonly JavaScriptScanner $javaScript;

    /** @param bool $xml no element has a text of its own kind, and a CDATA section is read as markup */
    public function __construct(private readonly bool $xml = false)
    {
        $this->javaScript = new JavaScriptScanner();
    }

    public function __clone()
    {
        $this->javaScript = clone $this->javaScript;
    }

    public function read(string $text): void
    {
        $this->directive = null;
        $i               = 0;

        while ($i < strlen($text)) {
            $element = $this->textElement;
            $end     = $this->endOfElementText($text, $i) ?? strlen($text);
            $part    = substr($text, 0, $end);

            while ($i < $end && $this->textElement === $element) {
                $i = $this->step($part, $i);
            }

            if ($i === $end && $end < strlen($text)) {
                $this->textElement = '';
                $this->enter('text', HtmlContext::Text);
            }
        }
    }

    /** Whether $end, which may be the start of a mark, starts a tag: the next text goes on with its name, so it needs no second reading. */
    public function goesOnFrom(string $end): bool
    {
        return $this->isInText() && preg_match('/<\/?[a-zA-Z][a-zA-Z0-9]*+\z/', $end) === 1;
    }

    /** Whether a tag may start here. */
    public function isInText(): bool
    {
        return $this->state === 'text' && $this->textElement === '';
    }

    /**
     * An output was written here. It may print nothing, so it does not end the start of a value. In a tag it
     * writes attributes, or a part of a name, which is then none that this class knows. The name of the element
     * stays the one that the template shows: in `<script{{ attributes }}>` the output writes no more of it.
     */
    public function valueEmitted(): void
    {
        if ($this->state === 'tagName' || $this->state === 'tag') {
            $this->attribute = '?';
        }

        $this->state = match ($this->state) {
            'beforeValue'             => 'optionalValue',
            'commentStart', 'comment' => 'commentValue',
            'tagName', 'tag'          => 'afterName',
            default                   => $this->state,
        };

        if ($this->readsScriptType()) {
            $this->scriptType = null;
        }

        $this->javaScript->valueEmitted();
    }

    /** An output was written right after `<` or `</`: a tag has started, with a name that nobody knows. */
    public function nameEmitted(): void
    {
        $this->openTag(closing: false);
        $this->tag = '?';
    }

    /** Whether this is a tag, or a value in it, whose name an output began. */
    public function isTagOfOutput(): bool
    {
        return str_starts_with($this->tag, '?')
            && ($this->isInTag() || in_array($this->state, ['beforeValue', 'optionalValue', 'value', 'unquoted'], true));
    }

    public function context(): HtmlContext
    {
        return match (true) {
            $this->context === HtmlContext::Url && !$this->valueStart         => HtmlContext::Attribute,
            $this->context === HtmlContext::UrlUnquoted && !$this->valueStart => HtmlContext::AttrUnquoted,
            default                                                           => $this->context,
        };
    }

    /** Whether an output here is at the start of the URL being written; null outside a URL. */
    public function urlStart(): ?bool
    {
        return in_array($this->context, [HtmlContext::Url, HtmlContext::UrlUnquoted], true) ? $this->valueStart : null;
    }

    public function assumeUrlStart(bool $start): void
    {
        $this->valueStart = $start;
    }

    /** Whether a value without quotes would start here. */
    public function isValueExpected(): bool
    {
        return $this->state === 'beforeValue';
    }

    /** Whether one was expected, and what was written since may have been nothing. */
    public function isValueOptional(): bool
    {
        return $this->state === 'optionalValue';
    }

    /** From here on what is written may be nothing, where a value is expected. */
    public function allowNoValue(): void
    {
        $this->state = $this->state === 'beforeValue' ? 'optionalValue' : $this->state;
    }

    /** Nothing was written where the value may have been: it is still expected. */
    public function expectValue(): void
    {
        $this->state = 'beforeValue';
    }

    /** Something was written where the value may have been missing: what follows without a space belongs to it. */
    public function goOnInValue(): void
    {
        $this->state = 'unquoted';
    }

    /** Whether an output is the last that was written in an open comment. It may have written the dashes before a `>`. */
    public function isAfterCommentValue(): bool
    {
        return $this->state === 'commentValue';
    }

    /** The output wrote no such dashes, so a `>` after it does not end the comment. */
    public function goOnInComment(): void
    {
        $this->state = 'comment';
    }

    /** The offset, in the last text, of the colon of an attribute whose name starts with `t:` in any letter case. */
    public function directiveAt(): ?int
    {
        return $this->directive;
    }

    /** @return 'string'|'template literal'|'regular expression'|null what an output here would sit inside, in JavaScript */
    public function javaScriptEnclosure(): ?string
    {
        return $this->isInJavaScript() ? $this->javaScript->enclosure() : null;
    }

    /** Whether an output here would be part of a tag, but not of a value: a name, or the space between two attributes. */
    public function isInTag(): bool
    {
        return in_array($this->state, ['tagName', 'tag', 'name', 'afterName'], true);
    }

    /** Whether a space here ends something in a tag: a name, or a value without quotes. */
    public function endsAtSpace(): bool
    {
        return $this->isInTag() || $this->state === 'optionalValue' || $this->state === 'unquoted';
    }

    /** What the reading of the text that follows depends on: equal for two tokenizers that read it alike. */
    public function place(): string
    {
        // The type may hold a space, so it comes last.
        $type = $this->scriptType === null ? 'unknown' : "={$this->scriptType}";

        return "{$this->state} {$this->textElement} " . ($this->isTagOfOutput() ? '? ' : '') . match ($this->state) {
            'tagName'                       => ($this->closing ? '/' : '') . $this->tag,
            'tag'                           => "{$this->element()} {$type}",
            'name', 'afterName'             => "{$this->element()} " . strtolower($this->attribute) . " {$type}",
            'beforeValue', 'optionalValue',
            'value', 'unquoted'             => $this->valuePlace() . "{$this->element()} {$type}",
            'script'                        => $this->escaped . $this->scriptPlace(),
            default                         => '', // a text, a style sheet or a comment
        };
    }

    private function valuePlace(): string
    {
        return "{$this->context->name} {$this->quote} " . var_export($this->urlStart(), true) . ($this->readsScriptType() ? ' type ' : ' ') . $this->scriptPlace() . ' ';
    }

    private function scriptPlace(): string
    {
        return $this->isInJavaScript() ? serialize($this->javaScript->place()) : '';
    }

    private function isInJavaScript(): bool
    {
        return match ($this->context) {
            HtmlContext::Script                                          => $this->scriptIsCode,
            HtmlContext::EventHandler, HtmlContext::EventHandlerUnquoted => true,
            default                                                      => false,
        };
    }

    // ── States of the standard's tokenizer, reduced ──────────────────────

    /** Reads on from $i in the current state, and returns how far it came. */
    private function step(string $text, int $i): int
    {
        return match ($this->state) {
            'text'            => $this->inText($text, $i),
            'tagName'         => $this->inTagName($text, $i),
            'tag'             => $this->inTag($text, $i),
            'name'            => $this->inAttributeName($text, $i),
            'afterName'       => $this->afterAttributeName($text, $i),
            'beforeValue'     => $this->beforeValue($text, $i),
            'value'           => $this->inValue($text, $i),
            'unquoted',
            'optionalValue'   => $this->inUnquoted($text, $i),
            'script', 'style' => $this->inRawText($text, $i),
            default           => $this->inComment($text, $i),
        };
    }

    private function inText(string $text, int $i): int
    {
        $i += strcspn($text, '<', $i);

        if ($i === strlen($text)) {
            return $i;
        }

        if ($this->xml && substr($text, $i, 9) === '<![CDATA[') {
            return $i + 9;
        }

        if (preg_match('/\G<\/?(?=[a-zA-Z])/', $text, $m, 0, $i) === 1) {
            $this->openTag(closing: $m[0] === '</');

            return $i + strlen($m[0]);
        }

        if (preg_match('/\G<(?:!--|[!?]|\/(?!>|\z))/', $text, $m, 0, $i) === 1) {
            $this->enter($m[0] === '<!--' ? 'commentStart' : 'bogusComment', HtmlContext::HtmlComment);

            return $i + strlen($m[0]);
        }

        return $i + 1;
    }

    private function inComment(string $text, int $i): int
    {
        $end = match ($this->state) {
            'bogusComment' => '>',
            'commentStart' => '\G-?>|--!?>',
            'commentValue' => '\G-?!?>|--!?>', // the dashes may be the end of the value
            default        => '--!?>',
        };

        if (preg_match('/' . $end . '/', $text, $m, PREG_OFFSET_CAPTURE, $i) !== 1) {
            $this->state = $this->state === 'bogusComment' ? 'bogusComment' : 'comment';

            return strlen($text);
        }

        $this->enter('text', HtmlContext::Text);

        return $m[0][1] + strlen($m[0][0]);
    }

    private function inTagName(string $text, int $i): int
    {
        $length = strcspn($text, self::SPACE . '/>', $i);

        if (!str_ends_with($this->tag, '?')) {
            $this->tag .= strtolower(substr($text, $i, $length));
        }

        if ($i + $length < strlen($text)) {
            $this->state = 'tag';
        }

        return $i + $length;
    }

    /** Before attribute name. */
    private function inTag(string $text, int $i): int
    {
        $i   += strspn($text, self::SPACE . '/', $i);
        $char = $text[$i] ?? '';

        if ($char === '>') {
            $this->closeTag();
        } elseif ($char !== '') {
            $this->attribute = $char;
            $this->state     = 'name';
        }

        return min($i + 1, strlen($text));
    }

    private function inAttributeName(string $text, int $i): int
    {
        $before           = strlen($this->attribute);
        $length           = strcspn($text, self::SPACE . '/>=', $i);
        $this->attribute .= substr($text, $i, $length);

        if ($before === 1 && strncasecmp($this->attribute, 't:', 2) === 0) {
            $this->directive ??= $i;
        }

        match ($text[$i + $length] ?? '') {
            ''      => null,
            '='     => $this->enterValue(),
            '>'     => $this->closeTag(),
            '/'     => $this->state = 'tag',
            default => $this->state = 'afterName',
        };

        return min($i + $length + 1, strlen($text));
    }

    private function afterAttributeName(string $text, int $i): int
    {
        $i += strspn($text, self::SPACE, $i);

        if (($text[$i] ?? '') !== '=') {
            $this->state = $i < strlen($text) ? 'tag' : 'afterName';

            return $i;
        }

        $this->enterValue();

        return $i + 1;
    }

    private function beforeValue(string $text, int $i): int
    {
        $i   += strspn($text, self::SPACE, $i);
        $char = $text[$i] ?? '';

        if ($char === '"' || $char === "'") {
            $this->quote      = $char;
            $this->valueStart = true;
            $this->enter('value', $this->attributeContext(strtolower($this->attribute), $char));

            return $i + 1;
        }

        if ($char === '>') {
            $this->closeTag();

            return $i + 1;
        }

        $this->state = $char === '' ? 'beforeValue' : 'unquoted';

        return $i;
    }

    private function inValue(string $text, int $i): int
    {
        $length = strcspn($text, $this->quote, $i);
        $end    = $i + $length;

        $this->consumeValue(substr($text, $i, $length));

        if ($end === strlen($text)) {
            return $end;
        }

        $this->enter('tag', HtmlContext::Text);

        return $end + 1;
    }

    private function inUnquoted(string $text, int $i): int
    {
        $length      = strcspn($text, self::SPACE . '>', $i);
        $this->state = 'unquoted';

        $this->consumeValue(substr($text, $i, $length));

        if ($i + $length < strlen($text)) {
            $this->enter('tag', HtmlContext::Text);
        }

        return $i + $length;
    }

    /** The text of a script or a style. */
    private function inRawText(string $text, int $i): int
    {
        $end = $this->endOfRawText($text, $i);

        if ($this->state === 'script') {
            $this->javaScript->feed(substr($text, $i, ($end ?? strlen($text)) - $i));
        }

        if ($end === null) {
            return strlen($text);
        }

        $this->openTag(closing: true);

        return $end + 2;
    }

    /** The offset of the end tag of the script or style; null when the text does not hold it. */
    private function endOfRawText(string $text, int $i): ?int
    {
        while (preg_match($this->rawTextMarks(), $text, $m, PREG_OFFSET_CAPTURE, $i) === 1) {
            [$mark, $at] = $m[0];
            $isEndTag    = str_starts_with($mark, '</');

            if ($isEndTag && $this->escaped < 2) {
                return $at;
            }

            $this->escaped = match (true) {
                $mark === '-->' => 0,
                $isEndTag       => 1,
                default         => $this->escaped + 1,
            };
            $i = $at + strlen($mark);
        }

        return null;
    }

    /** @return non-empty-string what ends the text of the element, or changes what ends it */
    private function rawTextMarks(): string
    {
        $endTag = '<\/' . $this->state . self::NAME_END;

        return match (true) {
            $this->state !== 'script' => "/{$endTag}/i",
            $this->escaped === 0      => "/{$endTag}|<!(?=--)/i", // the dashes count for a `-->` too
            $this->escaped === 1      => "/{$endTag}|-->|<script" . self::NAME_END . '/i',
            default                   => "/{$endTag}|-->/i",
        };
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** The offset of the end tag of the open `<textarea>` or element like it; null outside one, or without the tag. */
    private function endOfElementText(string $text, int $i): ?int
    {
        return $this->textElement !== ''
            && preg_match('/<\/' . $this->textElement . self::NAME_END . '/i', $text, $m, PREG_OFFSET_CAPTURE, $i) === 1
                ? $m[0][1]
                : null;
    }

    private function openTag(bool $closing): void
    {
        $this->tag        = '';
        $this->closing    = $closing;
        $this->attribute  = '';
        $this->scriptType = '';
        $this->enter('tagName', HtmlContext::Text);
    }

    private function closeTag(): void
    {
        $element         = $this->element();
        $this->attribute = '';

        if ($element === 'script' || $element === 'style') {
            $this->scriptIsCode = $element === 'script' && self::runsAsCode($this->scriptType);
            $this->escaped      = 0;
            $this->javaScript->reset();
            $this->enter($element, $element === 'script' ? HtmlContext::Script : HtmlContext::Style);

            return;
        }

        if ($this->textElement === '') {
            $this->textElement = $element;
        }

        $this->enter('text', HtmlContext::Text);
    }

    /** The element that the tag opens, when HTML reads its text in a way of its own; otherwise empty. */
    private function element(): string
    {
        $isKnown = !$this->closing && !$this->xml
            && in_array($this->tag, ['script', 'style', ...TagOutline::TEXT_ELEMENTS], true);

        return $isKnown ? $this->tag : '';
    }

    /** Enter "before attribute value": an output here is an unquoted value start. */
    private function enterValue(): void
    {
        $this->quote      = '';
        $this->valueStart = true;
        $this->javaScript->reset();
        $this->enter('beforeValue', $this->attributeContext(strtolower($this->attribute), ''));
    }

    /**
     * Literal text of an attribute value. Only text the URL parser keeps ends the value start:
     * it strips leading C0 controls and spaces, written plainly or as references.
     */
    private function consumeValue(string $value): void
    {
        $value = self::decoded($value);

        if (trim($value, "\x00..\x20") !== '') {
            $this->valueStart = false;
        }

        if ($this->context === HtmlContext::EventHandler || $this->context === HtmlContext::EventHandlerUnquoted) {
            $this->javaScript->feed($value);
        } elseif ($this->scriptType !== null && $this->readsScriptType()) {
            $this->scriptType .= $value;
        }
    }

    private function readsScriptType(): bool
    {
        return !$this->closing && $this->tag === 'script' && strtolower($this->attribute) === 'type'
            && in_array($this->state, ['beforeValue', 'optionalValue', 'value', 'unquoted'], true);
    }

    private function enter(string $state, HtmlContext $context): void
    {
        $this->state   = $state;
        $this->context = $context;
    }

    private function attributeContext(string $name, string $quote): HtmlContext
    {
        $isUrl = in_array($name, self::URL_ATTRIBUTES, true);

        return match (true) {
            str_starts_with($name, 'on') => $quote === '' ? HtmlContext::EventHandlerUnquoted : HtmlContext::EventHandler,
            $name === 'style'            => HtmlContext::Style,
            $name === 'srcdoc'           => HtmlContext::SrcDoc,
            $isUrl && $quote === ''      => HtmlContext::UrlUnquoted,
            $isUrl                       => HtmlContext::Url,
            $quote === ''                => HtmlContext::AttrUnquoted,
            default                      => HtmlContext::Attribute,
        };
    }

    /**
     * Whether a `<script>` body runs as JavaScript or is read as JSON: any type but a data
     * block's (WHATWG HTML §4.12.1); a type an output wrote counts as code.
     */
    private static function runsAsCode(?string $type): bool
    {
        if ($type === null) {
            return true;
        }

        $type = strtolower(trim($type));

        return $type === '' || in_array($type, ['module', 'importmap', 'speculationrules'], true)
            || preg_match('/javascript|ecmascript|jscript|livescript|json/', $type) === 1;
    }

    /**
     * Attribute text as the parser hands it on: character references decoded, including `&quot` and
     * numeric ones without the semicolon, and those to control characters, which PHP leaves alone.
     */
    private static function decoded(string $value): string
    {
        if (!str_contains($value, '&')) {
            return $value;
        }

        $value = (string) preg_replace_callback(
            '/&#(?:0*+([1-9]|[12][0-9]|3[01])(?![0-9])|[xX]0*+(1?[0-9a-fA-F])(?![0-9a-fA-F]));?+/',
            static fn(array $m): string => chr($m[1] === '' ? (int) hexdec($m[2]) : (int) $m[1]),
            $value,
        );
        $value = (string) preg_replace(
            ['/&(#[0-9]++|#[xX][0-9a-fA-F]++)(?!;)/', '/&(quot|QUOT)(?![0-9a-zA-Z=;])/'],
            '&$1;',
            $value,
        );

        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
