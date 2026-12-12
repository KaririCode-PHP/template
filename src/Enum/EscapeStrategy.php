<?php

declare(strict_types=1);

namespace KaririCode\Template\Enum;

/**
 * Output escaping strategy applied at render time.
 *
 * Pure enum — these are internal domain choices with no external contract.
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new EscaperService())->escape('<b>', EscapeStrategy::Html); // &lt;b&gt;
 *
 * ARFA 1.3 P4: Protocol Agnosticism — encoding selected per output context at the edge.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
 *
 * @api
 */
enum EscapeStrategy
{
    case Html;           // htmlspecialchars(ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    case HtmlAttr;       // attribute value context — quoted
    case HtmlAttrUnquoted; // attribute value context — unquoted (space-encoding required)
    case Js;             // json_encode() minimal stripping
    case Css;            // hex-escape for CSS context
    case Url;            // rawurlencode
    case None;           // explicit raw output — designer must opt in
}
