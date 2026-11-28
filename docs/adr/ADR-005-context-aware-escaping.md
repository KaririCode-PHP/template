# ADR-005: Context-Aware HTML Escaping

**Status:** Accepted  
**Date:** 2026-03-07  
**Revised:** 2026-09-29 (Deep Review R2 — URL rules, SafeString, UTF-8, tokenizer states)  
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
  └──────────── "-->" ◄─ comment ◄─ "<!--"
```

| Context | Escaping |
|---|---|
| Text, comment | `htmlspecialchars(ENT_QUOTES)`; `SafeString` passes through |
| Quoted attribute | `htmlspecialchars(ENT_QUOTES \| ENT_HTML5)` |
| Unquoted attribute | `&#x..;` for every code point outside `[A-Za-z0-9,.-_]` |
| `<script>`, `on*=` | `json_encode` with `JSON_HEX_*` flags (a JavaScript literal) |
| `<style>`, `style=` | CSS `\XXXXXX` escape per code point |
| URL at value start (`href`, `src`, `action`, …) | scheme allow-list (`http`, `https`, `mailto`, `tel`, `ftp`, `sms`, relative), then attribute escaping; quoted and unquoted variants |

Rules:
- **URL checks apply only at the start of the value**, where a scheme can be injected;
  later segments (`/users/{{ id }}`) are plain attribute text (Latte's rule).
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
- XSS payloads are neutralised per context; covered by `EscapingTest` (15 contexts) and
  unit tests for the detector and escaper.
- Multilingual text survives every context intact.

**Limits (by design, documented)**
- The detector sees only literal template text. Dynamic tag or attribute *names*
  (`<{{ tag }}>`, `<div {{ attr }}="…">`) and markup emitted by `{!! !!}` are not
  analysed; such output is treated with the context of the surrounding literal text.
- Branches are followed in document order: markup that opens a context in one
  `{% if %}` branch and closes it in another can mislead the detector. Keep each
  branch's markup balanced.
- Inside CSS, values are escaped but `url(...)` schemes are not validated.
- `srcset` is checked only at the start of the value.

## ARFA 1.3

| Principle | Application |
|---|---|
| P4 Protocol Agnosticism | Encoding happens at the HTML output edge; the expression language never knows about HTML. |
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |
| P1 Immutable State | `SafeString` is an immutable marker of already-safe markup. |
| P5 Continuous Observability | Escaping decisions are made at compile time and are visible in the generated PHP. |

## References

- OWASP XSS Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
- WHATWG HTML — tokenization: https://html.spec.whatwg.org/multipage/parsing.html#tokenization
- Latte — context-aware escaping: https://latte.nette.org/en/safety-first#toc-context-aware-escaping
- Twig — escaping strategies: https://twig.symfony.com/doc/3.x/filters/escape.html
