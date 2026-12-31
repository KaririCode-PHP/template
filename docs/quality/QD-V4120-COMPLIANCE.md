# QD-V4120-COMPLIANCE: kariricode/template

Quality record of version 6.0.0 against KaririCode Specification 4.12.0 (§29.4).
The gates ran on 2026-12-30 on revision [`e317f9123`](https://github.com/KaririCode-PHP/template/commit/e317f9123eec73ee90e5d0021b44fa0bc1e35e3f),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and the day of the release, and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, is decided from the receipt of the exact commit of the release (§24.7), so its
result cannot be in this file: the GitHub release publishes the receipt and the SHA-256 of its `SHA256SUMS`.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 195 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 859 methods within the budgets, 1 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 123 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | template-render: 69,472,134 opcache (-42.35%), 52,559,917 jit (-51.58%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 3,507 tests, 14,315 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.36% (4,212 of 4,239), domain 99.61% (3,856 of 3,871) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 92%, 6,897 mutants, 542 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 41 tests, 300 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 1,006 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 105 run, 3 illustrative | pass |

The one warning of `kcode spec:check` says that DevKit 1.15.0 checks against Specification 4.11.0. Neither 4.11.1 nor
4.12.0 changed a check of that command.

Complexity accepts 1 legacy breach (§13.2), listed in `tools/complexity-baseline.json`:

- `RenderResult::__construct` (parameters): Its five promoted readonly parameters are its fields. The class derives $mimeType through a get hook, which a readonly class cannot declare (E-040), so the exemption for readonly parameter objects does not apply.

## Reproduction

[CI run 52868797353](https://github.com/KaririCode-PHP/template/actions/runs/52868797353) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV: `kcode test --coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-30, on revision
`e317f9123eec73ee90e5d0021b44fa0bc1e35e3f`. The reviewer is an AI agent (Claude) that wrote
four patches in `src/`, 148 added lines and their tests, and the wording of the corrections it asked for, and none
of the other changes. The agent that prepared the release read and tested these patches. Another such agent had reviewed
the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | README, CHANGELOG, SECURITY, CONTRIBUTING, SPEC-001 and the changed ADRs were read against the code. The runnable examples of the README and the 99 docblock examples ran, and the statements of the changelog were tried in 5.2.0 and in this version. The corrections that the reviewer asked for are in this revision. |
| G3: a manual review for P0 issues | Accepted, no P0 | No P1 either. Over three rounds, each on the revision of its time, generated templates were rendered and compared with what the HTML parser of PHP reads in the page: 2.6 million pages of random templates, 1.2 million pages of well-formed ones with an interpreter of its own as judge, 644,204 contents of an element with a directive, 216,408 templates with character references and 95,025 pages with URLs in several parts. Also tried were the sandbox with 96 templates, the compiled files with links, foreign owners and three processes at once, 400 rounds in one worker, and 80 shapes of templates with up to 32,000 repeats. The proof of each earlier finding was run again. What is left are limits that the README names. |
| G4: the declared levels have evidence | Accepted | composer.json, README and SECURITY.md declare ARFA 1.3 level 1 and ASVS 5.0 level 2. V1.2.1, V1.2.2, V1.2.3, V1.3.2, V1.3.7, V5.3.1 and V15.1.3 with V15.2.2, and the threats of script injection and of content that a directive should hide, were checked against the code. The tests that these rows name exist and test the claims. |

The reviewer refused two earlier revisions of this version. What it found there is corrected, and the changelog says what
changes for a user.

The review did not cover Windows or a real browser. CI runs the tests on PHP 8.4 and 8.5.
