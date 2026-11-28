# ADR-002: Duck-Typed Ecosystem Bridges

**Status:** Superseded by [ADR-009](ADR-009-contract-and-psr-coupling.md) (2026-10-04)  
**Date:** 2026-03-07  
**Revised:** 2026-09-29 (Deep Review R2)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

> **Superseded.** Spec V4.3.3 §31 routes every coupling between components through
> `kariricode/contract` or PSR interfaces; duck typing is not allowed. ADR-009 replaces
> these bridges. The text below is kept for history.

## Context

The template engine integrates with 7 optional KaririCode packages (cache, event-dispatcher, logging, validator, class-discovery, property-inspector, processor-pipeline). Hard `instanceof` checks against KaririCode interfaces would create mandatory Composer dependencies, forcing users to install packages they may not need.

## Decision

All ecosystem integrations are duck-typed via `method_exists()` guards rather than hard `instanceof` checks. Each bridge accepts a nullable `?object` in its constructor. When `null` or when the required method is absent, the bridge degrades to a no-op.

## Alternatives Considered

**Hard dependencies via Composer `require`:** Rejected — forces installation of 7 packages for a template engine. Violates ARFA 1.3 "zero external dependencies" principle.

**Interface-based with Composer `suggest`:** Rejected — would require users to manually satisfy interface contracts even if they want the no-op behavior. The duck-typed approach is zero-friction: inject the object and it works, inject nothing and it degrades silently.

**Adapter pattern with explicit adapters per package:** Rejected — 7 adapter classes would be boilerplate for what amounts to 1-3 method calls per bridge. Overengineered for the use case.

## Consequences

**Positive:**
- Zero hard dependencies on 7 optional packages — `composer.json` lists them as `suggest` only.
- Users on vanilla PHP or with alternative implementations (Monolog, Symfony Dispatcher) can inject any compatible object.
- Same pattern used by DataFlow V4.0 (8 bridges) and ProcessorPipeline V4.0.

**Negative:**
- Each bridge method must document its exact duck-type contract (method name + signature).
- No compile-time verification — a typo in the bridge method name fails silently.
- Each bridge is exercised with duck-typed fakes in `tests/Integration/BridgesTest.php` (added in R2; before that no bridge was tested).
- Bridges narrow the optional object with `method_exists()` before every call, so PHPStan level 8 verifies them without stubs.
- `EventDispatcherBridge` adapts to the dispatcher signature: object events (`TemplateLifecycleEvent`, PSR-14 style) when `dispatch()` takes an object, `(string $name, array $payload)` otherwise.

## ARFA 1.3

| Principle | Application |
|---|---|
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |
| P5 Continuous Observability | Lifecycle events and render telemetry flow through the event and logging bridges. |
| P4 Protocol Agnostic | Any object with the documented method shape works — KaririCode packages, PSR-14 dispatchers, PSR-3 loggers. |

## References

- DataFlow V4.0 bridge pattern (8 duck-typed bridges)
- ProcessorPipeline V4.0 bridge pattern
- Spec V4.3.3 §28 #16: Zero External Dependencies (bridges keep every integration optional)
- PSR-14 Event Dispatcher: https://www.php-fig.org/psr/psr-14/
- PSR-3 Logger Interface: https://www.php-fig.org/psr/psr-3/
