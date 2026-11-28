# ADR-008: Self-Contained Front-End and Closed Expression Language

**Status:** Accepted — supersedes [ADR-001](ADR-001-parser-reuse.md)  
**Date:** 2026-09-29  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

Deep Review Round 2 executed the component on a real PHP 8.4.23 runtime for the
first time. Two findings made the ADR-001 front-end unusable:

- **R2-02** — `TemplateParser` called 24 methods and `TemplateLexer` 4 methods that
  do not exist in `kariricode/parser` V3.1 (e.g. `checkBlock`, `consumeBlock`,
  `parseInlineHash`, `tokenise(templateMode:)`). Parser V3.1 is a PHP-language
  parser; it has no template mode. No template could be compiled.
- **R2-04** — template expressions were copied into the generated PHP verbatim.
  Operators broke (`{{ a > 0 }}` → "undefined constant a") and, worse, sandbox mode
  executed arbitrary code: `{{ system('id') }}` ran `system()`.

## Decision

Replace the front-end with components owned by this package:

```
source ─► TemplateLexer ─► TemplateParser ─► AST ─► CodeGenerator ─► PHP
                               │                         │
                               └─ ExpressionLexer ◄──────┤ (tag headers,
                                                         │  filter chains)
                                  ExpressionCompiler ◄───┘ (every expression)
```

1. **TemplateLexer** — splits `{{ }}`, `{!! !!}`, `{% %}`, `{# #}`, `<x-…>` components and
   `t:*` directive elements. Delimiter scanning is quote- and brace-aware; supports
   `{{- -}}` whitespace control and `{% verbatim %}`.
2. **TemplateParser** — recursive descent over template tokens; unknown or misplaced tags
   are errors (`TM_7012`), never ignored (fixes R2-16).
3. **ExpressionCompiler** — a *closed* expression language compiled to PHP. Generated
   code is assembled only from `var_export`ed literals, validated identifiers and a fixed
   operator table. Variables resolve through `$__ctx`, members through `$__access`,
   filters/functions through registries validated at compile time (`TM_7017`/`TM_7018`).
   Characters outside the language (backtick, `;`, `@`, `\`, bare `$`) are syntax errors.
4. **Precedence** follows Twig 3 except for concatenation: `~` binds looser than `+ -`,
   matching PHP 8.0; Twig 3.15 deprecates mixing `~` with `+`/`-` without parentheses ahead of the same change.

## Alternatives Considered

| Option | Why rejected |
|---|---|
| Extend `kariricode/parser` with a template mode | Parser V3.1 targets PHP source; a template mode would couple two release cycles for a grammar only this package uses. |
| Keep raw-PHP expressions, sanitize with `nikic/php-parser` | Allow-listing a PHP AST is fragile (callables in strings, variable functions, `new`), and templates would still inherit PHP semantics. |
| Depend on `twig/twig` for lexing/parsing | Adds a large dependency; its grammar has no components or `t:*` directives, which would still need a second parser. |

## Consequences

**Positive**
- Templates compile and render (R2-02 closed); the sandbox RCE is impossible by
  construction (R2-04 closed): there is no syntax that reaches raw PHP.
- Errors are raised at compile time with line and template name (`[TM_7014] … at line 3 in "emails/welcome"`).
- Compilation metadata (`usedTags`, `usedFilters`, `usedFunctions`, `usedMethods`) is exact,
  which lets the sandbox use allow-lists (R2-14).

**Negative**
- ~2,300 lines of front-end code (lexer 575, expression 862, parser 891) are now
  maintained here instead of in a shared package.
- `~` precedence differs from Twig 3: `"n=" ~ 1 + 1` yields `n=2` here and a type error in Twig 3.
- `kariricode/parser` is removed from `require`; downstream code that relied on the
  transitive dependency must require it explicitly.

## ARFA 1.3

| Principle | How this decision applies it |
|---|---|
| P1 Immutable State | Tokens and AST nodes are readonly value objects; compilation is a pure function of the source. |
| P2, P3 | Not claimed — Level 1 component (E-009). The pipeline composes synchronously and signals failure with exceptions, not the `Result` carrier the Spec defines for P2. |
| P4 Protocol Agnostic | One grammar for every output format; formats differ only in generator hooks. |
| P5 Continuous Observability | Every front-end failure has a stable code (7010–7019) and a source position. |

## References

- Twig 3 — Expressions and operator precedence: https://twig.symfony.com/doc/3.x/templates.html#expressions
- Twig 3.15 changelog — concatenation precedence deprecation: https://github.com/twigphp/Twig/blob/3.x/CHANGELOG
- PHP 8.0 — concatenation precedence RFC: https://wiki.php.net/rfc/concatenation_precedence
- OWASP — Server-Side Template Injection: https://owasp.org/www-project-web-security-testing-guide/latest/4-Web_Application_Security_Testing/07-Input_Validation_Testing/18-Testing_for_Server-side_Template_Injection
