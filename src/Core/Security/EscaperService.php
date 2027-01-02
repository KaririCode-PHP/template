<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\ValueObject\SafeString;

/**
 * Context-aware output escaping (ADR-005).
 *
 * phpEscapeExpression() returns self-contained PHP that the HTML generator
 * inlines around each output expression; escape() is the runtime entry
 * point used by the `e`/`escape` filter.
 *
 *   Text, HtmlComment → htmlspecialchars; SafeString passes through
 *   Attribute         → htmlspecialchars(ENT_HTML5)
 *   AttrUnquoted      → &#x..; for every non [A-Za-z0-9,.-_] code point
 *   Script            → json_encode with JSON_HEX_* (produces a JS literal);
 *                       a part without a JSON form, such as NAN, is null
 *   EventHandler      → the JS literal, then attribute escaping: the HTML
 *                       parser decodes the value before the script engine
 *                       reads it, so quotes and spaces must stay encoded
 *   EventHandlerUnquoted → the JS literal, then unquoted-attribute escaping
 *   Style             → CSS \XXXXXX escapes per code point
 *   Url (value start) → scheme allow-list (http, https, mailto, tel, ftp, sms,
 *                       relative), then attribute escaping — never rawurlencode
 *                       of a whole URL, which would break every link. The end
 *                       of a scheme, such as `:x` or `-word:x`, is refused too:
 *                       the output before it may have written the start
 *   UrlUnquoted       → same allow-list, then unquoted-attribute escaping
 *   SrcDoc            → text escaping, then unquoted-attribute escaping: the
 *                       decoded value is parsed again as an HTML document
 *
 * escapeForContext() applies the same rules at run time.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Security\EscaperService;
 * use KaririCode\Template\Enum\EscapeStrategy;
 * use KaririCode\Template\Enum\HtmlContext;
 *
 * $escaper = new EscaperService();
 *
 * assert($escaper->escape('<b>', EscapeStrategy::Html) === '&lt;b&gt;');
 * assert($escaper->escapeForContext('javascript:alert(1)', HtmlContext::Url) === '');
 * assert($escaper->escapeForContext('/orders?id=7', HtmlContext::Url) === '/orders?id=7');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — encoding per output context at the edge.
 *
 * Spec V4.3.3 §28 #14 (Type Safety over Runtime Checks): code-point escaping, never byte-wise.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
 *
 * @api
 */
final class EscaperService
{
    // Preserve punctuation only for complete decimal numbers and hex colors.
    private const string CSS = '/\A(?:-?(?:[0-9]++(?:\.[0-9]++)?|\.[0-9]++)|#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8}))\z(*SKIP)(*F)|[^a-zA-Z0-9]/u';

    private const string SAFE_URL = '(static function (mixed $url, bool $unquoted = false): string {'
        . ' $url = is_array($url) ? \'\' : (string) $url;'
        . ' $probe = strtolower((string) preg_replace(\'/[\x00-\x20]+/\', \'\', $url));'
        . ' if (preg_match(\'/^[a-z0-9+.\-]*:/\', $probe) === 1'
        . ' && preg_match(\'/^(?:https?|mailto|tel|ftp|sms):/\', $probe) !== 1) { return \'\'; }'
        . ' return $unquoted ? (string) preg_replace_callback(\'/[^a-zA-Z0-9,.\-_]/u\','
        . ' static fn(array $m): string => \'&#x\' . dechex(mb_ord($m[0], \'UTF-8\')) . \';\', mb_scrub($url, \'UTF-8\'))'
        . ' : htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, \'UTF-8\'); })';

    private const string JSON_FLAGS = 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT'
        . ' | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE';

    /** The flags of JSON_FLAGS, for run-time escaping. */
    private const int JSON = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * Whether a value escaped for $context stays what it is, one value, at each of $places too: for an output
     * whose place only the render knows.
     */
    public static function isSafeAt(HtmlContext $context, HtmlContext ...$places): bool
    {
        $text   = [HtmlContext::Text, HtmlContext::HtmlComment];
        $quoted = [...$text, HtmlContext::Attribute];
        $bare   = [...$quoted, HtmlContext::AttrUnquoted];
        $others = match ($context) {
            HtmlContext::Text, HtmlContext::HtmlComment, HtmlContext::Attribute, HtmlContext::Script => $text,
            HtmlContext::AttrUnquoted, HtmlContext::Url                                              => $quoted,
            HtmlContext::EventHandler                                                                => [...$quoted, HtmlContext::Url, HtmlContext::SrcDoc],
            HtmlContext::SrcDoc                                                                      => $bare,
            HtmlContext::UrlUnquoted                                                                 => [...$bare, HtmlContext::Url],
            HtmlContext::Style                                                                       => [...$bare, HtmlContext::Url, HtmlContext::UrlUnquoted, HtmlContext::SrcDoc],
            HtmlContext::EventHandlerUnquoted                                                        => [...$bare, HtmlContext::Url, HtmlContext::UrlUnquoted, HtmlContext::SrcDoc, HtmlContext::EventHandler],
        };

        return array_all($places, static fn(HtmlContext $place): bool => in_array($place, [$context, ...$others], true));
    }

    public function escape(mixed $value, EscapeStrategy $strategy): string
    {
        $string = $value instanceof \Stringable || is_scalar($value) || $value === null ? (string) $value : '';

        return match ($strategy) {
            EscapeStrategy::Html             => htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            EscapeStrategy::HtmlAttr         => htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'),
            EscapeStrategy::HtmlAttrUnquoted => self::escapeUnquoted($string),
            EscapeStrategy::Js               => (string) json_encode($string, self::JSON),
            EscapeStrategy::Css              => self::escapeCss($string),
            EscapeStrategy::Url              => rawurlencode($string),
            EscapeStrategy::None             => $string,
        };
    }

    /** Run-time twin of phpEscapeExpression(): the same escaping for $context. */
    public function escapeForContext(mixed $value, HtmlContext $context): string
    {
        return match ($context) {
            HtmlContext::Text, HtmlContext::HtmlComment => $this->text($value),
            HtmlContext::Attribute                      => $this->escape($value, EscapeStrategy::HtmlAttr),
            HtmlContext::AttrUnquoted                   => $this->escape($value, EscapeStrategy::HtmlAttrUnquoted),
            HtmlContext::Script                         => self::json($value),
            HtmlContext::EventHandler                   => $this->escape(self::json($value), EscapeStrategy::HtmlAttr),
            HtmlContext::EventHandlerUnquoted           => self::escapeUnquoted(self::json($value)),
            HtmlContext::Style                          => $this->escape($value, EscapeStrategy::Css),
            HtmlContext::Url                            => $this->url($value, EscapeStrategy::HtmlAttr),
            HtmlContext::UrlUnquoted                    => $this->url($value, EscapeStrategy::HtmlAttrUnquoted),
            HtmlContext::SrcDoc                         => self::escapeUnquoted($this->text($value)),
        };
    }

    /**
     * Self-contained PHP expression escaping $valueExpr for $context.
     *
     * Only `$__v` and `$__j` (scratch variables) are referenced besides the
     * expression itself, so the result can be inlined anywhere in compiled code.
     */
    public function phpEscapeExpression(string $valueExpr, HtmlContext $context): string
    {
        return match ($context) {
            HtmlContext::Text, HtmlContext::HtmlComment => self::textExpression($valueExpr),
            HtmlContext::Attribute                      => self::attributeExpression(ValueText::expression($valueExpr)),
            HtmlContext::AttrUnquoted                   => self::unquotedExpression(ValueText::expression($valueExpr)),
            HtmlContext::Script                         => self::jsonExpression($valueExpr),
            HtmlContext::EventHandler                   => self::attributeExpression(self::jsonExpression($valueExpr)),
            HtmlContext::EventHandlerUnquoted           => self::unquotedExpression(self::jsonExpression($valueExpr)),
            HtmlContext::Style                          => "preg_replace_callback('" . self::CSS . "', static fn(array \$m): string"
                . " => sprintf('\\\\%06X', mb_ord(\$m[0], 'UTF-8')), " . "mb_scrub(" . ValueText::expression($valueExpr) . ", 'UTF-8'))",
            HtmlContext::Url         => self::SAFE_URL . "({$valueExpr})",
            HtmlContext::UrlUnquoted => self::SAFE_URL . "({$valueExpr}, true)",
            HtmlContext::SrcDoc      => self::unquotedExpression(self::textExpression($valueExpr)),
        };
    }

    private static function textExpression(string $valueExpr): string
    {
        return "((\$__v = {$valueExpr}) instanceof \\" . SafeString::class . ' ? (string) $__v'
            . ' : htmlspecialchars(' . ValueText::expression('$__v') . ", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))";
    }

    private static function attributeExpression(string $stringExpr): string
    {
        return "htmlspecialchars({$stringExpr}, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8')";
    }

    private static function unquotedExpression(string $stringExpr): string
    {
        return "preg_replace_callback('/[^a-zA-Z0-9,.\\-_]/u', static fn(array \$m): string"
            . " => '&#x' . dechex(mb_ord(\$m[0], 'UTF-8')) . ';', mb_scrub({$stringExpr}, 'UTF-8'))";
    }

    private static function jsonExpression(string $valueExpr): string
    {
        return JsonLiteral::expression(value: $valueExpr, flags: self::JSON_FLAGS);
    }

    private function text(mixed $value): string
    {
        return $value instanceof SafeString ? (string) $value : $this->escape($value, EscapeStrategy::Html);
    }

    private static function json(mixed $value): string
    {
        return JsonLiteral::of($value, self::JSON);
    }

    /** The scheme allow-list of SAFE_URL, then $strategy. */
    private function url(mixed $value, EscapeStrategy $strategy): string
    {
        $url   = $this->escape($value, EscapeStrategy::None);
        $probe = strtolower((string) preg_replace('/[\x00-\x20]+/', '', $url));

        if (preg_match('/^[a-z0-9+.\-]*:/', $probe) === 1 && preg_match('/^(?:https?|mailto|tel|ftp|sms):/', $probe) !== 1) {
            return '';
        }

        return $this->escape($url, $strategy);
    }

    private static function escapeUnquoted(string $value): string
    {
        return (string) preg_replace_callback(
            '/[^a-zA-Z0-9,.\-_]/u',
            static fn(array $m): string => '&#x' . dechex((int) mb_ord($m[0], 'UTF-8')) . ';',
            mb_scrub($value, 'UTF-8'),
        );
    }

    private static function escapeCss(string $value): string
    {
        return (string) preg_replace_callback(
            self::CSS,
            static fn(array $m): string => sprintf('\\%06X', (int) mb_ord($m[0], 'UTF-8')),
            mb_scrub($value, 'UTF-8'),
        );
    }
}
