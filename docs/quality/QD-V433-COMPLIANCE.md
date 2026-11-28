# QD-V433 Compliance Report — KaririCode\Template V4.0

- **Status: PENDING** (local gates pass; external release steps open, §3)
- **Date:** 2026-10-04
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>
- **Standard:** ARFA 1.3 Level 1 · KaririCode Specification V4.3.3 · OWASP ASVS 5.0 target level 2
- **Environment:** PHP 8.4.23 CLI; PHPUnit 11.5.56; PHPStan 2.2.16; Psalm 6.19.1; PHP-CS-Fixer 3.95.27; `kariricode/contract` 2.11.0 from the bundled fixture

Per E-006 every result below is the output of a tool declared in `composer.json`; nothing is
asserted by hand. The local evidence supports the expectation; the verdict belongs to the
project's CI.

```
composer test ─► test-conformance ─► phpstan ─► psalm ─► cs-check ─► security ─► sbom
```

## 1. Gates (local run)

| Gate | Command | Result |
|---|---|---|
| Unit + integration tests | `composer test` | OK (309 tests, 697 assertions) |
| Conformance, Spec V4.3.3 | `composer test-conformance` | 27/27 rules (table below) |
| PHPStan, level max | `composer phpstan` | No errors |
| Psalm, error level 1 | `composer psalm` | No errors found; 99.7861% of types inferred |
| PER Coding Style | `composer cs-check` | Found 0 of 125 files to fix |
| Known vulnerabilities | `composer security` | No security vulnerability advisories found. |
| SBOM | `composer sbom` | CycloneDX 1.5 written |

PHP-CS-Fixer 3.95 ships rule sets up to PER-CS 3.0. The PER-CS 3.1 changes that Spec E-046
pins (`fn(` without a space, blank line after `namespace`, no hard line limit) are checked
by conformance rules F01 and F18. Psalm suppresses only `PropertyNotSetInConstructor` for
get-only virtual properties, one by one, because Psalm 6.19 does not model them.

## 2. Conformance rules

| ID | Rule | Result |
|---|---|---|
| F01 | §25: strict types and PER-CS file header | PASS |
| F02 | PSR-4: one type per file, FQCN matches path | PASS |
| F03 | §17 C1: type summary states a domain role, not a tautology | PASS |
| F04 | §17 C2–C4: Preconditions, Side effects and Example in every type docblock | PASS |
| F05 | §17 C4: every docblock example compiles | PASS |
| F06 | §17 C5: cites Spec V4.3.3 and an external @see | PASS |
| F07 | §3/§4: ARFA principles valid for the declared level (E-009) | PASS |
| F08 | §17 C5: Spec citations point to sections that exist in V4.3.3 | PASS |
| F09 | §18: no `Interface` suffix | PASS |
| F10 | §18: no Manager/Helper/Util names | PASS |
| F11 | §18 / E-001: no toArray(), fromArray() or jsonSerialize() | PASS |
| F12 | §18: no zero-argument get*/set* accessors | PASS |
| F13 | §18: inheritance depth ≤ 2 inside the component | PASS |
| F14 | §11 / E-040: no hook on a readonly property | PASS |
| F15 | §5.2 / E-040: hooked value objects keep every backed property readonly | PASS |
| F16 | §8.4: every exception implements exactly one contract family | PASS |
| F17 | E-047: exception messages never interpolate rejected values | PASS |
| F18 | E-046: `fn(` without a space | PASS |
| F19 | §25: section markers are exactly 72 columns | PASS |
| F20 | §25: imports used, sorted, no inline \KaririCode\ names | PASS |
| F21 | §23: no debug output or @author/@package/@license tags | PASS |
| P01 | §29.3 G4 / E-044: extra.kariricode declares arfa, asvs and spec | PASS |
| P02 | §31: runtime dependencies are PHP, extensions, kariricode/contract and PSR interfaces | PASS |
| P03 | §29: quality tools at the required levels (PHPStan max, Psalm 1, PER-CS) | PASS |
| P04 | §19/§29/§32: package layout (suites, docs, SECURITY.md, CI, SBOM tool) | PASS |
| P05 | §32: CI actions pinned by full commit SHA | PASS |
| P06 | §17/§31: README, CONTRIBUTING error codes, ADR format | PASS |

**27/27 rules pass.**

## 3. Open before release (§32)

1. Tag `kariricode/contract` 2.11.0. Then remove `dev/` and `composer.dev.json`, run `composer update`, and commit `composer.lock`. `composer security` then audits the locked tree.
2. Get a first green run of `.github/workflows/ci.yml` on GitHub, on PHP 8.4 and 8.5. PHP 8.5 was not run locally.
3. Create a release tag signed with the maintainer's key.

## 4. Known limits (not compliance failures)

The following are documented in the ADRs, `SECURITY.md` and `DEEP-REVIEW-R2.md`:

- The compiled cache is per process.
- Streaming is buffered.
- `extends` only accepts a literal.
- The escaping detector cannot see dynamic tag and attribute names.
- Sandboxed rendering does not bound CPU or memory.
