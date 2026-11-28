<?php

declare(strict_types=1);

namespace KaririCode\Template\Security;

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
 * Preconditions: literal text is fed in document order, and markValueEmitted() is called
 * after each output.
 *
 * Side effects: mutates only its own state.
 *
 * Example:
 *
 *     $detector = new EscapeContextDetector();
 *     $detector->process('<a href="');
 *     $detector->currentContext(); // HtmlContext::Url
 *
 * ARFA 1.3 P4: Protocol Agnosticism — HTML encoding decisions confined to the HTML adapter.
 *
 * Spec V4.3.3 §28 #14 (Type Safety over Runtime Checks): contexts are resolved at compile time, not per render.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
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
    private bool $valueStart = false;

    public function currentContext(): HtmlContext
    {
        return match (true) {
            $this->context === HtmlContext::Url && !$this->valueStart         => HtmlContext::Attribute,
            $this->context === HtmlContext::UrlUnquoted && !$this->valueStart => HtmlContext::AttrUnquoted,
            default                                                           => $this->context,
        };
    }

    /** An output expression was emitted: later output in the same value is no longer at its start. */
    public function markValueEmitted(): void
    {
        $this->valueStart = false;

        if ($this->state === 'beforeValue') {
            $this->state = 'unquoted';
        }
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
        $length = strlen($text);
        $i      = 0;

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

        $this->valueStart = false;
        $this->state      = 'unquoted';

        return $i + 1;
    }

    private function inValue(string $text, int $i): int
    {
        if ($text[$i] === $this->quote) {
            $this->enter('tag', HtmlContext::Text);
        } else {
            $this->valueStart = false;
        }

        return $i + 1;
    }

    private function inUnquoted(string $text, int $i): int
    {
        $char = $text[$i];

        if ($char === '>') {
            $this->closeTag();
        } elseif (ctype_space($char)) {
            $this->enter('tag', HtmlContext::Text);
        } else {
            $this->valueStart = false;
        }

        return $i + 1;
    }

    private function inRawText(string $text, int $i): int
    {
        if (preg_match('/\G<\/' . $this->state . '(?=[\s>\/])/i', $text, $m, 0, $i) === 1) {
            $this->rawTextTag = '';
            $this->enter('tag', HtmlContext::Text);

            return $i + strlen($m[0]);
        }

        return $i + 1;
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** Enter "before attribute value": an output here is an unquoted value start. */
    private function enterValue(): void
    {
        $this->valueStart = true;
        $this->enter('beforeValue', $this->attributeContext(strtolower($this->attribute), ''));
    }

    private function closeTag(): void
    {
        $this->attribute = '';

        if ($this->rawTextTag === '') {
            $this->enter('text', HtmlContext::Text);

            return;
        }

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
            str_starts_with($name, 'on') => HtmlContext::EventHandler,
            $name === 'style'            => HtmlContext::Style,
            $isUrl && $quote === ''      => HtmlContext::UrlUnquoted,
            $isUrl                       => HtmlContext::Url,
            $quote === ''                => HtmlContext::AttrUnquoted,
            default                      => HtmlContext::Attribute,
        };
    }
}
