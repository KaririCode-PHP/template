# ADR-003: Content-Hash Cache Keys and Dependency-Aware Invalidation

**Status:** Accepted  
**Date:** 2026-03-07  
**Revised:** 2026-09-29 (Deep Review R2 — dependency hashes, CachedLoader redesign)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

Filesystem `mtime` is unreliable in containers and CI: `COPY`, `git checkout` and
volume mounts reset or preserve timestamps independently of content. A cache keyed by
mtime serves stale templates or recompiles needlessly.

Round 2 found a second problem (R2-10): compiled templates were keyed by the *child*
source only. With compile-time inheritance (ADR-007) a child embeds its layout, so
editing `layouts/base` left every child cached with the old layout.

## Decision

1. **Keys are content hashes.** `TemplateSource::$cacheKey` is `xxh128(content)`, a
   get-only property hook. The engine caches compiled templates under
   `cacheKey:format`.
2. **Dependencies are hashed at compile time.** Every template merged into the compiled
   code — parents, macro libraries, inlined static partials — is recorded in
   `CompilationResult::$dependencyHashes` (name → content hash). Runtime includes are
   compiled separately and cached under their own keys.
3. **Strategies** (`CacheStrategy`):

| Strategy | Behaviour | Cost per render |
|---|---|---|
| `Always` (default) | Reuse while the template's own content is unchanged; dependency edits are **not** detected until `clearCache()` | one `load()` |
| `Smart` | Reuse only if every recorded dependency still has its hash | one `load()` + one `cacheKey()` per dependency |
| `Never` | Compile on every render | full compile |

4. **Source caching** (`CachedLoader`) stores one entry per template *name* in any PSR-16
   pool (`tpl_src_<xxh128(name)>`, PSR-16-safe keys). Entries are scalar arrays
   (content, format, path), rebuilt and validated on read, and served only while their hash
   equals the inner loader's `cacheKey()`. A failed write (`false` or an exception) raises
   `TM_7060`; `forget()` removes one entry. PSR-16 cannot enumerate keys, so there is no
   bulk invalidation by pattern (revised 2026-10-04, ADR-009).

## Alternatives Considered

| Option | Why rejected |
|---|---|
| mtime (Twig `auto_reload`) | Wrong under container/CI timestamp semantics (see Context). |
| Hash of the child only | Proven stale after layout edits (R2-10). |
| Persist compiled PHP to disk + OPcache | Best production performance, but needs atomic writes and file-permission policy; planned for V4.1. |

## Consequences

**Positive**
- `Smart` makes layout edits visible immediately (regression test:
  `FormatsSandboxCacheTest::smartCacheInvalidatesWhenAParentChanges`).
- Identical content is compiled once, whatever its name.

**Negative / limits**
- Compiled templates live in the engine's memory, per process. The CLI
  `template:compile` validates templates but cannot warm a cache shared with web workers.
- `Always` is the default for throughput; development setups should use `Smart`.
- `CachedLoader` only pays off when `cacheKey()` is cheaper than `load()` (database
  version column, HTTP ETag). In front of `FileLoader` it adds no gain, because computing
  the content hash already reads the file.

## ARFA 1.3

| Principle | Application |
|---|---|
| P1 Immutable State | Sources and compilation results are immutable; keys are pure functions of content. |
| P4 Protocol Agnosticism | `CachedLoader` is an adapter behind the Loader port; any PSR-16-like backend fits. |
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |
| P5 Continuous Observability | `RenderResult::$fromCache` reports compiled-cache hits; `RenderLog` (PSR-3) logs hits at `debug`. |

## References

- xxHash (XXH128): https://xxhash.com/
- PHP `hash()` algorithms: https://www.php.net/manual/en/function.hash-algos.php
- Twig cache and `auto_reload`: https://twig.symfony.com/doc/3.x/api.html#environment-options
- PSR-16 key rules: https://www.php-fig.org/psr/psr-16/#12-definitions
