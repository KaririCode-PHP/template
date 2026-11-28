<?php

declare(strict_types=1);

namespace KaririCode\Template\Security;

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
 *   Script, handlers  → json_encode with JSON_HEX_* (produces a JS literal)
 *   Style             → CSS \XXXXXX escapes per code point
 *   Url (value start) → scheme allow-list (http, https, mailto, tel, ftp, sms,
 *                       relative), then attribute escaping — never rawurlencode
 *                       of a whole URL, which would break every link
 *   UrlUnquoted       → same allow-list, then unquoted-attribute escaping
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new EscaperService())->escape('<b>', EscapeStrategy::Html); // &lt;b&gt;
 *
 * ARFA 1.3 P4: Protocol Agnosticism — encoding per output context at the edge.
 *
 * Spec V4.3.3 §28 #14 (Type Safety over Runtime Checks): code-point escaping, never byte-wise.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
 */
final class EscaperService
{
    private const string SAFE_URL = '(static function (mixed $url, bool $unquoted = false): string {'
        . ' $url = (string) $url;'
        . ' $probe = strtolower((string) preg_replace(\'/[\x00-\x20]+/\', \'\', $url));'
        . ' if (preg_match(\'/^[a-z][a-z0-9+.\-]*:/\', $probe) === 1'
        . ' && preg_match(\'/^(?:https?|mailto|tel|ftp|sms):/\', $probe) !== 1) { return \'\'; }'
        . ' return $unquoted ? (string) preg_replace_callback(\'/[^a-zA-Z0-9,.\-_]/u\','
        . ' static fn(array $m): string => \'&#x\' . dechex(mb_ord($m[0], \'UTF-8\')) . \';\', $url)'
        . ' : htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, \'UTF-8\'); })';

    private const string JSON_FLAGS = 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT'
        . ' | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE';

    public function escape(mixed $value, EscapeStrategy $strategy): string
    {
        $string = $value instanceof \Stringable || is_scalar($value) || $value === null ? (string) $value : '';

        return match ($strategy) {
            EscapeStrategy::Html             => htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            EscapeStrategy::HtmlAttr         => htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'),
            EscapeStrategy::HtmlAttrUnquoted => self::escapeUnquoted($string),
            EscapeStrategy::Js               => (string) json_encode($string, JSON_HEX_TAG | JSON_HEX_APOS
                | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            EscapeStrategy::Css              => self::escapeCss($string),
            EscapeStrategy::Url              => rawurlencode($string),
            EscapeStrategy::None             => $string,
        };
    }

    public function escapeForContext(mixed $value, HtmlContext $context): string
    {
        return $this->escape($value, match ($context) {
            HtmlContext::Text, HtmlContext::HtmlComment   => EscapeStrategy::Html,
            HtmlContext::Attribute, HtmlContext::Url      => EscapeStrategy::HtmlAttr,
            HtmlContext::AttrUnquoted, HtmlContext::UrlUnquoted => EscapeStrategy::HtmlAttrUnquoted,
            HtmlContext::Script, HtmlContext::EventHandler => EscapeStrategy::Js,
            HtmlContext::Style                            => EscapeStrategy::Css,
        });
    }

    /**
     * Self-contained PHP expression escaping $valueExpr for $context.
     *
     * Only `$__v` (a scratch variable) is referenced besides the expression
     * itself, so the result can be inlined anywhere in compiled code.
     */
    public function phpEscapeExpression(string $valueExpr, HtmlContext $context): string
    {
        $safe = '\\' . SafeString::class;

        return match ($context) {
            HtmlContext::Text, HtmlContext::HtmlComment
                => "((\$__v = {$valueExpr}) instanceof {$safe} ? (string) \$__v"
                . " : htmlspecialchars((string) \$__v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))",

            HtmlContext::Attribute
                => "htmlspecialchars((string) ({$valueExpr}), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8')",

            HtmlContext::AttrUnquoted
                => "preg_replace_callback('/[^a-zA-Z0-9,.\\-_]/u', static fn(array \$m): string"
                . " => '&#x' . dechex(mb_ord(\$m[0], 'UTF-8')) . ';', (string) ({$valueExpr}))",

            HtmlContext::Script, HtmlContext::EventHandler
                => "json_encode((\$__v = {$valueExpr}) instanceof \\Stringable ? (string) \$__v : \$__v, "
                . self::JSON_FLAGS . ')',

            HtmlContext::Style
                => "preg_replace_callback('/[^a-zA-Z0-9]/u', static fn(array \$m): string"
                . " => sprintf('\\\\%06X', mb_ord(\$m[0], 'UTF-8')), (string) ({$valueExpr}))",

            HtmlContext::Url         => self::SAFE_URL . "({$valueExpr})",
            HtmlContext::UrlUnquoted => self::SAFE_URL . "({$valueExpr}, true)",
        };
    }

    private static function escapeUnquoted(string $value): string
    {
        return (string) preg_replace_callback(
            '/[^a-zA-Z0-9,.\-_]/u',
            static fn(array $m): string => '&#x' . dechex((int) mb_ord($m[0], 'UTF-8')) . ';',
            $value,
        );
    }

    private static function escapeCss(string $value): string
    {
        return (string) preg_replace_callback(
            '/[^a-zA-Z0-9]/u',
            static fn(array $m): string => sprintf('\\%06X', (int) mb_ord($m[0], 'UTF-8')),
            $value,
        );
    }
}
