# ADR-009: Ecosystem Coupling Through kariricode/contract and PSR Interfaces

**Status:** Accepted — supersedes [ADR-002](ADR-002-duck-typed-bridges.md)  
**Date:** 2026-10-04  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

ADR-002 integrated seven optional packages through duck-typed bridges: parameters typed
`object`, guarded by `method_exists()`. KaririCode Specification V4.3.3 §31 requires every
coupling between components to go through `kariricode/contract`, with PSR interfaces as the
natural exception, and the cross-chat audit of the contract package classified duck typing
as one of the three coupling styles the Spec does not allow. Contract 2.11.0 added the
missing cross-cutting types: exception families (§8.4), `DI\ServiceProvider` with
`BindableContainer`, `Context\ContextStorage`, `Security\Identity` and `SerializableData`.
Its own package rules route cache and events through PSR-16 and PSR-14, and require a
second real consumer and an ADR before any new interface is added.

## Decision

| Concern | Before (ADR-002) | After |
|---|---|---|
| Events | `EventDispatcherBridge`, `object`, reflection to guess the signature | PSR-14 `EventDispatcherInterface`; four typed events (`TemplateCompilationStarted`, `TemplateCompiled`, `TemplateRenderStarted`, `TemplateRendered`) |
| Logging | `LoggingBridge`, `object` | PSR-3 `LoggerInterface` (`RenderLog`) |
| Source cache | `CachedLoader`, `?object` with `get/set/keys` | PSR-16 `CacheInterface`; scalar entries validated on read |
| AST passes | `ProcessorPipelineBridge`, `object` | `KaririCode\Contract\Processor\Processor` (signature verified on the 2.8.6 dist) |
| Exceptions | own base class only | each exception implements exactly one `Contract\Exception\*` family |
| Container | static factory methods | `Contract\DI\ServiceProvider` (`register()` binds, `boot()` resolves) |
| Validator, I18n, ClassDiscovery, PropertyInspector | duck-typed bridges | **removed** (see below) |

The four removed bridges had no contract to type against. `Validator\Validator` exists in
2.8.6 but returns `mixed`, so the result would still be duck-typed, and E-042 changes it in
the next major. Adding contracts for translation, discovery or inspection needs a second
consumer (contract rule). Their jobs move to the application edge: `ContextSchema` already
validates template contexts natively; `DpoContextAdapter` reads `#[TemplateVar]` without an
inspector; translation filters and discovered components are registered by the application
(`addFilter()`, `addComponent()`).

## Alternatives Considered

| Option | Why rejected |
|---|---|
| Keep duck typing | Not allowed by §31; a renamed method fails silently at runtime |
| Depend directly on sibling components (`kariricode/i18n`, …) | Also forbidden by §31, and couples release cycles |
| Propose contracts for translation and discovery now | No second consumer yet; the contract package requires one plus an ADR |

## Consequences

**Positive**
- Every integration is checked by PHPStan (max) and Psalm (level 1); none is guessed at runtime.
- An HTTP edge maps this package's errors through the contract families alone.
- Container wiring follows the ecosystem's two-phase provider.

**Negative**
- `kariricode/contract` ^2.11 is required and not yet on Packagist; until it is tagged the
  package installs from the bundled fixture (`composer.dev.json`), and the release is PENDING.
- Built-in `trans` and `pluralize` filters and the `#[TemplateComponent]` /
  `#[TemplateExtension]` discovery attributes are gone; applications compose them.
- Breaking API changes for 4.0.0 (unreleased): `EngineOptions`, `FormatType` instead of format
  strings, properties instead of getters.

## ARFA 1.3

| Principle | Application |
|---|---|
| P4 Protocol Agnosticism | Integrations are adapters behind contract and PSR ports at the edge |
| P5 Continuous Observability | Typed PSR-14 events and PSR-3 telemetry replace untyped payloads |
| P1 Immutable State Transformation | Events and cache entries are immutable values |
| P2, P3 | Not claimed — Level 1 component (E-009) |

## References

- KaririCode Specification V4.3.3 §8.4 (exception families), §31 (ecosystem)
- PSR-3: https://www.php-fig.org/psr/psr-3/ · PSR-14: https://www.php-fig.org/psr/psr-14/ · PSR-16: https://www.php-fig.org/psr/psr-16/
- RFC 9110 (status codes used by the family mapping): https://www.rfc-editor.org/rfc/rfc9110
