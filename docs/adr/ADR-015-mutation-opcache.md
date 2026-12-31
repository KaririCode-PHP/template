# ADR-015: Reuse immutable PHP bytecode during mutation testing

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
- Distribute the campaign immediately: deferred until the pinned tooling supports equivalent aggregation.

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

Distributed sharding is a separate optimization: the currently pinned DevKit
1.15.0 does not expose the newer native campaign orchestrator from PR #142.
Do not substitute a narrower test selection or an aggregate with a different
MSI threshold. Adopt sharding after a compatible admitted toolchain and a
complete equivalence check.
