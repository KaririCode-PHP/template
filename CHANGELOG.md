# Changelog

All notable changes to this package are documented here. Format based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [4.0.0] — Unreleased

Deep Review Round 2: first execution on a real runtime (PHP 8.4.23). The previous
V4.0 snapshot could not compile or render any template; see
`docs/quality/DEEP-REVIEW-R2.md` for the full finding list.

### Migration to Spec V4.3.3 and kariricode/contract 2.11.0 (2026-10-04)

**Breaking**

- `TemplateEngine` takes `EngineOptions` (mode, cache, optimize, security policy, PSR-14 dispatcher, PSR-3 logger, contract `Processor`).
- Formats are `FormatType` cases in `render()`, loaders, `TemplateSource`, `CompilationResult` and `RenderResult`.
- Properties replace zero-argument getters: `Extension::$name/$filters/$functions/$globals`, `Component::$definition`, `$engine->compiler/loader/extensions/components`, `CachedLoader::$inner`, `CompilationException::$position`.
- Exceptions implement one `KaririCode\Contract\Exception` family; `TemplateException` is abstract; new `UnsupportedFormatException` (7003); new codes 7023 (`includeUnavailable`) and 7043 (`invalidAstProcessor`).
- Messages no longer contain rejected values (E-047); read `$subject`.
- Typed PSR-14 events replace `TemplateLifecycleEvent`.
- Removed: the duck-typed bridges (events, logging, pipeline, validator, i18n, class discovery, property inspector), the built-in `trans` and `pluralize` filters, `#[TemplateComponent]`, `#[TemplateExtension]`, `ClearCacheCommand`, `CachedLoader::flush()` and `forgetGlob()` (ADR-009).

**Added**

- Requires `kariricode/contract` ^2.11 and the PSR-3/14/16 interfaces; `TemplateServiceProvider` implements `DI\ServiceProvider`; `TemplateCatalog` contract; `MemberAccess`.
- Conformance suite (27 rules), PHPStan max, Psalm level 1, PER-CS, CI with SHA-pinned actions, CycloneDX SBOM, `SECURITY.md`, `QD-V433-COMPLIANCE.md`, ADR-009.
- C1–C5 docblocks on every type, with compiling examples.

**Withdrawn**

- The ERRATUM-E002 proposal: Spec V4.3.3 E-040 already resolves hooks on readonly properties.

### Breaking (front-end rewrite)

- `kariricode/parser` is no longer required; the template front-end is self-contained (ADR-008).
- Expressions are a closed language: raw PHP inside `{{ }}` is a syntax error (`TM_7014`).
- `~` binds looser than `+`/`-` (`"n=" ~ 1 + 1` is `n=2`).
- Exception codes are integers (`getCode()` returns 7001–7060); messages keep the `[TM_70xx]` prefix.
- Unknown tags, filters, functions and formats are errors (`TM_7012`, `TM_7017`, `TM_7018`, `TM_7003`).
- Coded exceptions raised while rendering (components, includes) propagate unwrapped; only foreign throwables become `TM_7020`.
- `EmailCodeGenerator` removed (`email` uses the HTML generator); RSS/Atom use the new `XmlCodeGenerator`.
- The `dd()` template function was removed.
- `NodeKind` is a pure enum (its backed values were never an external contract, Spec §5 / E-003).

### Added

- Template lexer and recursive-descent parser; expression compiler with tests, ranges, hashes, named arguments.
- `loop` variable, `{% set %}` captures, `{% spaceless %}`, `{% verbatim %}`, `{{- -}}` whitespace control.
- Macros with defaults and named arguments; `import`, `from … import`, `_self` imports.
- Template-backed components (`addComponentTemplate`), slots with defaults, dynamic `:props`.
- `t:if`, `t:foreach` (with keys), `t:class` merged with the static `class` attribute.
- `SafeString`, the `UrlUnquoted` escaping context, `FormatType` validation (`TM_7003`).
- `CacheStrategy::Smart` validates dependency hashes of parents, imports and inlined partials.
- PHPUnit suite, PHPStan level 8 config, `tools/qd-audit.php`, CONTRIBUTING, LICENSE.
- `tools/arfa-e002-scan.php` and a proposed erratum for Spec V4.0 E-002 (hooks on readonly types).

### Changed

- Docblock citations point only to verified Spec V4.0 sections; ARFA principles limited to Level 1 (P1, P4, P5).
- LICENSE copyright holder: GrowthCode.

### Fixed

- 17 runtime defects (R2-01 … R2-17) and 21 further findings (R2-18 … R2-38) listed in the review report.
