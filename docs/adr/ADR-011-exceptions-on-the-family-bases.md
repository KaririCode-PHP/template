# ADR-011: Exceptions on the kariricode/exception Bases, Codes in TmCode

**Status:** Accepted  
**Date:** 2026-11-27  
**Amended:** 2026-12-07 (range 7070–7079, output escaping: `TM_7070`, `TM_7071`; ADR-005)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

Template 4.0 built its exceptions on an abstract `TemplateException`
(extends `\RuntimeException`, implements the contract's `ExceptionInterface`)
whose `make()` wrote the `[TM_70xx]` prefix and kept the rejected value in
`$subject`. Eleven concrete classes implemented one contract family each;
`CompilationException` stayed open for `SyntaxException` and
`TokenizationException` and carried `$position`. Each factory passed an
integer literal.

kariricode/exception 2.0 now provides that machinery for every component:
abstract bases for the six families, each extending the matching SPL
exception and implementing its contract family; the `ErrorCode` interface
for a code enum; the `[PREFIX_code]` prefix, applied with control
characters escaped; and CODE-BLOCKS.md, the registry of record (Spec V4.3.3
§8.4), which lists 7000–7099 for kariricode/template under the prefix TM,
status claimed. A class has one parent, and for the concrete exceptions it
has to be the family base.

## Decision

- `TmCode`, an int-backed enum implementing `ErrorCode`, holds the thirty
  codes with the same numbers: prefix TM, block 7000–7099, in the ranges of
  before (7001–7009 loading, 7010–7019 compilation, 7020–7029 rendering,
  7030–7039 security, 7040–7049 extensions, 7050–7059 components,
  7060–7069 cache). The 2026-12-07 amendment adds 7070–7079 (output
  escaping) with two codes, both on `CompilationException`.
- Each concrete exception extends the kariricode/exception base of its
  family: `TemplateNotFoundException` NotFound; `InvalidTemplateNameException`,
  `UnsupportedFormatException` and `SecurityException` Validation;
  `CompilationException`, `ExtensionException` and `ComponentException`
  Configuration; `RenderException` and `CacheException` Runtime.
  `SyntaxException` and `TokenizationException` still extend
  `CompilationException`, which keeps `$position` and `withTemplate()`.
- `TemplateException` becomes an interface: `TemplateRuntime` and callers
  keep `instanceof TemplateException` and `catch (TemplateException $e)`. It
  declares `public ?string $subject { get; }`, which every exception
  fills from its constructor; `$subject` is now readonly.
- Each factory passes a `TmCode` case; `$errorCode` is the case and
  `getCode()` its integer. Messages keep their wording and the `[TM_70xx]`
  prefix, which the base now writes. `withTemplate()` rebuilds the message
  from the text after the prefix.
- `TmCode` is the one backed enum besides the pure ones E-003 asks for.
  `ErrorCodesTest` checks that every exception sits on a family base and
  carries its `TmCode`; `CodeBlockRegistryTest` checks the table, the
  CODE-BLOCKS.md row and the layout. The row moves from claimed to released,
  in kariricode/exception, when 4.0.0 is tagged.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep `TemplateException` as the abstract parent of every exception | a class has one parent, and it has to be the family base |
| Flatten `SyntaxException` and `TokenizationException` into `CompilationException` | `catch (SyntaxException $e)` is public API, and the depth inside the component stays at one |
| Keep integer literals next to the enum | two places would define a code |

## Consequences

### Positive

- One exception model across the components; edges and logs read the same
  `errorCode`, prefix and family everywhere.

### Negative

- `kariricode/exception` ^2.0.2 is a runtime dependency; it builds on
  kariricode/contract alone.
- The SPL parent follows the family: Configuration exceptions extend
  `\InvalidArgumentException` and Validation ones `\DomainException`, both
  `\LogicException`s, where all extended `\RuntimeException`.
- `new TemplateException(...)` and `extends TemplateException` no longer
  compile; catching it works as before.

4.0.0 is the first release of the package on Packagist.

## ARFA 1.3

Not affected: failures keep their families, codes and messages.

## References

- KaririCode Spec V4.3.3 §8.1, §8.4, §10; errata E-003, E-047.
- kariricode/exception 2.0.2: `ErrorCode`, `ErrorCodeTable`, the family
  bases and CODE-BLOCKS.md (https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md).
- kariricode/observability ADR-021 and kariricode/dataflow ADR-021 (the same move).
