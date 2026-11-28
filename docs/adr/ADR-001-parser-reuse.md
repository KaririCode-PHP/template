# ADR-001: Reuse KaririCode\Parser Instead of Custom Lexer/Parser

**Status:** Superseded by [ADR-008](ADR-008-self-contained-front-end.md) (2026-09-29)  
**Date:** 2026-03-07  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

> **Superseded.** Deep Review Round 2 ran the component on PHP 8.4.23 and found that the
> lexer/parser built on this decision called 28 methods that `kariricode/parser` V3.1 does not
> provide (finding R2-02). No template could compile. The decision is kept below for history;
> the current front-end is described in ADR-008.

## Context

The template engine requires tokenisation and AST construction. Two options:

1. **Custom Lexer + Parser** — template-specific implementation from scratch
2. **Extend KaririCode\Parser** — the existing parser component (220k lines, 1,850 tests)

A prior draft of Template V4.0 began implementing `Lexer/Lexer.php`, `Lexer/Token.php`, `Lexer/TokenStream.php`, and `Enum/TokenType.php` from scratch before this decision was formalised.

---

## Decision

Extend `KaririCode\Parser\Lexer` and `KaririCode\Parser\Parser` rather than reimplementing.

- `TemplateLexer extends KaririCode\Parser\Lexer` — adds template delimiter detection (`{{`, `{%`, `{#`, `{!!`, `<x-`) on top of the base PHP expression scanner.
- `TemplateParser extends KaririCode\Parser\Parser` — adds template grammar rules (if/for/block/extends/component) on top of the base expression parser.
- All 18 AST node types extend `KaririCode\Parser\AST\Node`.
- `AbstractAstVisitor extends KaririCode\Parser\AST\Visitor`.

---

## Consequences

**Positive**
- Zero duplication of ~40k lines of lexer/parser infrastructure
- Inherits 1,850 existing Parser tests at no cost
- Template AST is structurally compatible with Parser AST — same visitor pattern, same traversal API
- Future `{% php %}` or PHP-expression embedding requires zero new infrastructure

**Negative**
- `kariricode/parser ^3.1` becomes a hard dependency (acceptable — both are KaririCode components)
- TemplateLexer must respect the Parser's extension API (`registerTokenTypes`, `registerKeywords`)

## Alternatives Considered

**Custom lexer + parser from scratch:** Rejected — would duplicate ~40k lines of battle-tested infrastructure. The initial V4.0 draft began this approach (custom `Lexer/Lexer.php`, `Lexer/Token.php`, `Lexer/TokenStream.php`, `Enum/TokenType.php`) before this decision formalised the reuse.

**Use nikic/php-parser:** Rejected — designed for PHP source parsing, not template syntax. Template delimiters (`{{`, `{%`, `{#`) have no mapping in PHP grammar. Would require a pre-processing step converting template syntax to PHP before parsing, losing all template-specific error messages.

---

## ARFA 1.3

| Principle | Original intent | Outcome |
|---|---|---|
| P2 Reactive Flow | Compose the front-end from an existing ecosystem parser | Failed in practice (R2-02); P2 is also not claimable at Level 1 (E-009) |
| P4 Protocol Agnostic | One tokenizer shared across KaririCode components | Not achievable: Parser V3.1 is PHP-language specific |

## References

- KaririCode\Parser V3.1 (chat: kariricode-parser v3.1 ARFA 1.2)
- ARFA 1.3 P2: Reactive Flow Composition — original rationale (P2 requires Level 2, E-009)
