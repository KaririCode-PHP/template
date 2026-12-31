# ADR-006: Smart HTML Attributes

**Status:** Accepted  
**Date:** 2026-03-07  
**Revised:** 2026-09-29 (Deep Review R2)  
**Amended:** 2026-12-28 (ADR-014: a directive is applied or refused, never printed; its element ends where a browser ends it)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

In standard template engines, attribute values are treated as uniform strings.
Developers must handle attribute semantics manually:

```twig
{# Twig — null check is manual #}
{% if item.class %}<div class="{{ item.class }}">{% endif %}

{# Blade — same verbosity #}
@if($item->class) <div class="{{ $item->class }}">@endif
```

HTML attributes have rich semantics that a template engine can abstract:
- Boolean attributes (`disabled`, `checked`, `readonly`, `selected`) should render
  based on truthiness, not string interpolation.
- `null` attribute values should omit the attribute entirely.
- `class` array values should be joined with spaces after truthy filtering.
- `style` array values should be joined with `; `.
- `data-*` with non-string values should JSON-serialize.
- `aria-*` with bool values should render as `"true"` / `"false"`.

Latte 3 introduced "Smart HTML Attributes" as a feature; no other PHP template
engine has equivalent built-in support.

---

## Decision

Extend `HtmlCodeGenerator` to handle `t:class` directive natively with array-to-classlist
semantics, and extend `EscaperService` to understand `HtmlAttrUnquoted` as a distinct
escape context.

Full smart attribute behavior is implemented at two levels:

### Level 1 — `t:class` directive (static, compile-time)

```html
<span t:class="['active': $isActive, 'error': $hasError]">…</span>
```

Compiles to:
```php
$__cls = [];
foreach ([/* map */] as $__cls_name => $__cls_cond) {
    if ($__cls_cond) $__cls[] = $__cls_name;
}
echo '<span class="' . htmlspecialchars(implode(' ', $__cls), ...) . '">';
```

### Implemented directive set (V4.0)

| Directive | Semantics |
|---|---|
| `t:if="expr"` | Element rendered only when the expression is truthy |
| `t:foreach="items as item"` / `"items as k => v"` | Element repeated per item; `loop.*` available, context restored afterwards |
| `t:class="{active: cond}"` | Truthy keys (or non-empty list values) appended to the static `class` attribute |

Order of application: `foreach` → `if` → element. The element ends at its own closing tag: the
lexer counts nested elements with the same name, so `<div t:if="a"><div>…</div></div>` closes at
the right tag. A tag counts only where a browser reads one: not in a comment, a CDATA section or a
quoted value, nor in the text of a `<script>`, a `<style>` or an element like `<textarea>`. A
comment, a value or an element that never ends hides no tag from the lexer. After that the code
generator reads the merged page as a browser does, and the compilation stops when an element with
`t:if` or `t:foreach` would end there at another place (7013; ADR-014 has the rule and its limits). Without that check a part of
what the directive hides could stay on the page. An element that is void in HTML, such as
`<link>` or `<source>`, has content when its closing tag is the next tag with its name, as in RSS.
A tag that ends in `/>` has none, unless the `/` is a part of a value without quotes (ADR-014).

A directive applies to its element also when it stands inside a condition of the tag, whatever the
condition says. `t:class` merges with the `class` attribute of the tag, with or without quotes; a class
that depends on a condition belongs in `t:class`. A class without quotes is not merged when a
statement that adds attributes follows it without a space, as in
`class=a{% if b %} id="c"{% endif %}`: write quotes around it.

The names are read in any letter case, on every element. Each directive stands once in a tag, with
its value in quotes. An attribute whose name starts with `t:` and that cannot be applied stops the
compilation (7011, 7012): on the page it would be an unknown attribute beside the content that it
should hide. ADR-014 lists the cases.

### Level 2 — Context-aware attribute escaping (from ADR-005)

All attribute-context variables automatically receive `HtmlAttr` escaping, ensuring
HTML5-safe encoding regardless of quote style.

### Deferred to V4.1

- `null` → attribute omission (requires render-time inspection, not compile-time)
- `disabled`/`checked` boolean rendering (same reason)
- `data-*` JSON serialization, `aria-*` bool → string

These require runtime evaluation and are a V4.1 `SmartAttributeRenderer` wrapper
around generated PHP.

---

## Consequences

**Positive:**
- `t:class` eliminates the most common manual attribute composition pattern.
- Compile-time — zero runtime overhead for the class map construction pattern.
- `t:if` and `t:foreach` reduce boilerplate for conditional/repeated elements.

**Negative:**
- `t:*` directive syntax is a novel convention. Developers must learn it.
  Mitigation: mirrors Latte's `n:*` philosophy with a distinct `t:` prefix to
  avoid confusion with Latte users.
- Level 2 smart semantics (null omission, boolean attrs) deferred to V4.1 —
  the most impactful cases for forms are not yet automatic.

## Alternatives Considered

**Latte's `n:*` prefix:** Rejected — using the same prefix would confuse developers
who know Latte. The `t:` prefix is distinct and signals "KaririCode Template".

**Runtime attribute processing (Vue.js style):** Rejected — evaluating attributes
at render time (not compile time) adds O(n) per element per request. Compile-time
directives pay the cost once during compilation; cached templates execute with zero
attribute processing overhead.

**No attribute directives (Twig/Blade approach):** Rejected — forces verbose
`{% if %}` wrapper blocks around every conditional element. The `t:if` form reduces
3 lines to 1 and keeps the HTML structure readable.

## ARFA 1.3

| Principle | Application |
|---|---|
| P1 Immutable State | Directives are compiled into the AST (`DirectiveNode`); no runtime mutation of markup. |
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |

## References

- Latte n:attributes: https://latte.nette.org/en/syntax#toc-n-attributes
- Vue class bindings: https://vuejs.org/guide/essentials/class-and-style.html
