<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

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
 * the next one goes on with; EscapeContextDetector sees to that.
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
 * Spec V4.3.3 §28 #1 (Single Responsibility): one text after another; what a condition or a comment
 * of the template does to it is EscapeContextDetector's.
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

    /** Elements whose text holds no tag but their own end tag; `<noscript>` where scripts run. */
    private const array TEXT_ELEMENTS = ['title', 'textarea', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript'];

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

    /** The open element of TEXT_ELEMENTS; empty outside one. */
    private string $textElement = '';

    /** In a script: 1 after `<!--`, 2 after a `<script>` in there, otherwise 0. */
    private int $escaped = 0;

    /** Whether an output would be at the start of the attribute value; null when only the render can tell. */
    private ?bool $valueStart = false;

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

    /** An output was written here. It may print nothing, so it does not end the start of a value. */
    public function valueEmitted(): void
    {
        $this->state = match ($this->state) {
            'beforeValue'             => 'unquoted',
            'commentStart', 'comment' => 'commentValue',
            default                   => $this->state,
        };

        if ($this->state === 'tagName') {
            $this->tag .= '?'; // a name that an output is a part of is none that this class knows
        }

        if ($this->readsScriptType()) {
            $this->scriptType = null;
        }

        $this->javaScript->valueEmitted();
    }

    public function context(): HtmlContext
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

    /** From here on $start holds: true, or null when only the render can tell. */
    public function assumeUrlStart(?bool $start): void
    {
        $this->valueStart = $start;
    }

    /** The offset, in the last text, of the colon of an attribute whose name starts with `t:` in any letter case. */
    public function directiveAt(): ?int
    {
        return $this->directive;
    }

    /** @return 'string'|'template literal'|'regular expression'|null what an output here would sit inside, in JavaScript */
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
     * Where the markup goes on after one of several parts: see EscapeContextDetector::afterOneOf().
     *
     * @param non-empty-list<self> $ends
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
        $next->scriptType = array_all($ends, static fn(self $end): bool => $end->scriptType === $last->scriptType) ? $last->scriptType : null;

        return $next;
    }

    /** @return list<mixed> the position in the markup, as far as the escaping of an output depends on it */
    private function place(): array
    {
        return [
            $this->context,
            match ($this->state) {
                'beforeValue'                  => 'unquoted',
                'commentStart', 'commentValue' => 'comment',
                'tagName'                      => 'tag',
                default                        => $this->state,
            },
            $this->state === 'value' ? $this->quote : '',
            $this->isInAttribute() ? strtolower($this->attribute) : '',
            $this->isInAttribute() || in_array($this->state, ['tagName', 'tag'], true) ? [$this->tag, $this->closing] : [],
            $this->textElement,
            $this->escaped,
            $this->scriptIsCode,
        ];
    }

    /** Which rule wins where parts end in different attributes or scripts: the higher one is the safer guess. */
    private function caution(): int
    {
        if ($this->state === 'script' && $this->scriptIsCode) {
            return 5;
        }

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
            'unquoted'        => $this->inUnquoted($text, $i),
            'script', 'style' => $this->inRawText($text, $i),
            default           => $this->inComment($text, $i),
        };
    }

    private function inText(string $text, int $i): int
    {
        $i += strcspn($text, '<', $i);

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

        return min($i + 1, strlen($text));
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
        $length     = strcspn($text, self::SPACE . '/>', $i);
        $this->tag .= strtolower(substr($text, $i, $length));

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
        $length = strcspn($text, self::SPACE . '>', $i);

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
        $element         = $this->closing || $this->xml ? '' : $this->tag;
        $this->attribute = '';

        if ($element === 'script' || $element === 'style') {
            $this->scriptIsCode = $element === 'script' && self::runsAsCode($this->scriptType);
            $this->escaped      = 0;
            $this->javaScript->reset();
            $this->enter($element, $element === 'script' ? HtmlContext::Script : HtmlContext::Style);

            return;
        }

        if ($this->textElement === '' && in_array($element, self::TEXT_ELEMENTS, true)) {
            $this->textElement = $element;
        }

        $this->enter('text', HtmlContext::Text);
    }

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
            && in_array($this->state, ['beforeValue', 'value', 'unquoted'], true);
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
