# Deep Review — Round 2

**Date:** 2026-09-29  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Environment:** PHP 8.4.23 CLI (NTS), PHPUnit 11.5.56, PHPStan 2.2.16

Round 1 was a static review. Round 2 executed the component for the first time. The
snapshot under review could not compile or render any template (R2-01 to R2-04). The
front-end was rewritten (ADR-008), and every finding below has a regression test or a
tool check.

```
execute on PHP 8.4 ─► reproduce ─► fix ─► regression test ─► PHPStan L8 ─► QD audit
```

## Blocking defects (runtime-proven)

| ID | Finding | Fix | Evidence |
|---|---|---|---|
| R2-01 | `final readonly class` + property hook is a fatal error in PHP 8.4 (`TemplateSource`, `RenderResult`). ARFA E-002 prescribes this shape (erratum, SPEC-001 §5) | `final class` + `public readonly` + get-only hook | `ValueObjectsTest` |
| R2-02 | Parser/lexer called 28 methods absent from `kariricode/parser` V3.1 | Self-contained lexer/parser (ADR-008) | whole suite |
| R2-03 | `EmailCodeGenerator` extended a `final` class | `email` → `HtmlCodeGenerator` | `FormatsSandboxCacheTest` |
| R2-04 | Expressions emitted as raw PHP: operators broken, `{{ system('id') }}` executed in sandbox | Closed `ExpressionCompiler` | `ExpressionCompilerTest`, `EscapingTest` |

## Correctness and security defects

| ID | Finding | Fix | Evidence |
|---|---|---|---|
| R2-05 | Loop variables never reached the context | Scoped loops + `loop.*` | `RenderingTest` |
| R2-06 | Every `"` rendered as `\"` (addslashes in single quotes) | `var_export` literals | `RenderingTest` |
| R2-07 | JSON/text generators dropped `if`/`for`/`set`/`include` | `AbstractCodeGenerator` | `FormatsSandboxCacheTest` |
| R2-08 | RSS/Atom emitted unescaped XML | `XmlCodeGenerator` (ENT_XML1) | `FormatsSandboxCacheTest` |
| R2-09 | Components: TypeError, props not evaluated, slots dropped | Registry accepts arrays; props compiled; slots buffered | `IncludeAndComponentTest` |
| R2-10 | Compiled cache stale after a layout edit | Dependency hashes + `Smart` | `FormatsSandboxCacheTest` |
| R2-11 | URL context `rawurlencode`d whole URLs (all links broken) | Scheme allow-list at value start | `EscaperServiceTest` |
| R2-12 | Byte-wise CSS/unquoted escaping corrupted UTF-8 | Code-point escaping | `EscaperServiceTest` |
| R2-13 | `null` into string filters → TypeError (incl. i18n filters) | Null-tolerant filters | `CoreExtensionTest` |
| R2-14 | Sandbox used a function denylist; tags never enforced | Allow-lists on exact metadata | `FormatsSandboxCacheTest` |
| R2-15 | `FileLoader` named templates by basename | Logical names | `ContextAndLoaderTest` |
| R2-16 | Unknown tags silently ignored | `TM_7012` | `TemplateParserTest` |
| R2-17 | `nl2br`/`markdown`/`dump` double-escaped | `SafeString` | `EscapingTest` |
| R2-18 | Unquoted URL attribute (`href={{ u }}`) allowed attribute injection via spaces | `UrlUnquoted` context | `EscapingTest` |
| R2-19 | Attribute name split across fragments (`href{# #}=`) disabled the URL check | WHATWG-style tokenizer states | `EscapeContextDetectorTest` |
| R2-20 | Whitespace optimizer turned `{{ a }} {{ b }}` spacing into a newline | Collapse only newline indentation; skip `<pre>` | `OptimizerTest` |
| R2-21 | `~` bound tighter than `+`/`-` (`"n=" ~ 1 + 1` failed) | PHP 8 / Twig 3.15 direction | `ExpressionCompilerTest` |
| R2-22 | Runtime wrapped coded exceptions into 7020 | Coded exceptions propagate | `IncludeAndComponentTest` |
| R2-23 | `TemplateContext::with()/merge()` bypassed the schema | Derived contexts re-validated | `ContextAndLoaderTest` |
| R2-24 | `CachedLoader::forget()/forgetGlob()` could never match; `CacheException` unused | Entry per name, hash-validated; `TM_7060` | `CachedLoaderTest` |
| R2-25 | `max([])`/`min([])` threw `ValueError` | Return `null` | `CoreExtensionTest` |
| R2-26 | Unknown format silently compiled as HTML | `FormatType` + `TM_7003` | `FormatsSandboxCacheTest` |
| R2-27 | `#[TemplateVar(raw: true)]` documented but not implemented | `SafeString` export | `ContextAndLoaderTest` |
| R2-28 | False documentation: O(1) streaming, MJML e-mail, cache warm-up command, "compiled cache" clear, readonly-class VOs | Docs corrected to measured behaviour | review |
| R2-29 | `template:compile` forced `html` on every template | Each template's own format | `ConsoleCommandsTest` |
| R2-30 | `RenderResult::fromCache` never set (telemetry wrong, debug log branch dead) | Engine reports compiled-cache hits | `BridgesTest` |
| R2-31 | `PropertyInspectorBridge` fallback diverged from `DpoContextAdapter` | Delegation | `BridgesTest` |
| R2-32 | Named arguments rejected in output filter chains | Supported | `RenderingTest` |
| R2-33 | `ext-mbstring` / `ext-ctype` used but undeclared | Declared in `require` | audit P03 |
| R2-34 | Union-typed visitors hid ~50 static-analysis errors; 16 non-PSR-12 headers; wrong PHPDoc prop shape | Precise types; headers normalised; shapes fixed | PHPStan L8, audit F15/F16 |

## Specification conformance (found while correcting E-002)

| ID | Finding | Fix | Evidence |
|---|---|---|---|
| R2-35 | Spec V4.0 E-002 (§3.4, §5.1, §5.2) prescribed `get` hooks on `readonly class`; PHP 8.4 rejects every hook on readonly properties. Any component following the old §5.2 cannot load | Token scanner `tools/arfa-e002-scan.php` (conformance rule F14). The erratum proposal written here was withdrawn: Spec V4.3.3 E-040 already resolves it | `ArfaE002ScannerTest` (scanner vs. compiler) |
| R2-36 | Docblocks written in this round cited Spec sections that do not contain the cited rule (63× "§3"/"§7"), plus a "§1.3" contract rule with no source in the Spec | Every citation re-pointed to a verified section (§3.1–3.4, §4–§7, §10 #n) or erratum; audit F17 | audit F17 |
| R2-37 | 34 files claimed ARFA P2/P3, which the Spec reserves for Level 2 runtimes (E-009); this component declares Level 1 | Principles limited to P1/P4/P5 in code and docs; audit F03 is level-aware | audit F03 |
| R2-38 | `NodeKind` was a backed enum without an external contract (§5, E-003) | Pure enum | audit, test suite |

## Migration to Spec V4.3.3 and kariricode/contract 2.11.0 (2026-10-04)

Measured with the current Spec, not V4.0, and against a fixture of contract 2.11.0 (the
2.8.6 dist from Packagist plus the 2.11.0 types this package uses).

| ID | Finding | Fix | Evidence |
|---|---|---|---|
| R2-39 | 12 `object` parameters and 20 `method_exists()` calls coupled the package to the ecosystem by duck typing (§31) | PSR-14, PSR-3, PSR-16 and contract `Processor`; four bridges without a contract removed (ADR-009) | PHPStan max, Psalm 1, `IntegrationsTest` |
| R2-40 | 0 of 11 exception classes implemented a contract family (§8.4) | One family per class; abstract base implements `ExceptionInterface` | conformance F16 |
| R2-41 | 14 zero-argument `get*()` accessors (§18) | Properties and interface properties `{ get; }` | conformance F12 |
| R2-42 | Formats passed as strings through the public API (§18 string flags) | `FormatType` everywhere; strings converted at the edge (TM_7003) | tests, PHPStan |
| R2-43 | 24 factories interpolated values into messages; at least 7 echoed rejected input (E-047) | Generic messages; rejected identifier in `$subject` | conformance F17 |
| R2-44 | 82 `fn (` with a space (E-046); no formatter configured | PER-CS through PHP-CS-Fixer | conformance F18, `cs-check` |
| R2-45 | PHPStan at `max`: 59 findings (0 at level 8); no Psalm | 0 at `max`; Psalm error level 1: 0 | `composer phpstan`, `composer psalm` |
| R2-46 | C2–C4 missing in 70 of 99 docblocks (§17); 10 examples written during the migration did not compile | 99/99 with Preconditions, Side effects and Example; every example compiles | conformance F04, F05 |
| R2-47 | No CI, SBOM or vulnerability audit (§32) | CI with SHA-pinned actions, CycloneDX 1.5 SBOM, `composer audit`; lock pending the contract tag | conformance P04, P05 |
| R2-48 | `composer.json` used the V4.0 metadata shape (`extra.arfa`) without ASVS level or spec key (§29.3 G4, E-044) | `extra.kariricode.{arfa, asvs, spec}` | conformance P01 |

## Mutation testing (2026-11-27)

Found while raising the mutation score to the §19.4 gate (ADR-010): a test that tells an
inlined partial from a runtime include had no counterpart in the suite.

| ID | Finding | Fix | Evidence |
|---|---|---|---|
| R2-49 | `CacheStrategy::Smart` kept a stale compiled template after a partial inlined at compile time changed: the include optimizer's loader was an arrow function, which captured the dependency map by value, so the partial's hash never reached `dependencyHashes` (R2-10 covered layouts only) | The loader closure takes the map by reference | `FormatsSandboxCacheTest::smartCacheInvalidatesWhenAnInlinedPartialChanges`, `TemplateCompilerTest` |

## Open items (V4.1 candidates, documented as limits)

- Persistent compiled cache (on-disk + OPcache) and a real cache warm-up command.
- Incremental streaming (`stream()` is buffered today).
- Dynamic `extends`; smart attribute omission for `null`/boolean values (ADR-006).
- The escaping detector does not analyse dynamic tag/attribute names or markup printed with `{!! !!}` (ADR-005).
- Release: `kariricode/contract` resolves from Packagist and `composer.lock` is committed (ADR-010); the release tag follows a green CI run (§32).
- Sandboxed rendering does not bound CPU or memory (SECURITY.md).
