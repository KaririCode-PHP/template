# Security Policy — kariricode/template

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target level 2
(`extra.kariricode.asvs` in `composer.json`), KaririCode Specification V4.3.3 §20–§24.

## Reporting a vulnerability

E-mail **walmir.silva@kariricode.org** with a description, affected version and a minimal
template that reproduces the issue. Do not open a public issue for vulnerabilities. The
fix timeline is agreed per report.

## Supported versions

| Version | Status |
|---|---|
| 4.0.0 | Release pending (see `docs/quality/QD-V433-COMPLIANCE.md`); not yet supported for production |
| < 4.0 | Not supported: the 4.0 review found the earlier snapshots could not compile templates |

## Threat model

```
template source ──► lexer/parser ──► closed expression compiler ──► PHP code ──► eval in isolated scope
      ▲                                     │                                         │
 developer or user (sandbox)       only registered filters/functions        context-aware escaping
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Cross-site scripting through template output | Context-aware escaping per markup position; URL scheme allow-list at value start; `SafeString` bypasses escaping only in HTML text context (ADR-005) | Dynamic tag or attribute names, markup printed with `{!! !!}`, markup that opens a context in one branch and closes it in another | V1.2 Injection Prevention, V3 Web Frontend Security |
| Template injection reaching PHP (SSTI → RCE) | Closed expression language: generated PHP contains only validated names, `var_export`ed literals and a fixed operator table; unknown filters and functions fail at compile time (ADR-008) | Filters and functions registered by the application run with the application's privileges | V1.2 Injection Prevention, V15.3 Defensive Coding |
| Escape from the sandbox (user-authored templates) | `SecurityPolicy::enforce()` checks tags, filters, functions and method calls before any code runs; restricted `MemberAccess`; no includes or imports by default | **CPU and memory are not bounded by the engine**: a template such as `range(1, 100000000)` exhausts memory. Run sandboxed rendering with PHP's `memory_limit` and `max_execution_time`, or in a separate worker | V15.3 Defensive Coding |
| Path traversal through template names | `TemplateName` rejects empty, absolute, `.`/`..` and illegal names before any loader touches storage | None known | V5 File Handling |
| Recursion and expansion | Include depth 64, inheritance depth 16, static inlining depth 8 | Large loops and long strings are not bounded (see sandbox row) | V15.3 Defensive Coding |
| Information disclosure through errors | Exception messages never contain rejected values (E-047); the rejected identifier is kept in `$subject`; render logs record name, format and timings, never variables; events carry context keys, never values | `getPrevious()` keeps third-party exceptions, whose messages are outside this package's control | V16.5 Error Handling |
| Poisoned source cache | `CachedLoader` stores scalar arrays (content, format, path), rebuilds and validates them on read, and discards an entry whose content hash differs from the inner loader's; this package never deserializes objects from the cache | Whoever can write to the PSR-16 backend can inject template sources, and the backend's own deserialization is outside this package's control. Treat the cache backend as trusted storage | V1.5 Safe Deserialization |
| Compromised dependency or build | Only interfaces at runtime (`kariricode/contract`, PSR-3/14/16); `composer audit`; CycloneDX 1.5 SBOM (`composer sbom`); CI actions pinned by commit SHA | `composer.lock` is not committed until `kariricode/contract` 2.11.0 is tagged; release tags must be signed by the maintainer (Spec V4.3.3 §32) | V15.2 Security Architecture and Dependencies |

## Hardening checklist for applications

- Render user-authored templates only with `RenderMode::Sandbox` and the narrowest `DefaultSecurityPolicy` that works.
- Register only side-effect-free filters and functions in engines that render untrusted templates.
- Keep `{!! !!}` and the `raw` filter out of templates whose authors you do not trust.
- Set `memory_limit` and `max_execution_time` for processes that render untrusted templates.
- Point `CachedLoader` only at a cache backend that untrusted parties cannot write.

## References

- OWASP ASVS 5.0: https://owasp.org/www-project-application-security-verification-standard/
- OWASP Cross Site Scripting Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
- OWASP Server-Side Template Injection testing guide: https://owasp.org/www-project-web-security-testing-guide/latest/4-Web_Application_Security_Testing/07-Input_Validation_Testing/18-Testing_for_Server-side_Template_Injection
