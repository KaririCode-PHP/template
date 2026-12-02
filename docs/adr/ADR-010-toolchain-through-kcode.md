# ADR-010: Quality Gates through KaririCode Devkit, Complexity and Mutation Gates

**Status:** Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1)  
**Date:** 2026-11-27  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

Template 4.0 ran PHPUnit, PHPStan, Psalm and PHP-CS-Fixer from
`require-dev`, installed `kariricode/contract` 2.11.0 from a fixture in
`dev/` through `composer.dev.json`, and had no complexity gate, no mutation
testing and no secret scan. Spec V4.3.3 §29.1 names all three, and §13 sets
the budgets: cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4.

kariricode/contract 2.11.0 and 2.12.x are on Packagist. kcode 1.2.x runs
the configs a component commits when `devkit.php` sets `'root_configs' =>
true`, and installs the versions it pins into `.kcode/` with a lock of its
own. kariricode/router, exception, circuit-breaker, dependency-injection,
observability and dataflow run their gates this way, with one shared
`tools/complexity.php`, `tools/sbom.php` and secret scan.

## Decision

| Item | Before | Now |
|---|---|---|
| Tools | `require-dev`: PHPUnit, PHPStan, Psalm, PHP-CS-Fixer | `devkit.php`: PHPUnit 11.5.56, PHPStan 2.3.7 with tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5 |
| `require-dev` | the tools and league/commonmark | league/commonmark only: the Markdown filter's tests need it |
| `kariricode/contract` | the `dev/` fixture through `composer.dev.json` | Packagist, `^2.11`; the fixture is gone |
| `composer.lock` | none | committed, resolved from Packagist with a clean Composer home; `export-ignore` |
| Complexity | none | the ecosystem's `kcode complexity` over `src`; the cognitive rule in `phpstan.neon` over `src` and the shared tools |
| Mutation testing | none | `composer mutation`, `infection.json5`, MSI ≥ 80 and covered MSI ≥ 80, every thread |
| `composer security` | `composer audit` | `composer validate --strict`, audit of the runtime lock and of `.kcode/composer.lock`, the secret scan and its self-test |
| `phpstan.neon.dist` | level max on `src` | `phpstan.neon`: level max on `src` and the shared tools, with the cognitive rule; the package's own scanners (`qd-audit`, `arfa-e002-scan`) stay out, as before |
| `composer check` | tests, conformance, PHPStan, Psalm, style, audit | style, PHPStan, Psalm, complexity, the three suites, mutation |
| CI | the gates on PHP 8.4 and 8.5, with the contract checked out from a fixture | the gates on PHP 8.4 with pcov through kcode, pinned by version and SHA-256; the suites on PHP 8.5 with the lowest versions the constraints allow; dependency review on pull requests |
| `extra` | `error-code-range` `TM_7000-7099`, no branch alias | `TM 7000–7099`, as the other components write it; `branch-alias` `4.x-dev` |

The first measurement found 19 breaches of §13 in `src`. The preceding
commit fixes 18 without changing behaviour: the AST nodes become readonly
classes (every property already was, so their promoted constructors are
parameter objects), `CompilationResult::create()` gives way to the
constructor, and the lexer, parser, expression compiler, code generator,
context adapter and compile command move branches into helpers. One breach
is accepted in `tools/complexity-baseline.json`: `RenderResult::__construct`
takes five promoted readonly fields, but the class derives `$mimeType`
through a get hook, which a readonly class cannot declare (E-040).

The conformance rules follow: P02 allows kariricode/exception (ADR-011),
P03 checks `devkit.php` instead of `require-dev`, and P04 expects
`phpstan.neon`, `infection.json5`, `devkit.php` and `composer.lock`.

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the tools in `require-dev` | their dependencies enter the component's lock and audit surface, and versions drift between components |
| Accept the 19 breaches in the baseline | the budgets would stop meaning anything for the parser and lexer, where they matter most |
| Turn `RenderResult::$mimeType` into a method to make the class readonly | a public API change for one accepted parameter breach |

## Consequences

### Positive

- The same gates, with the same commands, as the other components.
- Complexity and mutation are measured; both locks are audited.

### Negative

- `composer install` alone does not bring the tools; contributors install
  kcode once (CONTRIBUTING.md).

## ARFA 1.3

Not affected: the decision concerns delivery.

## References

- KaririCode Spec V4.3.3 §13, §19, §24, §29, §31, §32; E-040.
- ADR-009.
- kariricode/circuit-breaker ADR-005 and kariricode/observability ADR-020 (the same move).
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
