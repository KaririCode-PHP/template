<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

use KaririCode\Template\Enum\HtmlContext;

/**
 * Tracks the HTML context of the template stream at compile time (ADR-005).
 *
 * HtmlCodeGenerator feeds every literal text fragment through process() and
 * asks currentContext() before emitting an output expression. States:
 *
 *   text ──"<!--"──▶ comment ──"-->"──▶ text
 *   text ──"<name"──▶ tag ──name="──▶ value ──quote──▶ tag ──">"──▶ text
 *   tag(script|style) ──">"──▶ script|style ──"</script|</style"──▶ text
 *
 * URL attributes (href, src, action, …) report HtmlContext::Url (or
 * UrlUnquoted) only while the output is at the start of the attribute value
 * — the position where a `javascript:` scheme could be injected; later
 * segments of the same value are plain attribute text (same rule as Latte's
 * checkUrl). Attribute names may span several literal fragments.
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
    private const array URL_ATTRIBUTES = [
        'href', 'src', 'action', 'formaction', 'data', 'poster', 'manifest', 'cite',
        'background', 'longdesc', 'profile', 'codebase', 'classid', 'usemap', 'icon',
        'srcset', 'ping', 'xlink:href',
    ];

    private HtmlContext $context = HtmlContext::Text;
    private string $state = 'text';
    private string $quote = '';
    private string $attribute = '';
    private string $rawTextTag = '';

    /** Whether an output would be at the start of the attribute value; null when only the render can tell. */
    private ?bool $valueStart = false;

    /** The `type` of the `<script>` tag being read; null once an output wrote part of it. */
    private ?string $scriptType = '';

    /** Whether the current `<script>` body is JavaScript or JSON, so its literals are tracked. */
    private bool $scriptIsCode = false;

    private readonly JavaScriptScanner $javaScript;

    /** Where the last text completed the prefix `t:` at the start of an attribute name. */
    private ?int $directive = null;

    public function __construct()
    {
        $this->javaScript = new JavaScriptScanner();
    }

    public function __clone()
    {
        $this->javaScript = clone $this->javaScript;
    }

    public function currentContext(): HtmlContext
    {
        return match (true) {
            $this->context === HtmlContext::Url && $this->valueStart === false         => HtmlContext::Attribute,
            $this->context === HtmlContext::UrlUnquoted && $this->valueStart === false => HtmlContext::AttrUnquoted,
            default                                                                    => $this->context,
        };
    }

    /** Whether an output here is at the start of a URL value: null when only the render can tell, false outside URLs. */
    public function urlStart(): ?bool
    {
        return in_array($this->context, [HtmlContext::Url, HtmlContext::UrlUnquoted], true) ? $this->valueStart : false;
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
        $this->valueStart = $start;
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
        $last = $ends[0];

        foreach ($ends as $end) {
            $moved = $end->place() !== $before->place() || $end->javaScript != $before->javaScript;

            if ($end->caution() > $last->caution() || ($moved && $end->caution() === $last->caution())) {
                $last = $end;
            }
        }

        $here  = array_values(array_filter($ends, static fn(self $end): bool => $end->place() === $last->place()));
        $start = $here[0]->valueStart;
        $next  = clone $last;

        $next->valueStart = array_all($here, static fn(self $end): bool => $end->valueStart === $start) ? $start : null;
        $next->scriptType = array_all($here, static fn(self $end): bool => $end->scriptType === $last->scriptType) ? $last->scriptType : null;

        return $next;
    }

    /** @return list<mixed> the position in the markup, as far as the escaping of an output depends on it */
    private function place(): array
    {
        return [
            $this->context,
            $this->state === 'beforeValue' ? 'unquoted' : $this->state,
            $this->state === 'value' ? $this->quote : '',
            $this->isInAttribute() ? strtolower($this->attribute) : '',
            $this->rawTextTag,
            $this->scriptIsCode,
        ];
    }

    /** Which rule wins where parts end in different attributes: the higher one is the safer guess. */
    private function caution(): int
    {
        return match ($this->isInAttribute() ? $this->attributeContext(strtolower($this->attribute), '"') : HtmlContext::Text) {
            HtmlContext::EventHandler => 4,
            HtmlContext::Url          => 3,
            HtmlContext::SrcDoc       => 2,
            HtmlContext::Style        => 1,
            default                   => 0,
        };
    }

    private function isInAttribute(): bool
    {
        return in_array($this->state, ['name', 'afterName', 'beforeValue', 'value', 'unquoted'], true);
    }

    /**
     * What an output here would sit inside, in JavaScript: 'string', 'template literal' or
     * 'regular expression'; null outside JavaScript or in code position.
     *
     * @return 'string'|'template literal'|'regular expression'|null
     */
    public function javaScriptEnclosure(): ?string
    {
        $tracked = match ($this->context) {
            HtmlContext::Script                                          => $this->scriptIsCode,
            HtmlContext::EventHandler, HtmlContext::EventHandlerUnquoted => true,
            default                                                      => false,
        };

        return $tracked ? $this->javaScript->enclosure() : null;
    }

    /**
     * An output expression was emitted. It may print nothing, so a following output with no
     * literal text between them still counts as the value start.
     */
    public function markValueEmitted(): void
    {
        if ($this->state === 'beforeValue') {
            $this->state = 'unquoted';
        }

        if ($this->readsScriptType()) {
            $this->scriptType = null;
        }

        $this->javaScript->valueEmitted();
    }

    public function reset(): void
    {
        $this->context    = HtmlContext::Text;
        $this->state      = 'text';
        $this->quote      = '';
        $this->attribute  = '';
        $this->rawTextTag = '';
        $this->valueStart = false;
    }

    public function process(string $text): void
    {
        $length          = strlen($text);
        $i               = 0;
        $this->directive = null;

        while ($i < $length) {
            $i = match ($this->state) {
                'text'        => $this->inText($text, $i),
                'comment'     => $this->inComment($text, $i),
                'tag'         => $this->inTag($text, $i),
                'name'        => $this->inAttributeName($text, $i),
                'afterName'   => $this->afterAttributeName($text, $i),
                'beforeValue' => $this->beforeValue($text, $i),
                'value'       => $this->inValue($text, $i),
                'unquoted'    => $this->inUnquoted($text, $i),
                default       => $this->inRawText($text, $i),
            };
        }
    }

    // ── States (WHATWG tokenizer, reduced) ───────────────────────────────

    private function inText(string $text, int $i): int
    {
        if (substr_compare($text, '<!--', $i, 4) === 0) {
            $this->enter('comment', HtmlContext::HtmlComment);

            return $i + 4;
        }

        if (preg_match('/\G<(\/?)([a-zA-Z][a-zA-Z0-9:-]*)/', $text, $m, 0, $i) === 1) {
            $tag              = strtolower($m[2]);
            $this->rawTextTag = $m[1] === '' && in_array($tag, ['script', 'style'], true) ? $tag : '';
            $this->scriptType = '';
            $this->enter('tag', HtmlContext::Text);

            return $i + strlen($m[0]);
        }

        return $i + 1;
    }

    private function inComment(string $text, int $i): int
    {
        if (substr_compare($text, '-->', $i, 3) === 0) {
            $this->enter('text', HtmlContext::Text);

            return $i + 3;
        }

        return $i + 1;
    }

    /** Before attribute name. */
    private function inTag(string $text, int $i): int
    {
        $char = $text[$i];

        if ($char === '>') {
            $this->closeTag();
        } elseif (!ctype_space($char) && $char !== '/') {
            $this->attribute = $char;
            $this->state     = 'name';
        }

        return $i + 1;
    }

    private function inAttributeName(string $text, int $i): int
    {
        $char = $text[$i];

        match (true) {
            $char === '='      => $this->enterValue(),
            $char === '>'      => $this->closeTag(),
            ctype_space($char) => $this->state = 'afterName',
            $char === '/'      => $this->state = 'tag',
            default            => $this->attribute .= $char,
        };

        if ($char === ':' && strcasecmp($this->attribute, 't:') === 0) {
            $this->directive ??= $i;
        }

        return $i + 1;
    }

    private function afterAttributeName(string $text, int $i): int
    {
        $char = $text[$i];

        if ($char === '=') {
            $this->enterValue();
        } elseif ($char === '>') {
            $this->closeTag();
        } elseif ($char === '/') {
            $this->state = 'tag';
        } elseif (!ctype_space($char)) {
            $this->attribute = $char;
            $this->state     = 'name';
        }

        return $i + 1;
    }

    private function beforeValue(string $text, int $i): int
    {
        $char = $text[$i];

        if (ctype_space($char)) {
            return $i + 1;
        }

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

        $this->state = 'unquoted';

        return $i;
    }

    private function inValue(string $text, int $i): int
    {
        $end  = strpos($text, $this->quote, $i);
        $stop = $end === false ? strlen($text) : $end;

        $this->consumeValue(substr($text, $i, $stop - $i));

        if ($end === false) {
            return $stop;
        }

        $this->enter('tag', HtmlContext::Text);

        return $end + 1;
    }

    private function inUnquoted(string $text, int $i): int
    {
        $length = strcspn($text, " \t\n\r\v\f>", $i);

        if ($length > 0) {
            $this->consumeValue(substr($text, $i, $length));

            return $i + $length;
        }

        if ($text[$i] === '>') {
            $this->closeTag();
        } else {
            $this->enter('tag', HtmlContext::Text);
        }

        return $i + 1;
    }

    private function inRawText(string $text, int $i): int
    {
        $found = preg_match('/<\/' . $this->state . '(?=[\s>\/])/i', $text, $m, PREG_OFFSET_CAPTURE, $i);
        $end   = $found === 1 ? $m[0][1] : strlen($text);

        if ($this->state === 'script') {
            $this->javaScript->feed(substr($text, $i, $end - $i));
        }

        if ($found !== 1) {
            return $end;
        }

        $this->enter('tag', HtmlContext::Text);

        return $end + strlen($m[0][0]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** Enter "before attribute value": an output here is an unquoted value start. */
    private function enterValue(): void
    {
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
        if (trim(self::decoded($value), "\x00..\x20") !== '') {
            $this->valueStart = false;
        }

        if ($this->context === HtmlContext::EventHandler || $this->context === HtmlContext::EventHandlerUnquoted) {
            $this->javaScript->feed(self::decoded($value));
        } elseif ($this->scriptType !== null && $this->readsScriptType()) {
            $this->scriptType .= $value;
        }
    }

    private function readsScriptType(): bool
    {
        return $this->rawTextTag === 'script' && strtolower($this->attribute) === 'type'
            && in_array($this->state, ['beforeValue', 'value', 'unquoted'], true);
    }

    private function closeTag(): void
    {
        $this->attribute = '';

        if ($this->rawTextTag === '') {
            $this->enter('text', HtmlContext::Text);

            return;
        }

        $this->scriptIsCode = $this->rawTextTag === 'script' && self::runsAsCode($this->scriptType);
        $this->javaScript->reset();
        $this->enter($this->rawTextTag, $this->rawTextTag === 'script' ? HtmlContext::Script : HtmlContext::Style);
        $this->rawTextTag = '';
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
     * Attribute text as the parser hands it on: character references decoded, including numeric
     * ones and `&quot` without the semicolon, which the HTML parser also decodes.
     */
    private static function decoded(string $value): string
    {
        $value = (string) preg_replace(
            ['/&(#[0-9]++|#[xX][0-9a-fA-F]++)(?!;)/', '/&(quot|QUOT)(?![0-9a-zA-Z=;])/'],
            '&$1;',
            $value,
        );

        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
