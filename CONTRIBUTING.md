# Contributing to KaririCode\Template

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)** and the
**KaririCode Specification V4.12.0**. Every rule below is checked by a tool; a pull request is
mergeable only when `composer check` passes.

## Requirements

- PHP 8.4+ with `ext-mbstring` and `ext-ctype`; Composer 2
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`): the
  release that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, installed
  once; pcov or Xdebug for mutation testing

```bash
composer install     # the runtime, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/ (ADR-010)
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
```

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` | OK, no warnings, risky tests or deprecations |
| Conformance (27 rules of `tests/Conformance/Rules.php`) | `composer test-conformance` | OK |
| PHPStan, level max, cognitive complexity ≤ 15 | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` | 0 files to fix |
| Complexity (§13) | `composer complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation`; CI divides it over eight machines (ADR-015) | MSI ≥ 80 and covered MSI ≥ 80 |
| Core\Security | `composer security` | valid manifest, no advisories in either lock, no secrets, the fail-closed tests pass |
| Fail-closed tests: faults and hostile input in a security path end in a refusal | `kcode test --group=fail-closed` | OK, at least one test |
| SBOM | `composer sbom` | CycloneDX 1.5 written to `sbom.cdx.json` |

## Code rules (enforced by the conformance suite)

- **File header (§25)** — `<?php`, blank line, `declare(strict_types=1);`, blank line, `namespace`, blank line, sorted imports. One type per file (PSR-4).
- **Type docblock (§17, criteria C1–C5)**:
  1. the domain role (C1) — never "Represents a…";
  2. `Preconditions:` (C2) and `Side effects:` (C3) — write `none.` when there are none;
  3. `Example:` (C4) — indented code that compiles; the suite lints every example;
  4. `ARFA 1.3 Pn: …` — only P1, P4 or P5, because this is a Level 1 component (E-009);
  5. `Spec V4.3.3 §x …` — a section that exists in V4.3.3 (§1–§33, plus the verified subsections) and an external `@see` (C5).
- **Antipatterns (§18)** — no `get*()`/`set*()` accessors without arguments (use properties or interface properties `{ get; }`), no `Interface` suffix, no `Manager`/`Helper`/`Util`, no `toArray()`/`fromArray()`/`jsonSerialize()`, inheritance depth ≤ 2, no string flags where an enum exists.
- **Property hooks (§11, E-040)** — never on a readonly property. A value object that needs a computed value is either `final readonly class` with a query method, or `final class` whose backed properties are all `readonly` with get-only virtual hooks (rule F15). `php tools/arfa-e002-scan.php src` finds violations without loading code.
- **Formatting (E-046)** — PER-CS; `fn(` without a space; no hard line limit.
- **Exceptions (§8.4, E-047)** — named factories only; each class extends the kariricode/exception base of exactly one `KaririCode\Contract\Exception` family, implements `TemplateException` and passes a `TmCode` case (ADR-011); messages carry code, template and line but never the rejected value, which goes to `$subject`.
- **Integration (§31)** — only `kariricode/contract` and PSR interfaces. No `object` parameters guarded by `method_exists()`, no dependency on sibling components (ADR-009).
- **Coverage** — a unit test names the class it tests in `#[CoversClass]`; an integration test names none, so every line it runs through the engine counts as covered and Infection mutates it.
- **Time** — PHPUnit fails a test that takes more than 10 seconds (`defaultTimeLimit` in `phpunit.xml.dist`; needs ext-pcntl), so a loop that never ends does not hold up the suite or a mutation run. A test class with `#[Large]` has 60 seconds.

## Error-code allocation (7000–7099)

| Code | Named constructors | Family |
|---|---|---|
| 7001 | `TemplateNotFoundException::forName()` | NotFound |
| 7002 | `InvalidTemplateNameException::forName()` | Validation |
| 7003 | `UnsupportedFormatException::forFormat()` | Validation |
| 7010 | `TokenizationException::unclosedDelimiter()` | Configuration |
| 7011 | `TokenizationException::malformedTag()`, `directiveTagMalformed()`, `directiveWithoutQuotes()`, `nameInterrupted()` | Configuration |
| 7012 | `SyntaxException::tagUnexpected()`, `extendsNotFirst()`, `tagUnknown()`, `directiveUnknown()`, `directiveRepeated()`, `directiveMisplaced()`, `blockConditional()` | Configuration |
| 7013 | `SyntaxException::unclosedBlock()`, `branchesOpposed()`, `closingTagMisplaced()` | Configuration |
| 7014 | `SyntaxException::expressionInvalid()`, `tokenUnexpected()`, `openingParenthesisMissing()`, `closingParenthesisMissing()`, `closingBracketMissing()`, `closingBraceMissing()`, `colonMissing()` and one for each rule of the grammar, from `expressionEmpty()` to `parenthesesUnbalanced()` | Configuration |
| 7015 | `CompilationException::inheritanceRequiresLoader()` | Configuration |
| 7016 | `CompilationException::circularInheritance()` | Configuration |
| 7017 | `SyntaxException::unknownFilter()` | Configuration |
| 7018 | `SyntaxException::unknownFunction()` | Configuration |
| 7019 | `CompilationException::importNeedsCompiler()`, `importNeedsLoader()`, `importedMacroMissing()` | Configuration |
| 7020 | `RenderException::executionFailed()` | Runtime |
| 7021 | `RenderException::requiredVariableMissing()`, `variableOfAnotherType()` | Runtime |
| 7022 | `RenderException::includeDepthExceeded()` | Runtime |
| 7023 | `RenderException::includeUnavailable()` | Runtime |
| 7030 | `SecurityException::customRuleBroken()` | Validation |
| 7031 | `SecurityException::disallowedFunction()` | Validation |
| 7032 | `SecurityException::disallowedFilter()` | Validation |
| 7033 | `SecurityException::disallowedTag()` | Validation |
| 7034 | `SecurityException::disallowedMethod()` | Validation |
| 7040 | `ExtensionException::alreadyRegistered()` | Configuration |
| 7041 | `ExtensionException::filterNotFound()` | Configuration |
| 7042 | `ExtensionException::functionNotFound()` | Configuration |
| 7043 | `ExtensionException::invalidAstProcessor()` | Configuration |
| 7044 | `ExtensionException::integrationOfAnotherType()` | Configuration |
| 7050 | `ComponentException::notFound()` | Configuration |
| 7051 | `ComponentException::requiredPropMissing()`, `propOfAnotherType()` | Configuration |
| 7052 | `ComponentException::alreadyRegistered()` | Configuration |
| 7060 | `CacheException::writeFailed()` | Runtime |
| 7061 | `CompiledFileException::directoryUnavailable()`, `directoryLinked()`, `directoryOfAnotherUser()`, `directoryWritableByOthers()`, `fileNotWritten()` | Runtime |
| 7070 | `CompilationException::outputInJavaScriptString()`, `outputInTemplateLiteral()`, `outputInRegularExpression()`, `outputInSrcDoc()`, `outputInReference()`, `outputInSeveralPlaces()`, `markupInTooManyPlaces()` | Configuration |
| 7071 | `CompilationException::includeOutsideText()`, `componentOutsideText()`, `slotOutsideText()` | Configuration |

The named constructors that took a text in 5.0 (`SyntaxException::unexpectedTag()` and
`invalidExpression()`, `CompilationException::importFailed()`, `unsafeOutputPosition()` and
`markupOutsideText()`, `RenderException::contextValidationFailed()`,
`ComponentException::invalidProps()` and `SecurityException::policyViolation()`) keep their
codes, deprecated until 7.0.0 (ADR-012).

Free: 7004–7009, 7024–7029, 7035–7039, 7045–7049, 7053–7059, 7062–7069, 7072–7099.

**Adding a code:** choose the contract family first (it decides the HTTP mapping), take the
next free number in the matching range, add one named constructor per rule, with a fixed
text and no parameter that carries text, whose message names no rejected value (§8.4, E-047), list it in `tests/Unit/Exception/ErrorCodesTest.php` (range and uniqueness), and
regenerate this table and SPEC-001 §6. The ecosystem map lives in the docblock of
`src/Exception/TemplateException.php`.

## Architecture decisions

Changes to a documented decision need an ADR in `docs/adr/` with the Authors line, Context /
Decision / Alternatives / Consequences, an `## ARFA 1.3` mapping and references to primary
sources. Superseded ADRs stay with an updated status.

## Pull-request checklist

- [ ] `composer check` passes
- [ ] New behaviour has a test; bug fixes add a regression test
- [ ] Error codes, SPEC-001 and README updated when public behaviour changes
- [ ] `CHANGELOG.md` entry under *Unreleased*
