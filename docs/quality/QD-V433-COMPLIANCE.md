# QD-V433-COMPLIANCE: kariricode/template 4.0.0

- **Status: PASS** (automated gates)
- **Date:** 2026-11-27
- **Component:** kariricode/template 4.0.0; kariricode/contract ^2.11 (2.12.1 locked); kariricode/exception 2.0.2
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally and in CI: run
[46099596274](https://github.com/KaririCode-PHP/template/actions/runs/46099596274)
passed the gates on PHP 8.4 and the suites on PHP 8.5.13 with the lowest
dependencies, at `1285b4a`. The status turns FAIL if a gate fails. PASS
covers the automated gates (G1, G4, G5, G6); G3 needs a second reviewer
(§8). No score is assigned (E-006).

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

Coverage amended 2026-12-07: the integration tests no longer name a
`#[CoversClass]`, so every line they run counts as covered, and Infection
mutates it (§1, §7). Lines covered went from 73.94 % to 92.97 %, mutants
from 2,882 to 3,528, and the MSI from 87.23 % to 85.49 %, above the gate.

Escaping amended 2026-12-07: writing the ASVS 5.0 map in SECURITY.md showed
eight ways a value could run as script (event handlers, JavaScript strings
and template literals, `srcdoc`, the start of a URL, runtime includes
inside a script). ADR-005 records the fix; each payload ran in Chromium
against the previous engine and does not run against this one (§5). The
gates were measured again: 840 tests, 3,909 mutants, MSI 86.93 % (§1, §7).

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-11-27 (§2); every row but Security again on
2026-12-07, after the escaping review. CI reported the same tests and, on 2026-11-27,
the same mutants (2,882: 2,363 killed, 49 timed out, 18 errored, 84 syntax
errors, 368 escaped).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass | 840 tests, 1,730 assertions: unit 657, integration 153, conformance 30 | pass |
| Conformance | `composer test-conformance` | all pass | 30 tests: `ArfaConformanceTest` (27 rules, §3), `CodeBlockRegistryTest` 3 | pass |
| PHPStan | `composer phpstan` | level max on `src` and the shared tools, with the cognitive rule | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; 99.8159 % of types inferred | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 134 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 491 methods; 1 accepted breach (`RenderResult::__construct`, ADR-010); soft budget: `AbstractCodeGenerator` and `AbstractAstVisitor` 17 public methods each (10), reported only | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 | 3,909 mutants over 93.58 % of the lines: 3,090 killed, 75 timed out, 28 errored, 205 syntax errors, 511 escaped; MSI 86.93 %, covered-code MSI 86.93 %; mutation code coverage 100 % (§7) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the runtime lock or in `.kcode/composer.lock`; secret scan 0 findings (self-test ok) | pass |

Coverage with PCOV, suites `unit` and `integration`: lines 93.58 %
(2523/2696), methods 80.26 % (374/466), classes 52.38 % (44/84). Unit tests
count for the classes they name in `#[CoversClass]`; integration tests name
none, because each renders through the whole pipeline, so every line they
run counts (amended 2026-12-07; on 2026-11-27, with a `#[CoversClass]` on
the integration tests too, lines were 73.94 %).

The suites also pass against the lowest versions the constraints allow, in
CI on PHP 8.5.13: kariricode/contract 2.11.0, kariricode/exception 2.0.2,
psr/log 3.0.0, psr/event-dispatcher 1.0.0, psr/simple-cache 3.0.0 and
league/commonmark 2.10.2.

`composer sbom` wrote a CycloneDX 1.5 document with 5 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2,
psr/event-dispatcher 1.0.0, psr/log 3.0.2, psr/simple-cache 3.0.0) and 122
development components marked `excluded`.

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV 1.0.12 |
| Toolchain | KaririCode Devkit 1.2.2 with the root configs (ADR-010): PHPUnit 11.5.56, PHPStan 2.3.7, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, tomasvotruba/cognitive-complexity 1.2.0 |
| Lock | `composer.lock` with the runtime and league/commonmark, resolved from Packagist with a clean Composer home; no path repository |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` TM 7000–7099 |
| Error codes | `TmCode`, 30 codes in 7001–7069, prefix TM; CODE-BLOCKS.md row claimed, released when 4.0.0 is tagged (ADR-011) |

## 3. Conformance Rules (§29.2)

`tests/Conformance/Rules.php`, run by `ArfaConformanceTest`; all 27 pass.

| ID | Rule |
|---|---|
| F01 | §25: strict types and PER-CS file header |
| F02 | PSR-4: one type per file, FQCN matches path |
| F03 | §17 C1: type summary states a domain role, not a tautology |
| F04 | §17 C2–C4: Preconditions, Side effects and Example in every type docblock |
| F05 | §17 C4: every docblock example compiles |
| F06 | §17 C5: cites Spec V4.3.3 and an external @see |
| F07 | §3/§4: ARFA principles valid for the declared level (E-009) |
| F08 | §17 C5: Spec citations point to sections that exist in V4.3.3 |
| F09 | §18: no `Interface` suffix |
| F10 | §18: no Manager/Helper/Util names |
| F11 | §18 / E-001: no toArray(), fromArray() or jsonSerialize() |
| F12 | §18: no zero-argument get*/set* accessors |
| F13 | §18: inheritance depth ≤ 2 inside the component |
| F14 | §11 / E-040: no hook on a readonly property |
| F15 | §5.2 / E-040: hooked value objects keep every backed property readonly |
| F16 | §8.4: every exception implements exactly one contract family |
| F17 | E-047: exception messages never interpolate rejected values |
| F18 | E-046: `fn(` without a space |
| F19 | §25: section markers are exactly 72 columns |
| F20 | §25: imports used, sorted, no inline \KaririCode\ names |
| F21 | §23: no debug output or @author/@package/@license tags |
| P01 | §29.3 G4 / E-044: extra.kariricode declares arfa, asvs and spec |
| P02 | §31: runtime dependencies are PHP, extensions, kariricode/contract, kariricode/exception and PSR interfaces |
| P03 | §29/§32: quality tools pinned in devkit.php at the required levels (PHPStan max, Psalm 1, PER-CS) |
| P04 | §19/§29/§32: package layout (suites, docs, SECURITY.md, CI, SBOM tool) |
| P05 | §32: CI actions pinned by full commit SHA |
| P06 | §17/§31: README, CONTRIBUTING error codes, ADR format |

`CodeBlockRegistryTest` checks that `TmCode` is a valid code table, that
CODE-BLOCKS.md of kariricode/exception gives this package its block and
prefix, and the documented layout; `ErrorCodesTest` checks that every
exception sits on a family base and carries its `TmCode`.

## 4. Error Model (§8)

Failures carry a `TmCode` (`$errorCode`; `getCode()` is its integer) and the
rejected identifier in `$subject`, never in the message (E-047). Compilation
failures carry the template name and position (`SourcePosition`). Each
exception extends the kariricode/exception base of one contract family
(ADR-011); `catch (TemplateException $e)` catches all of them.

## 5. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---------|------|
| Output escaped for its HTML context (text, attribute, unquoted attribute, URL, script, event handler, style, comment, `srcdoc`); event handlers and `srcdoc` escaped twice | `EscapingTest::outputIsEscapedForItsContext`, `EscapeContextDetectorTest`, `EscaperServiceTest::everyContextPicksItsStrategy` |
| An output inside a JavaScript string, template literal or regular expression fails compilation (TM_7070) | `EscapingTest::anOutputInsideAJavaScriptLiteralFailsCompilation`, `JavaScriptScannerTest`, `EscapeContextDetectorTest::itTellsWhenAnOutputWouldSitInsideAJavaScriptLiteral` |
| Runtime includes, components and slots land only in HTML text (TM_7071) | `IncludeAndComponentTest::markupCompiledElsewhereMustLandInText`, `aSlotBodyStartsInTextWhereverTheComponentIs` |
| The URL start survives leading whitespace and empty outputs | `EscapeContextDetectorTest::urlContextLastsUntilLiteralTextTheUrlParserKeeps`, `EscapingTest` (`url after an output`, `url after whitespace`) |
| Compiled escaping matches the runtime escaping | `EscaperServiceTest::compiledEscapingMatchesTheRuntimeOne`, `runtimeAndCompiledEscapingAgreeOnEveryValue` |
| URL attributes refuse every scheme but http, https, mailto, tel, ftp and sms; relative URLs pass | `EscaperServiceTest::urlContextAllowsOnlySafeSchemes` |
| Template and context values are never evaluated as code | `EscapingTest::templateCodeInjectionIsImpossible`, `EscapingTest::contextValuesAreNeverEvaluated` |
| Sandbox allow-lists checked before execution, for render and stream | `FormatsSandboxCacheTest::sandboxRejectsDisallowedConstructsBeforeExecution`, `FormatsSandboxCacheTest::sandboxAlsoGuardsStreaming` |
| No getter fallback in the sandbox | `FormatsSandboxCacheTest::sandboxNeverUsesGetterFallback` |
| A compiled template is not served after a layout or an inlined partial changes (`Smart`) | `FormatsSandboxCacheTest::smartCacheInvalidatesWhenAParentChanges`, `FormatsSandboxCacheTest::smartCacheInvalidatesWhenAnInlinedPartialChanges` |
| No secrets committed | `kcode secret:scan` and its self-test |

SECURITY.md keeps the threat model and the residual risks.

## 6. Judgment Calls

| Topic | Decision | Reason |
|-------|----------|--------|
| Runtime dependencies | kariricode/contract, kariricode/exception, `psr/log`, `psr/event-dispatcher`, `psr/simple-cache` | the PSR packages and the contract are interface-only; kariricode/exception builds on the contract alone (P02) |
| Accepted complexity breach | `RenderResult::__construct` takes five promoted readonly fields | the class derives `$mimeType` through a get hook, which a readonly class cannot declare (E-040, ADR-010) |
| Public methods ≤ 10 (soft) | `AbstractCodeGenerator` and `AbstractAstVisitor` over the budget | one visit method per AST node kind |
| PER-CS 3.1 | checked with `@PER-CS`, which implements 3.0 | conformance rules F01 and F18 check the 3.1 changes (E-046) |
| Psalm | `PropertyNotSetInConstructor` suppressed one by one for get-only virtual properties | Psalm 6.19 does not model them |

## 7. Mutation Testing

| Measure | 2026-11-27, before the new tests | 2026-11-27 | 2026-12-07, integration coverage counted | 2026-12-07, escaping review |
|---------|-------|-------|-------|-------|
| Lines covered | 73.94 % | 73.94 % | 92.97 % | 93.58 % |
| Mutants (covered code) | 2,779 | 2,882 | 3,528 | 3,909 |
| Detected (killed, timed out, errored, syntax errors) | 2,013 | 2,514 | 3,016 | 3,398 |
| Escaped | 766 | 368 | 512 | 511 |
| MSI | 72.44 % | 87.23 % | 85.49 % | **86.93 %** (gate: 80 %) |

The first measurement, with Infection 0.35.5 from the toolchain, stayed
under the gate. Tests for the compiler, lexer, parser, expression language,
core filters, escaping and the engine's cache and streaming raised it; one
of them found R2-49 (DEEP-REVIEW-R2), fixed in this release.

Infection 0.35 mutates only the code the tests cover, as PHPUnit attributes
it. Until 2026-12-07 every test named a `#[CoversClass]`, so the lines the
integration tests ran in other classes were not counted (73.94 % of the
lines) and not mutated; with the integration tests counting everything they
run, 93.58 % of the lines are mutated and the gate holds. `--with-uncovered`
would count the remaining 6 % as escaped. Most escaped mutants sit in
`TemplateParser` (81), `AbstractCodeGenerator` (44), `ExpressionCompiler`
(38) and `CoreExtension` (33). Surviving mutants include
equivalent ones: variants of the hidden namespace of `from` imports that stay
unique, the `Never` arm of the cache check, which no cached entry reaches,
steps of the escaping detector that re-read a character it has already
classified, and, in the escaping review's code, the 64-character bound of
the JavaScript scanner's tail, which only a run of more than 64 `+` or `-`
signs could observe.

## 8. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | 6 % of the lines (173 of 2,696) run in no test, so Infection does not mutate them; resolved on 2026-12-07: the 19 % that ran only in integration tests are now counted and mutated | tests reach the remaining lines and the gate holds with the added mutants |
| 3 | Known limits: per-process compiled cache, buffered streaming, literal `extends` only, no analysis of dynamic tag and attribute names, no CPU or memory bound in the sandbox, a JavaScript lexer rather than a parser (a regular expression read as a division misleads it up to the end of that line; ADR-005) | V4.1 (DEEP-REVIEW-R2, SECURITY.md) |
