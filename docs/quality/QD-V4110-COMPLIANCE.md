# QD-V4110-COMPLIANCE: kariricode/template

Quality record of the current release candidate against KaririCode
Specification 4.11.0 (§29.4).

- **Status: BLOCKED (not admitted)**. The declared instruction lane passes;
  complete hosted and independent admission evidence is pending. The
  maintainer has authorized a 6.0.0 release under §32.3.
- **Measured revision:** `ebc6e4de7f7dca3668fced793c6606c3b1481969`.
- **Measured tree:** `7d69f5813815fb4f91468a59350dc9ff9a2b92d8`.
- **Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2
  (`composer.json`, `extra.kariricode`).
- **Toolchain:** DevKit 1.15.0, verified PHAR SHA-256
  `27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`.
- **Measurement date:** 2026-12-29 (UTC).

## Instruction evidence (§13.4)

The complete committed Composer dependency lock was installed, with no
ignored platform requirements and no changes to the candidate's manifest,
lock, benchmark or baseline. The official DevKit command
`kcode --no-docker perf:cachegrind` was run twice with PHP 8.4.28 NTS and
Valgrind 3.24.0. Both runs returned exit 0. The committed 1% tolerance was
unchanged; no baseline updates were applied.

| Mode | Committed reference | Run 1 | Run 2 | Run 2 vs reference | Result |
|---|---:|---:|---:|---:|---|
| OPcache | 120,515,114 | 69,491,787 | 69,584,334 | −42.26% | PASS |
| JIT | 108,549,671 | 52,335,818 | 52,338,153 | −51.78% | PASS |

The PHP CLI and OPcache were extracted from the SHA-256-verified official
`docker-library/php` linux/amd64 manifest
`sha256:87a911012bbab838509cab230518a83504289868f75d39c855f38030033fa5f3`
and layer
`sha256:c558b4229e0d1fb50d526c6552e76810c9b42e326f0005be539149a496e6fdd7`.
PHP CLI SHA-256: `05e16bd039b3b1a2c361f61bc6f83637fe48ccd0ad8225f8b4e37bb694ed728b`.
OPcache SHA-256: `96af492fd13954ecc7a5c8bff1d7fc89a0232b9fe97ecbb54a8d8c238a2e5aa7`.
Matching PHP patch version is established; binary identity to the historical
baseline build is not asserted.

| Immutable input | SHA-256 |
|---|---|
| `composer.lock` | `9022800657b2106909b45918808b28893cae7627f1897f0bd09c868cfc8287b0` |
| `devkit.lock` | `7de4b75ac8e5cb864cdf72d9548817c599ed41fbd8dac37960f59570bc4609b3` |
| `tools/quality/devkit-instructions.json` | `4515e2858c154139332edc8954a3aa8eeeb34220004b7f19d68cf8e6c380ee22` |
| `tools/quality/lane-render.php` | `c123c2b98735189785f91815cc7debf679160b8f2df7ca46156208cd70c7317b` |

## Hosted evidence and outstanding gates

[CI run 52545414156](https://github.com/KaririCode-PHP/template/actions/runs/52545414156)
passed the PHP 8.5 lowest-dependency and dependency review jobs; the PHP 8.4
job was cancelled, not failed. A repeat was requested for the same commit.
The complete current candidate record must be updated from the completed
campaign, not inferred from a cancelled job.

| Gate | State | Disposition |
|---|---|---|
| G1 | BLOCKED | Instruction lane passes with the full committed lock; remaining automated gate evidence for the exact candidate is incomplete. |
| G2 | NOT_RUN | Complete documentation content review and executable examples require an exact-revision disposition. |
| G3 | NOT_RUN | Independent manual review decision not established here. |
| G4 | PASS | ARFA and ASVS declarations are present; this is not a compliance certificate. |
| G5 | BLOCKED | Complete current-rule disposition and consumer compatibility remain outstanding. |
| G6 | BLOCKED | The final independent admission verdict has not been established. |

## Version disposition

The previous candidate README and CHANGELOG acknowledged behavior incompatible
with the preceding release. On 2026-12-29 the maintainer approved a 6.0.0
major release. The version documentation and branch alias reflect that decision;
no local exception to Specification §32.3 remains. Adoption of the signed
Contract 3.x dependency and the corresponding Exception 3.x release must
be validated separately. The measurements above are for the exact
pre-migration runtime tree, not the future dependency combination.
