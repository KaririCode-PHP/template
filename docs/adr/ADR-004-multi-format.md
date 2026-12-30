# ADR-004: Multi-Format Output via Pluggable Code Generators

**Status:** Accepted  
**Date:** 2026-03-07  
**Revised:** 2026-09-29 (Deep Review R2 — shared generator base, FormatType, XML)  
**Amended:** 2026-12-28 (a value without a JSON form is `null`)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

The same template language must produce HTML, e-mail HTML, JSON, plain text,
Markdown, RSS and Atom. Round 2 found the original design broken at runtime:

- R2-03 — `EmailCodeGenerator` extended the `final` `HtmlCodeGenerator` → fatal error.
- R2-07 — the JSON and text generators silently dropped `if`, `for`, `set` and `include`.
- R2-08 — RSS/Atom went through the text generator, emitting unescaped XML.

## Decision

1. **One shared base.** `AbstractCodeGenerator` implements every statement once
   (conditionals, scoped loops with `loop.*`, assignments, captures, includes, macros,
   components, slots, directives). Format generators override only two hooks:
   `emitText()` and `emitOutput()`.
2. **`FormatType` is the single source of truth** for supported formats:

| Formats | Generator | `{{ expr }}` emits |
|---|---|---|
| `html`, `email` | `HtmlCodeGenerator` | context-escaped HTML (ADR-005) |
| `json` | `JsonCodeGenerator` | a JSON **value** (`json_encode`) |
| `text`, `markdown` | `TextCodeGenerator` | the value as a string, unescaped |
| `rss`, `atom` | `XmlCodeGenerator` | `ENT_XML1`-escaped text, with U+FFFD for a character that XML does not allow |

3. **Unknown formats fail** with `TM_7003` instead of falling back to HTML.
4. **Static include inlining** happens only when the partial has the same format as the
   including template, so escaping never changes silently.

## Alternatives Considered

| Option | Why rejected |
|---|---|
| One generator per format with duplicated control flow | This is what caused R2-07: every copy drifted. |
| Format as runtime flag inside a single generator | Mixes escaping rules; every output site would branch on format. |

## Consequences

**Positive**
- Control flow behaves identically in every format (covered by integration tests).
- Adding a format means one class with two small methods.

**Negative / limits**
- In JSON templates `{{ }}` always produces a JSON value; structural output such as
  separators needs raw output: `{!! loop.last ? "" : "," !!}`.
- What JSON has no form for is `null`, as `JSON.stringify()` writes it: `NAN`, `INF`, a
  resource and an enum without values, also inside an array or an object. `json_encode()`
  gives nothing for the whole value, which leaves a document that cannot be read. A value
  that contains itself, or has more than 512 levels, is `null` as a whole.
- `email` is plain HTML output: CSS inlining and MJML compilation are out of scope.
- `markdown` output is text; the `markdown` *filter* (CommonMark, HTML input escaped)
  is what renders Markdown to HTML.

## ARFA 1.3

| Principle | Application |
|---|---|
| P4 Protocol Agnostic | One grammar and AST for seven formats. |
| P1 Immutable State Transformation | Generators are pure functions of the AST; they never mutate it. |
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |

## References

- RFC 8259 (JSON): https://www.rfc-editor.org/rfc/rfc8259
- XML 1.0 character escaping: https://www.w3.org/TR/xml/#syntax
- RSS 2.0: https://www.rssboard.org/rss-specification
- RFC 4287 (Atom): https://www.rfc-editor.org/rfc/rfc4287
- Template Method pattern: https://refactoring.guru/design-patterns/template-method
