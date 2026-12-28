# Exception 3 compatibility evidence

Historical record. From 5.3.0 on, the package requires `kariricode/exception` ^3.0 only.

Candidate based on `ef8d0321e3e469f83fcf97605673281505ebb9b7` (PR #13).
The runtime, tests, benchmark, tolerance and complexity allowances remain unchanged
by this increment. The development lock retains the previous resolution.

## Reproduced checks

KaririCode DevKit 1.14.2, PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`
(Specification 4.10.3). PHP 8.4.29 test environment.

| Control | Contract 2.16.0 / Exception 2.1.11 | Contract 2.17.3 / Exception 3.0.0 |
|---|---|---|
| Composer resolution | PASS | PASS |
| PHPUnit (no skips) | 910 tests, 2,156 assertions | 910 tests, 2,156 assertions |
| PHPStan max | PASS | PASS |
| Psalm level 1 | PASS | PASS |
| Composer runtime audit | PASS | PASS |

Formal instruction counts: PHP 8.4.28, Valgrind 3.24.0, original committed
reference; tolerance 1%, no baseline change.

| Lane | Baseline | Previous resolution | New resolution |
|---|---:|---:|---:|
| OPcache | 120,515,114 | 117,235,423 (−2.72%) | 117,228,812 (−2.73%) |
| JIT | 108,549,671 | 106,143,273 (−2.22%) | 106,141,979 (−2.22%) |

GC runs were zero. Style, complexity (546 methods, one existing accepted
breach), algorithmic audit (101 files, zero findings), secret scanning and
the executable README quickstart pass. Specification check has seven passes
and one warning for the historical declared Specification 4.8.1.

## Admission disposition

The new constraint is supported by both actual dependency resolutions. This
record is development evidence, not a release admission or claim of normative
migration. Hosted CI, mutation, full G1–G6 review and signed release are pending.
