# ADR-015: Reuse immutable PHP bytecode during mutation testing, and divide the campaign

**Status:** Proposed  
**Date:** 2026-12-30  
**Authors:** Walmir Silva <walmir.silva@kariricode.org> (maintainer; proposed with AI assistance)  
**Component:** KaririCode\Template V6  
**Related:** ADR-010, ADR-013; Parser ADR-023; DevKit PR #142

## Context

Infection starts a fresh PHP process for each mutant. Compiling PHPUnit,
the toolchain and immutable dependencies repeatedly is avoidable work.
Parser ADR-023 demonstrated this improvement with a campaign-local OPcache
file cache; DevKit PR #142 combined it with distributed execution.
Template also generates executable PHP files (ADR-013), so sharing cached
opcodes for arbitrary files would invalidate mutation evidence.

## Decision

Run the existing complete Infection command under a private, campaign-scoped
OPcache file cache on the native PHP CLI. Disable optimization and JIT; retain
the existing sources, mutators, suites, timeout, logging and MSI thresholds.
The blacklist excludes src/, tests/, build/ and the campaign's temporary
directory, including compiled templates and transient fixtures. Preserve
the existing PHP INI scan directory and use a private TMPDIR rather than
forcing sys_temp_dir, so child tests can still select their own directories
within the campaign. Only immutable dependencies and tools are eligible
for the file cache. The directory is private and removed on completion.

The preflight checks effective PHP settings, concurrent campaign isolation,
and repeated evaluation of distinct source variants and generated files
with unchanged timestamps. It fails the mutation command if isolation
cannot be established. The original Infection exit code is retained.

Run the normal gate:

```sh
composer mutation
```

The PHP CLI must provide Zend OPcache and Python 3 must be available.
The cache is restricted to this command; runtime rendering and normal tests
are unaffected. No baseline or acceptance threshold is changed.

## Alternatives Considered

- Cache all PHP files: rejected because mutated and generated code must be evaluated afresh.
- Distribute the campaign immediately: deferred until the pinned tooling supports equivalent aggregation. Done in the amendment below.

## Consequences

- Potentially reduce repeated compilation of immutable dependencies; actual campaign speedup must be measured.
- Requires PHP CLI OPcache and Python 3, and a private disposable directory.

## ARFA 1.3

This is development-tool orchestration only; the library's runtime contracts, error taxonomy and declared ARFA level remain unchanged.

## References

- [Parser ADR-023 implementation](https://github.com/KaririCode-PHP/parser/pull/210)
- [Parser campaign isolation](https://github.com/KaririCode-PHP/parser/pull/212)
- [DevKit campaign optimization](https://github.com/KaririCode-PHP/devkit/pull/142)
- ADR-010 (toolchain), ADR-013 (compiled templates).

## Validation and follow-up

Compare the full baseline and optimized campaign with the same PHP version,
toolchain locks, source tree and CPU allocation. Confirm equal mutation
population and classifications, report wall-clock time and inspect timeouts.
The preflight is not a full campaign equivalence certificate.

The first version of this record deferred the distribution and a narrower
test selection until both could be compared with the complete campaign. The
amendment below has that comparison.

## Amendment, 2027-01-02: covering test cases and a divided campaign

With the OPcache alone, the campaign still took 52 minutes on one machine.
Two things change:

1. **Each mutant runs the test cases that cover it** (`--only-covering-test-cases`),
   not the whole files that hold them, as in Parser, DevKit and most packages.
2. **CI divides the source files over eight machines.** `kcode evidence
   mutation-orchestrator` of DevKit 1.15.0 makes the plan, runs Infection with
   the configuration of the project on each part, and proves that the parts
   are one complete campaign of the same revision and toolchain.
   `tools/quality/mutation-shards.py` then adds them up and applies the
   thresholds of `infection.json5` to the sum. A missing part, an unexpected
   exit status or a mutant skipped for time refuses the campaign.

`composer mutation` still runs everything on one machine, and `composer check`
still includes it. CI runs `composer check-code`, which is the rest.

Measured in CI on the source of 6.1.0:

| | One machine, whole files | One machine, covering cases | Eight machines, covering cases |
|---|---|---|---|
| Campaign | 52 min 24 s | 27 min 14 s | 6 min 35 s (slowest part) |
| Mutants | 7,328 | 7,328 | 7,328 |
| Killed by tests | 6,318 | 6,306 | 6,308 |
| Not detected | 675 | 686 | 685 |
| Errors and syntax errors | 312 | 311 | 310 |
| Timed out | 23 | 25 | 25 |
| Skipped | 0 | 0 | 0 |
| Covered-code MSI | 90% | 90% | 90.65% |

The covering test cases detect 12 mutants fewer: another test of the same file
killed them by chance. So the score gets stricter, never looser, and no
threshold changes.

Two divided campaigns of the same source agree on all but four mutants: three
changed their outcome, and one existed in the second only. The mutator
`LogicalOr` of Infection 0.35.5 remembers the first variable name it saw in
the process, and decides by it whether to mutate `$a instanceof B || $a
instanceof C`. So the number of these mutants depends on the files that were
read before, with or without the division: five of them differed between CI
and a local run.

`tools/quality/mutation-seconds.json` has the estimated seconds of each file, which
only balance the parts. Each run uploads a new one in the artifact
`mutation-result`; commit it when the parts end far apart.
