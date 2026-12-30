# ADR-012: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, a Render Lane

**Status:** Accepted  
**Date:** 2026-12-17  
**Amended:** 2026-12-30 (6.0.0 keeps what 5.1.0 deprecated; it waits for 7.0.0)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V5.1.0  
**Amends:** ADR-011 (codes, families and the class tree stay as it set them)

---

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking its text or a
part of it from its caller; what a handler needs in typed properties; the
exception built in the named constructor that states the rule, never by a
helper for several of them; a private constructor, or, where it cannot be
private yet, one deprecated until the next major release
(`kariricode/exception` ADR-006); and a message that never repeats a
rejected value (E-047). An inline override of an analyser names the tool
limitation beside it (E-077), a test carries `#[Test]` and no `test` prefix
(§19.8, E-091), and a component on the request path declares instruction
lanes that read what they produce (§13.4, E-078, E-094).

5.0.0 had eight named constructors that took a text:
`SyntaxException::invalidExpression($expression, $line, $detail)`, called
with twenty-six details by `TemplateParser` and `ExpressionCompiler`, and
`unexpectedTag($tag, $line, $detail)`, with two;
`CompilationException::importFailed($template, $reason)`, with three
reasons, `unsafeOutputPosition($enclosure, $line)`, with three enclosures,
and `markupOutsideText($construct, $line)`, with three constructs;
`ComponentException::invalidProps($name, $detail)`,
`RenderException::contextValidationFailed($template, $detail)` and
`SecurityException::policyViolation($detail)`. `ExpressionCompiler` wrote
the token it stopped at and the punctuation it needed into the detail,
through `unexpected()`, a method that built the exception for its nine
throw sites, and every compile-time failure went through
`CompilationException::located()`, which built it for all of them
(E-074). No exception carried typed data beyond `$subject` and
`$position`. Sixteen inline overrides gave a reason of the domain, none of
a tool, and two changed nothing; one test had a `test` prefix. Rendering
had no lane.

## Decision

1. **One rule per named constructor.** `SyntaxException` gains
   `tagUnexpected()`, `extendsNotFirst()`, `tagUnknown()`,
   `expressionInvalid()`, one constructor for each of the twenty-six details
   (`expressionEmpty()` … `parenthesesUnbalanced()`), `tokenUnexpected()`
   and one constructor for each punctuation the grammar needs:
   `openingParenthesisMissing()`, `closingParenthesisMissing()`,
   `closingBracketMissing()`, `closingBraceMissing()` and `colonMissing()`.
   `CompilationException` gains `importNeedsCompiler()`,
   `importNeedsLoader()`, `importedMacroMissing()`,
   `outputInJavaScriptString()`, `outputInTemplateLiteral()`,
   `outputInRegularExpression()`, `includeOutsideText()`,
   `componentOutsideText()` and `slotOutsideText()`. `ComponentException`
   gains `requiredPropMissing()` and `propOfAnotherType()`;
   `RenderException` gains `requiredVariableMissing()` and
   `variableOfAnotherType()`; `SecurityException` gains
   `customRuleBroken()`, for the rules of a custom policy. Every call site
   throws them. The generator
   chooses among the output and markup rules with a `match` over the closed
   sets that `JavaScriptScanner::enclosure()` and `placeMarkup()` now
   declare. Messages keep their wording.
2. **Built where the rule is stated (E-074).** Each named constructor
   builds its exception, and `ExpressionCompiler` throws it where it finds
   the fault, passing the kind of token from `$this->current()`;
   `unexpected()` goes and `located()` stays, deprecated, for subclasses
   outside the package, and the shared parts are two queries, `at()` for
   the message's line and `position()` for the `SourcePosition`.
3. **Typed failure data**, `public private(set)`, set after `new`:
   `SyntaxException::$found` (the `TokenType` found where a rule needed
   another; its message names the kind of token, never its text);
   `ComponentException::$prop`, `$expectedType`, `$givenType`;
   `RenderException::$variable`, `$expectedType`, `$givenType`,
   `$maxDepth`; `SecurityException::$ruleName`. Prop, variable and rule
   names, which the application chose, are quoted through
   `kariricode/exception`'s `quote()`; what a sandboxed template wrote stays
   out of the message.
4. **Deprecated until 7.0.0, with their 5.0.0 behaviour:**
   `SyntaxException::unexpectedTag()` and `invalidExpression()`;
   `CompilationException::importFailed()`, `unsafeOutputPosition()`,
   `markupOutsideText()` and `located()`; `ComponentException::invalidProps()`;
   `RenderException::contextValidationFailed()`; and
   `SecurityException::policyViolation()`, which custom policies called with
   their own text and now replace with `customRuleBroken()`.
5. **What waits for 7.0.0.** `CompilationException` stays open, the base
   of `SyntaxException` and `TokenizationException`, so `catch
   (CompilationException $e)` keeps catching every compile-time failure;
   its protected constructor, which both inherit, is declared
   `@deprecated 5.1.0 Private in 7.0.0`, and `psalm.xml` lets the two
   subclasses call it. A class for each failure, the private constructors
   and the removal of the deprecated constructors also wait for 7.0.0.
   `ExceptionShapeTest` lists them. The notes of 5.1.0 named 6.0.0 for
   this. That version became the one that refuses some templates (ADR-014).
   It removes no class, method or property of 5.2.0, so an upgrade asks for a
   check of the templates and not for a change of every handler as well.
6. **Inline overrides.** Removing all of them was tried, together and one
   by one: two `@var` tags of `ExpressionCompiler` change nothing and go;
   each of the others still hides a Psalm or PHPStan error and names the
   limitation beside its domain note: `MixedAssignment` for any mixed
   value, even one narrowed next (eleven, two of them where the values are
   arbitrary by design); a method called by a name known
   only at runtime, which Psalm cannot type; a closure's array parameter,
   whose key type the analysers cannot read; and the container's `mixed`,
   which the analysers narrow only from a check.
7. **Tests.** The test with a `test` prefix takes the name of the behaviour
   it checks (§19.8). `RuleConstructorsTest` checks each rule's code,
   message, line and data; `ExceptionShapeTest` and `TestNamesTest` join
   the conformance suite.
8. **A render lane.** `template-render` renders an order list that extends
   a layout, loops over 20 orders, prints in text and in attributes, calls
   a filter and an imported macro and branches on each row, 100 times per
   pass, from templates in memory that compile once, so it counts rendering
   and no file system. It reads every page, disables the cycle collector
   and fails when the count of rows or of page lengths differs from the
   expected one. Instructions per steady pass on PHP 8.4.28,
   `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 118,765,900 | 118,757,327 |
   | jit | 107,473,187 | 107,463,098 |

   The runs set `opcache.file_update_protection=0` through
   `PHP_INI_SCAN_DIR`: with its default of 2 seconds, Devkit 1.9.0 can count
   about 240,000 more instructions in the first lane of a run. A page costs
   about 1.2 million instructions; each iteration of a loop builds the
   `loop` array of eight entries whether the body reads it or not.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| One named constructor per class that takes the rule from an enum | one constructor would state many rules; §8.4 asks for one rule each |
| Keep `$enclosure`, `$construct`, `$near` and `$expected` as fixed text chosen by the compiler | they are parts of the text taken from the caller; any caller of the public constructor could write the message |
| Make `CompilationException` final in 5.1.0 | `SyntaxException` and `TokenizationException` extend it, and `catch (CompilationException $e)` is public API (§32.3) |
| Private constructors in 5.1.0 | `new` from a subclass outside the package would break inside 5.x (§32.3) |

## Consequences

### Positive

- A handler reads the token kind found, the prop, the variable, the types
  and the include depth from typed properties; messages are not part of the
  compatibility promise (§32.3), and their wording stays.
- Each failure is thrown at the line that found it, with the line of the
  template in `$position`.
- `composer perf-cachegrind` gates the cost of a render where Valgrind is
  installed.

### Negative

- Thirty-six more named constructors in `SyntaxException`; the class
  carries five codes until 7.0.0 splits it.

## ARFA 1.3

Not affected: failures keep their families, codes and wording; the lane
measures and changes no behaviour.

## References

- KaririCode Specification 4.8.1 §8.4, §13.3, §13.4, §19.8, §29.2, §32.3;
  errata E-047, E-073, E-074, E-077, E-078, E-091, E-094.
- `kariricode/exception` SPEC-001 §2.3 and §4, and its ADR-006
  (https://github.com/KaririCode-PHP/exception/blob/main/docs/adr/ADR-006-the-shape-of-a-failure-class.md).
- ADR-005 (context-aware escaping), ADR-011 (exceptions on the family bases).
