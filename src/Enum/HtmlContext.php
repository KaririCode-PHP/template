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
 * Context → escaping (EscaperService):
 *   Text, HtmlComment    → htmlspecialchars; SafeString passes through
 *   Attribute            → htmlspecialchars(ENT_HTML5)
 *   AttrUnquoted         → &#x..; for every code point outside [A-Za-z0-9,.-_]
 *   Script               → JSON literal with JSON_HEX_* flags
 *   EventHandler         → JSON literal, then attribute escaping
 *   EventHandlerUnquoted → JSON literal, then unquoted-attribute escaping
 *   Style                → CSS \XXXXXX per code point
 *   Url, UrlUnquoted     → scheme allow-list, then (unquoted) attribute escaping
 *   SrcDoc               → text escaping, then unquoted-attribute escaping
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Security\EscaperService;
 * use KaririCode\Template\Enum\HtmlContext;
 *
 * $escaper = new EscaperService();
 * $name = 'Ana "Bia"';
 *
 * assert($escaper->escapeForContext($name, HtmlContext::Attribute) === 'Ana &quot;Bia&quot;');
 * assert($escaper->escapeForContext($name, HtmlContext::Script) === '"Ana \u0022Bia\u0022"');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — HTML output contexts drive encoding at the edge.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#tokenization
 *
 * @api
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
    case EventHandler;  // onclick="…", onXxx="…" — quoted handler attributes
    case EventHandlerUnquoted; // onclick={{here}} — JSON literal + unquoted escaping
    case SrcDoc;        // srcdoc="…" — an HTML document inside an attribute
    case Url;           // href="…", src="…", action="…" — at the start of the value
    case UrlUnquoted;   // href={{here}} — scheme check + unquoted escaping

    // ── Other ────────────────────────────────────────────────────────────
    case HtmlComment;   // inside <!-- … -->
}
