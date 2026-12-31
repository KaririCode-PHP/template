# ADR-007: Compile-Time Inheritance, Imports and the Transformer/Visitor Split

**Status:** Accepted  
**Date:** 2026-05-29  
**Revised:** 2026-09-29 (Deep Review R2 — imports, macro namespaces, precise visitor types)  
**Amended:** 2026-12-28 (nodes keep the template they come from; the macros of a partial stay in it); 2026-12-30 (a block of a child inside a condition is refused, ADR-014)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

Template inheritance (`{% extends %}`, blocks, `{{ parent() }}`) and macro libraries
(`{% import %}`, `{% from … import %}`) can be resolved at runtime (Twig keeps a
template hierarchy at runtime) or at compile time. The component also needs AST passes
that *rewrite* the tree (optimizers, inheritance merge) and passes that only *read* it
(code generators).

## Decision

1. **Inheritance is merged at compile time** by `TemplateCompiler`:
   - `extends` must be the first tag and a string literal (`TM_7012`, `TM_7014`).
   - Parents resolve through the Loader, recursively (multi-level), with cycle detection
     and a depth limit of 16 (`TM_7016`).
   - Each parent block is replaced by the child's block; `{{ parent() }}` inside it is
     replaced by the parent's block body.
   - The child's top-level macros, imports and `{% set %}` are kept; any other content
     outside blocks is ignored, as in Twig.
   - A block of the child inside a condition or a loop is refused (`TM_7012`), unless another
     block stands around them. The merge would ignore the condition with the other content outside
     blocks, and show what the author meant to hide.
   - A block inside another block of the child is printed where it stands, and it also replaces the
     block of its name elsewhere in the parent, whatever a condition around it says.
2. **Imports are resolved at compile time.** Library macros are copied into the importing
   template with a *namespace*:
   - `{% import "forms" as f %}` → macros `f.input`, `f.label`;
   - `{% from "forms" import input as field %}` → `field`, backed by a hidden namespace
     holding the whole library;
   - `{% import _self as ui %}` → local macros under `ui`.
   Inside a macro body, calls resolve relative to its namespace first, so sibling calls
   (`label()`, `_self.label()`) work wherever the library is imported.
3. **Two AST base classes with precise types.** `AbstractAstVisitor` dispatches by
   `instanceof` to `visitX(XNode $node)`; `AbstractAstTransformer` rebuilds containers
   depth-first before applying the node-level transform. Code generators extend the
   visitor; optimizers and compiler passes extend the transformer (depth ≤ 2).
4. Every merged template's content hash is recorded for cache invalidation (ADR-003).
5. **A merged node keeps the template it was read from** (`$origin` of the root, blocks, macros,
   assignments and imports; an inlined partial has the name in its include). The nodes inside
   have only a line, so the code generator names an error at the innermost of these borders.
   Without the origin an error named the rendered template with a line of another one.
6. **A macro in a block of an inlined partial stays in the partial.** An inlined partial also sees the
   macros of the page, and its own come first. They get keys that begin with the include, which no
   template can write, so they replace none of the page. A partial with an import, or with macros at
   its top, is compiled by itself and sees only its own.

## Alternatives Considered

| Option | Why rejected |
|---|---|
| Runtime inheritance (Twig model) | Needs a runtime template hierarchy and block dispatch; compile-time merge yields one flat function per template. |
| Runtime macro loading | Macros would need their own compilation units and a runtime registry; copying keeps each template self-contained. |
| Union-typed visitor methods (`IfNode\|Node`) | Required only while extending an external visitor base; after ADR-008 they hid ~50 type errors from static analysis. |

## Consequences

**Positive**
- One compiled function per template; no runtime lookup for blocks or macros.
- PHPStan level 8 verifies every visitor override.

**Negative / limits**
- A layout change requires recompiling its children (handled by `CacheStrategy::Smart`).
- Imported macros are duplicated into each importing template's compiled code.
- Dynamic `extends` (`{% extends layout_var %}`) is not supported.

## ARFA 1.3

| Principle | Application |
|---|---|
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |
| P1 Immutable State | Transformers always return new trees; input trees are never mutated. |
| P5 Continuous Observability | Cycle, missing-parent and import failures carry codes 7001, 7016, 7019. |

## References

- Twig `extends`: https://twig.symfony.com/doc/3.x/tags/extends.html
- Twig `macro` / `import`: https://twig.symfony.com/doc/3.x/tags/macro.html
- Visitor pattern: https://refactoring.guru/design-patterns/visitor
