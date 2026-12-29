# ADR-005: Context-Aware HTML Escaping

**Status:** Accepted  
**Date:** 2026-03-07  
**Revised:** 2026-09-29 (Deep Review R2 — URL rules, SafeString, UTF-8, tokenizer states)  
**Amended:** 2026-12-07 (event handlers, JavaScript literals, srcdoc, URL start, markup compiled elsewhere)  
**Amended:** 2026-12-28 (a value that starts with `:`; three limits of the URL check; comments, scripts and cut marks read by the HTML standard; values without a JSON form; arrays)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

`htmlspecialchars()` is correct only in HTML text and quoted attributes. Inside
`<script>`, event handlers, `style` or unquoted attributes it does not prevent XSS
(OWASP XSS Prevention Cheat Sheet, rules #1–#5). Round 2 also found defects in the
original implementation:

- R2-11 — URL context applied `rawurlencode()` to whole URLs, breaking every dynamic link.
- R2-12 — CSS and unquoted-attribute escaping worked on bytes, corrupting UTF-8.
- R2-17 — `nl2br`, `markdown` and `dump` output was escaped twice.
- Unquoted URL attributes (`href={{ u }}`) could be broken out of with a space, and an
  attribute name split across fragments (`href{# c #}="…"`) disabled the URL check.

## Decision

At compile time `EscapeContextDetector` follows the literal template text through a
reduced WHATWG tokenizer; each `{{ }}` is wrapped with the escaper for its position.

```
text ─"<name"─► tag ─name─► attr-name ─"="─► before-value ─"/'─► value ─quote─► tag
  ▲                  └──">"── (script|style? raw-text : text)       └─other─► unquoted
  └──────────── "-->", "--!>" ◄─ comment ◄─ "<!--"
```

| Context | Escaping |
|---|---|
| Text, comment | `htmlspecialchars(ENT_QUOTES)`; `SafeString` passes through |
| Quoted attribute | `htmlspecialchars(ENT_QUOTES \| ENT_HTML5)` |
| Unquoted attribute | `&#x..;` for every code point outside `[A-Za-z0-9,.-_]` |
| `<script>` | `json_encode` with `JSON_HEX_*` flags (a JavaScript literal); a part without a JSON form, such as `NAN`, is `null` (ADR-004) |
| `on*=` | the JavaScript literal, then quoted- or unquoted-attribute escaping |
| `<style>`, `style=` | CSS `\XXXXXX` escape per code point |
| URL at value start (`href`, `src`, `action`, …) | scheme allow-list (`http`, `https`, `mailto`, `tel`, `ftp`, `sms`, relative), then attribute escaping; quoted and unquoted variants |
| `srcdoc=` | text escaping, then unquoted-attribute escaping |

`EscaperService::escapeForContext()` applies the same rules at run time.

Rules:
- **The markup is read as the HTML standard reads it**, because the browser does so too.
  `HtmlTokenizer` follows its states where they decide the place of an output. `<!-->` and
  `<!--->` are whole comments, and `--!>` ends one. `<!`, `<?` and an end tag without a name
  start a comment up to the next `>`. In a script, `<!--` hides one level of `<script>` and
  `</script>` up to `-->`. A vertical tab is no whitespace. The text of `<textarea>`,
  `<title>`, `<iframe>`, `<noscript>` and the like ends at the end tag, whatever comment or
  quote is open before it; until there an output is escaped as in markup, so a script in a
  code sample still gets JavaScript literals. `EscapeContextDetectorTest` checks its table
  against the HTML parser of PHP.
- **A mark may be cut in two.** Template comments, conditions and other statements print
  nothing themselves, so `<{# c #}p` is a tag. The end of a text that may start a mark
  (`<`, `</scr`, `--`, `&#3`, `*`) is read again together with the next text. An output
  between the two ends the mark: what stands before it stays text. In an HTML comment the
  dashes before `>` may come from the output, so there the comment counts as ended.
- **An array has no text.** It prints nothing, except in a script or an event handler, where it
  is a literal; `escapeForContext()` always did so. PHP prints the word `Array` and reports a
  warning. Joining the items instead could show fields that no template asked for.
- **URL checks apply at the start of the value**, where a scheme can be injected; later
  segments (`/users/{{ id }}`) are plain attribute text (Latte's rule). Literal text the
  URL parser strips (spaces and C0 controls, written plainly or as references) does not
  end the start, and neither does an output, which may print nothing: in
  `href="{{ a }}{{ b }}"` both values are checked. A value there that starts with `:` is
  refused like a scheme outside the list: the output before it may have written
  `javascript`. A scheme split anywhere else leaves the colon in a part that starts with a
  letter, which the allow-list refuses.
- **Text of a branch counts only when it is written.** Each branch of a condition, the
  body of a loop and its `else` are read from the place where the construct stands, not
  one after the other. Where only the render can tell whether a branch wrote the start
  of the URL, the compiled code remembers it, and the next value is checked while the
  start is missing.
- **An attribute value is decoded before it is read again.** The HTML parser decodes
  `on*` values before the script engine runs them and `srcdoc` values before they are
  parsed as a document, so a JavaScript literal or escaped text alone would come back
  out: both get attribute escaping on top (the Latte order for `on*`).
- **Values in JavaScript are JSON literals, so they belong in code position.** A
  `JavaScriptScanner` follows `<script>` bodies (unless their `type` names a data block)
  and decoded `on*` values; an escaped output inside a string, template literal or
  regular expression fails compilation with `TM_7070`. Write `let name = {{ name }};`
  or `` `Hi ${ {{ name }} }` ``, never `"{{ name }}"`. Latte documents the same rule
  ("do not put variables in quotes"); this engine enforces it. Whether `/` starts a
  regular expression follows Go's `html/template` heuristic, and a line end closes a
  quoted string or regular expression, so a misread token cannot reach past its line.
- **Markup compiled elsewhere lands in text only.** Runtime includes, components and
  `{% slot %}` write markup that was escaped for HTML text; inside a script, style or
  attribute value that escaping protects nothing, so there they fail compilation with
  `TM_7071`. Static includes are inlined and follow the context. Macro bodies and slot
  bodies are compiled from text and the surrounding markup continues where it was.
- **`SafeString`** (returned by `raw`, `e`, `nl2br`, `markdown`, macros, `{% set %}`
  captures) bypasses escaping **only** in text context; attribute, script, style and URL
  contexts still escape it.
- All per-character escaping is **code-point based** (`/u` + `mb_ord`), never byte based.

## Alternatives Considered

| Option | Why rejected |
|---|---|
| Uniform `htmlspecialchars()` (Blade, Twig default strategy) | Unsafe in script, style, event-handler and unquoted contexts. |
| Runtime HTML parsing of output | Costs a parse per render; context is knowable at compile time for literal markup. |
| `rawurlencode()` for URLs | Breaks valid URLs (R2-11); scheme filtering is what prevents `javascript:`. |

## Consequences

**Positive**
- XSS payloads are neutralised per context; covered by `EscapingTest`, `IncludeAndComponentTest`
  and unit tests for the detector, the scanner and the escaper. The eight payloads the
  2026-12-07 amendment closed ran in Chromium against the previous engine and do not run
  against this one (handler attribute, unquoted handler, script string, template literal,
  `srcdoc`, URL after whitespace, URL after an empty output, runtime include in a script).
- Multilingual text survives every context intact.

**Limits (by design, documented)**
- The detector sees only literal template text. Dynamic tag or attribute *names*
  (`<{{ tag }}>`, `<div {{ attr }}="…">`) and markup emitted by `{!! !!}` are not
  analysed; such output is treated with the context of the surrounding literal text.
- The branches of a condition, and the body and the `else` of a loop, should end at the
  same place of the markup. Where they do not, what follows is escaped for one of the
  places: an event handler or a URL before a plain attribute, as in
  `<img {% if lazy %}data-src{% else %}src{% endif %}="{{ url }}">`, a script that runs
  before a data block, and otherwise the last branch that moved on. Keep each branch's
  markup balanced.
- Literal text can complete a scheme that an output wrote: in
  `href="{{ scheme }}:{{ rest }}"` no value holds the colon, so `javascript` passes.
  Refusing the position would break templates that work today, `{{ scheme }}://{{ host }}`
  among them, so that needs a major version.
- An output inside a literal `javascript:` URL gets attribute escaping only. The browser
  decodes character references and percent-encoding before it runs the script, so the value
  can leave a string and run as code. Refusing it needs a major version for the same reason.
- Inside CSS, values are escaped but `url(...)` schemes are not validated.
- `srcset` is checked only at the start of the value.
- The JavaScript scanner is a lexer, not a parser: a regular expression it reads as a
  division (or the reverse) is misread up to the end of that line. Template literals and
  block comments span lines, and `-->` and `<!--` follow ECMA-262 Annex B only as far as
  the scanner tracks line starts.
- Values in `href="{{ a }}{{ b }}"` are both scheme-checked, so a later value with a
  scheme-like prefix (`item:5`) is dropped even when the first one is not empty.

## ARFA 1.3

| Principle | Application |
|---|---|
| P4 Protocol Agnosticism | Encoding happens at the HTML output edge; the expression language never knows about HTML. |
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |
| P1 Immutable State | `SafeString` is an immutable marker of already-safe markup. |
| P5 Continuous Observability | Escaping decisions are made at compile time and are visible in the generated PHP. |

## References

- OWASP XSS Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
- Latte — tips ("In JavaScript, do not put variables in quotes"): https://latte.nette.org/en/recipes
- Go `html/template`, `nextJSCtx` (regular expression or division): https://go.googlesource.com/go/+/HEAD/src/html/template/js.go
- WHATWG HTML — `srcdoc`: https://html.spec.whatwg.org/multipage/iframe-embed-object.html#attr-iframe-srcdoc
- WHATWG HTML — tokenization: https://html.spec.whatwg.org/multipage/parsing.html#tokenization
- WHATWG HTML — restrictions of script contents (the escaped states): https://html.spec.whatwg.org/multipage/scripting.html#restrictions-for-contents-of-script-elements
- Latte — context-aware escaping: https://latte.nette.org/en/safety-first#toc-context-aware-escaping
- Twig — escaping strategies: https://twig.symfony.com/doc/3.x/filters/escape.html
