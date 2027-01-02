# QD-V4120-COMPLIANCE: kariricode/template

Quality record of version 6.1.0 against KaririCode Specification 4.12.0 (§29.4).
The gates ran on 2027-01-02 on revision [`ff1c261ef`](https://github.com/KaririCode-PHP/template/commit/ff1c261ef12b6d63828025b0d1039ccf01059d38),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commit after it adds the version, its date and these results, and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, is decided from the receipt of the exact commit of the release (§24.7), so its
result cannot be in this file: the GitHub release publishes the receipt and the SHA-256 of its `SHA256SUMS`.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 198 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 894 methods within the budgets, 1 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 126 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | template-render: 69,493,017 opcache (+0.02%), 52,578,901 jit (+0.01%) instructions per steady pass; the change is against 6.0.0, counted on the same machine | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 3,529 tests, 14,384 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.24% (4,429 of 4,463), domain 99.46% (4,024 of 4,046); branches not counted for this version | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 90%, 7,328 mutants, 676 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 41 tests, 300 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 1,006 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 108 run, 3 illustrative | pass |

The one warning of `kcode spec:check` says that DevKit 1.15.0 checks against Specification 4.11.0. Neither 4.11.1 nor
4.12.0 changed a check of that command.

Complexity accepts 1 legacy breach (§13.2), listed in `tools/complexity-baseline.json`:

- `RenderResult::__construct` (parameters): Its five promoted readonly parameters are its fields. The class derives $mimeType through a get hook, which a readonly class cannot declare (E-040), so the exemption for readonly parameter objects does not apply.

## Reproduction

[CI run 53234086510](https://github.com/KaririCode-PHP/template/actions/runs/53234086510) ran every check above except coverage and the instruction counts,
which CI does not repeat. Another job ran the same 3,529 tests with PHP 8.5.14 and the lowest dependencies, and all pass.

Coverage of the lines ran on the same revision with PHP 8.4.29 and PCOV. The domain is `src/Core`.
The instruction counts of 6.0.0 and of this revision ran on one machine, in containers without network, with PHP 8.4.29 and the
Valgrind of Debian.

## Not automated

Two gates wait for a reviewer, and are **open** for 6.1.0:

- **G2, the content:** C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6).
- **G3:** a manual review for P0 issues.

The corrections since 6.0.0 were written or integrated by an AI agent (Claude), which does not review its own work. G4 is met:
`composer.json` declares both levels, and the conformance tests check it. The review of 6.0.0 is in
[its record](https://github.com/KaririCode-PHP/template/blob/v6.0.0/docs/quality/QD-V4120-COMPLIANCE.md); it does not cover what changed since.
