# ADR-013: Compiled Templates Run from Verified Files

**Status:** Accepted  
**Date:** 2026-12-28  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V5  
**Amends:** ADR-003 (the engine now writes compiled PHP to disk; its cache keys and strategies stay)

---

## Context

`TemplateRuntime` ran the PHP of a compiled template with `eval()`, and
`ConstantFoldingOptimizer` calculated `{{ 2 * 3 }}` the same way. §23.1 of
the KaririCode Specification allows `eval()` only on a literal (CWE-95).
The compiled code comes from a closed language (ADR-008), so this was not a
known hole, but no tool can tell it from one.

PHP has one other way to run generated code: `include` a file. That moves the
question from "what is in the string?" to "who can change the file?". The
system temporary directory is shared by every user of the machine, and a file
or a directory with a name that another user can predict can be created by
that user first (CWE-377, CWE-379).

## Decision

1. **Constants are calculated, not run.** `NumericExpression` checks the
   text against a numeric grammar and applies PHP's operators.
2. **The engine runs a template only from a file it wrote.** `CompiledFiles`
   wraps the compiled code in a function, writes it, includes it and gives the
   closure to `TemplateRuntime`. The wrapper is on the first line, so line
   numbers stay. The closure lives as long as its `CompilationResult`: a
   template is included once for each compilation.
3. **Where.** `EngineOptions::$compiledDirectory`, or else
   `kariricode-template-<user id>` under the system temporary directory. A
   missing directory is created with mode 0700.
4. **What is refused** (`CompiledFileException`, `TM_7061`), each time a
   template is loaded: a directory that is a link, belongs to another user,
   is writable by group or others, cannot be created, or cannot be written.
   Nothing is repaired and there is no other way to run the template.
5. **Name and content.** A file is named by the SHA-256 of its whole content,
   so no text of a template reaches a path, and templates that differ never
   share a file. It is written under a random name with mode 0600, then
   renamed. Before it is included its content is compared with the compiled
   code. A file that differs, is a link, belongs to another user or is
   writable by others is written again, never run.
6. **How files go away.** Writing a file into a directory that then holds more
   than 4,096 of them removes the oldest until 2,048 remain. Files of the last
   minute stay, because another process may be about to include them. Only
   names of the engine's own form are touched. `clearCache()` does not remove
   files: other processes use them, and a name can never hold old content.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Include the file on each render | compiles the template on each render where OPcache is off, and runs a file again long after it was compared |
| A new directory for each process, removed at the end | a killed process leaves it behind, and under PHP-FPM the end is that of each request |
| Repair the permissions of an unsafe directory | what another user put there, or still holds open, stays |
| Fall back to `eval()` when no directory is safe | an attacker who can spoil the directory would choose the way the code runs |
| Names from the template name | the name comes from the caller, and two loaders may use one name for two templates |
| Reuse the files to skip compilation in the next process | needs an index from sources and dependencies to files, with its own invalidation (ADR-003); out of scope here |

## Consequences

### Positive

- `src/` has no `eval()`. A stack trace names a real file and line.
- A template compiles to opcodes once for each compilation, not on each
  render, and OPcache can hold the file. The lane of ADR-012 went from
  117,215,486 to 69,149,666 instructions per steady pass with OPcache and from
  106,145,880 to 52,208,713 with JIT (`kcode perf:cachegrind`, PHP 8.4.28).

### Negative

- Rendering needs a directory that the user of the process owns and can write.
  On a read-only file system, mount a small writable one and configure it.
- Two system users cannot share a compiled directory, for example the one of
  a deployment tool and the one of PHP-FPM.
- The comparison and the `include` are two steps. A program that runs as the
  same user can change the file between them; it could also change the
  application itself.
- PHP on Windows reports neither the owner nor the permissions of a directory,
  so only the link check applies there.

## ARFA 1.3

P1: a file's name fixes its content, and nothing changes a file in place. P4:
the file system stays behind two internal classes of `Core\Renderer`.

## References

- KaririCode Specification §23.1 (Injection), §24.2 (fail-closed tests).
- CWE-95, CWE-377, CWE-379: https://cwe.mitre.org/data/definitions/95.html,
  https://cwe.mitre.org/data/definitions/377.html,
  https://cwe.mitre.org/data/definitions/379.html
- PHP `include`: https://www.php.net/manual/en/function.include.php
- ADR-003 (content-hash cache keys), ADR-008 (closed expression language).
