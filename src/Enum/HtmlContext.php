<?php

declare(strict_types=1);

namespace KaririCode\Template\Enum;

/**
 * HTML output context for context-aware escaping (ADR-005).
 *
 * Pure enum — internal domain choice, never crosses external contracts (E-003).
 *
 * Context determines the correct escaping function. Applying the wrong
 * function (e.g., htmlspecialchars inside <script>) creates exploitable XSS.
 *
 * State machine transitions are managed by EscapeContextDetector.
 * HtmlCodeGenerator queries the detector before emitting each VariableNode.
 *
 * Context → EscaperService method mapping:
 *   Text         → escapeHtml()       — htmlspecialchars ENT_QUOTES
 *   Attribute    → escapeHtmlAttr()   — htmlspecialchars ENT_QUOTES|ENT_HTML5
 *   AttrUnquoted → escapeHtmlAttr()   — + space/newline encoding required
 *   Script       → escapeJs()         — JSON-safe hex encoding (OWASP)
 *   Style        → escapeCss()        — hex encoding
 *   EventHandler → escapeJs()         — inline JS context
 *   Url          → escapeUrl()        — rawurlencode for dynamic segments
 *   HtmlComment  → escapeHtml()       — safe but unusual
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new EscaperService())->escapeForContext($value, HtmlContext::Attribute);
 *
 * ARFA 1.3 P4: Protocol Agnosticism — HTML output contexts drive encoding at the edge.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#tokenization
 */
enum HtmlContext
{
    // ── Document body ────────────────────────────────────────────────────
    case Text;          // default — between HTML tags

    // ── Inside HTML tag ──────────────────────────────────────────────────
    case Attribute;     // inside quoted attribute: attr="{{here}}"
    case AttrUnquoted;  // unquoted attribute: attr={{here}} (dangerous, rare)

    // ── Special tag bodies ───────────────────────────────────────────────
    case Script;        // inside <script>…</script>
    case Style;         // inside <style>…</style>

    // ── Attribute sub-contexts ───────────────────────────────────────────
    case EventHandler;  // onclick=, onmouseover=, onXxx= attributes
    case Url;           // href="…", src="…", action="…" — at the start of the value
    case UrlUnquoted;   // href={{here}} — scheme check + unquoted escaping

    // ── Other ────────────────────────────────────────────────────────────
    case HtmlComment;   // inside <!-- … -->
}
