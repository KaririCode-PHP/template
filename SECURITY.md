# Security Policy — kariricode/template

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target level 2
(`extra.kariricode.asvs` in `composer.json`), KaririCode Specification V4.12.0 §20–§24.

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, affected version and a minimal
template that reproduces the issue. Do not open a public issue for vulnerabilities.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported versions

| Version | Status |
|---|---|
| 6.x | Supported |
| < 6.0 | Not supported |

## Threat model

```
template source ──► lexer/parser ──► closed expression compiler ──► PHP code ──► verified private file ──► include in isolated scope
      ▲                                     │                               │                              │
 developer or user (sandbox)       only registered filters/functions   no other user can write   context-aware escaping
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Cross-site scripting through template output | Context-aware escaping per markup position, found by the tokenizer rules of the HTML standard, also where a template comment, a condition or an output cuts the markup; where branches end at different places, an escaping that is safe at each of them, or a refusal (`TM_7070`); a value without quotes that prints nothing is written as `""`, so that it does not take the next attribute, and where the engine cannot tell whether one is missing, after a `{% set %}` block or branches that leave it open, the outputs that follow get an escaping that is safe with the value and without it; `on*` and `srcdoc` values escaped twice, because the parser decodes them before reading them again, and in the document of a `srcdoc` an output only in its text or in a quoted value of a plain attribute (`TM_7070` elsewhere); URL scheme allow-list at value start, which leading whitespace and empty outputs do not end, also for what an SVG `<animate>` or `<set>` writes; where a browser decodes an attribute and reads its value again (the start of a URL, a `srcdoc`, a `style`, an event handler), a value completes no character reference that could change the scheme or write a quote or a tag: where a `&` of the template can do that with the output behind it, the page has `&amp;`, and an output behind more of such a reference is refused (`TM_7070`); outputs inside JavaScript strings, template literals and regular expressions, and runtime includes, components and slots outside HTML text, fail compilation (`TM_7070`, `TM_7071`); `SafeString` bypasses escaping only in HTML text and comment context (ADR-005) | The value of an attribute that an output names is escaped as that of a plain attribute, and its quotes do not hold it when that name is empty. The content of an element that an output names is escaped as text. Not analysed are markup printed with `{!! !!}`, a second round of a loop whose body ends at another place than it starts, a `{% set %}` block printed at another place than where it stands, a condition whose filter, property, getter or count answers differently the second time, a JavaScript regular expression the scanner reads as a division (up to the end of that line). A scheme that a value starts and literal text completes, as in `href="{{ scheme }}:{{ rest }}"`, is not checked. An output inside a literal `javascript:` URL gets attribute escaping only, so its value can run as code | V1.2 Injection Prevention, V3 Web Frontend Security |
| Content that a directive hides reaches the page | An attribute that starts with `t:` is applied or stops the compilation (`TM_7011`, `TM_7012`), whatever its letter case, its element or the rest of its tag; in HTML, e-mail, RSS and Atom that holds for unknown names too (ADR-014). The element ends at its own closing tag; one in a comment, a script or a quoted value does not count. In HTML, e-mail, RSS and Atom the merged page is then read by the rules of a browser, and the compilation stops when an element with `t:if` or `t:foreach` leaves a tag, a comment, a script, a quoted value or an element of its own name open, or closes one of its name that it did not open (`TM_7013`). It also stops at a block of a child template inside a condition, because the merge would drop the condition, unless another block stands around both (`TM_7012`) | A directive that a macro, a `{% set %}` block or a runtime include writes into a tag of another template is printed. Tags that one of these, a component, a slot or `{!! !!}` prints, and tags whose name an output writes, are not counted: when such a part opens an element that the template closes, an element of the same name around it ends too early. So it does when only one branch of a condition closes an inner element, when an inner element of another name stays open and a browser goes on in it, as in `<span t:if="a"><div></span>`, and when an inner HTML element is written as `<div/>`, because a browser ignores that `/`. A block that stands in a condition inside another block of a child template also replaces the block of its name elsewhere in the parent, whatever the condition says. A tag may end in `/>` right after an output in a value without quotes; where a template uses one element name so both with and without content, the content of one can count as that of another, unless quotes surround the values | V15.3 Defensive Coding |
| Template injection reaching PHP (SSTI → RCE) | Closed expression language: generated PHP contains only validated names, `var_export`ed literals and a fixed operator table; unknown filters and functions fail at compile time (ADR-008) | Filters and functions registered by the application run with the application's privileges | V1.2 Injection Prevention, V15.3 Defensive Coding |
| Escape from the sandbox (user-authored templates) | `SecurityPolicy::enforce()` checks tags, filters, functions and method calls before any code runs; restricted `MemberAccess`; no includes or imports by default | **CPU and memory are not bounded by the engine**: a template such as `range(1, 100000000)` exhausts memory, and a list nested some 200,000 levels deep by a loop crashes PHP below a `memory_limit` of 64 MB. Run sandboxed rendering in a separate process whose end the application survives, with `memory_limit` and `max_execution_time` set | V15.3 Defensive Coding |
| Another user of the machine changes the PHP that the engine runs | Compiled templates run only from files the engine wrote, mode 0600, in a directory that is not a link, belongs to the user of the process and is not writable by group or others; it is refused otherwise (`TM_7061`). Each file is compared with the compiled code before it is included and written again when it differs. Names are SHA-256 digests, so nothing of a template reaches a path (ADR-013) | A program that runs as the same user can change a file between the comparison and the `include`. The parents of a configured directory are not checked. On Windows only the link check applies | V5 File Handling, V1.3 Sanitization |
| Path traversal through template names | `TemplateName` rejects empty, absolute, `.`/`..` and illegal names before any loader touches storage | None known | V5 File Handling |
| Recursion and expansion | Include depth 64, inheritance depth 16, static inlining depth 8. Expressions and blocks nest at most 256 levels, checked before anything recurses over them, so the nesting of a template cannot exhaust the stack of the PHP process (`TM_7014`) | Large loops and long strings are not bounded (see sandbox row) | V15.3 Defensive Coding |
| Information disclosure through errors | Exception messages never contain rejected values (E-047); the rejected identifier is kept in `$subject`; render logs record name, format and timings, never variables; events carry context keys, never values | `getPrevious()` keeps third-party exceptions, whose messages are outside this package's control | V16.5 Error Handling |
| Poisoned source cache | `CachedLoader` stores lists of strings (layout, content, format, path), rebuilds and validates them on read, and discards an entry whose hash over content and format differs from the inner loader's; this package never deserializes objects from the cache | xxh128 finds changes but is no cryptographic digest: whoever can write to the PSR-16 backend may construct another source with the same hash. The backend's own deserialization is outside this package's control. Treat the cache backend as trusted storage | V1.5 Safe Deserialization |
| Compromised dependency or build | Runtime dependencies are interfaces (`kariricode/contract`, PSR-3/14/16) and `kariricode/exception`; `composer.lock` committed; `composer audit`; CycloneDX 1.5 SBOM (`composer sbom`); CI actions pinned by commit SHA | Release tags must be signed by the maintainer (Spec V4.12.0 §32) | V15.2 Security Architecture and Dependencies |

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). ASVS verifies
applications, so each row names what the engine does toward a requirement
and what stays with the application; the threat model above gives the
reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the engine does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.2.1 context-aware output encoding | 1 | escapes every output for its markup position (HTML text and comment, quoted and unquoted attribute, URL, script, event handler, style, `srcdoc`); event handlers get the JavaScript literal and then attribute escaping, `srcdoc` gets text and then attribute escaping, and an output in a script, a link or another place of its document that text escaping does not protect fails compilation (`TM_7070`); after branches that end at different places, an output gets an escaping that is safe at each or fails compilation (`TM_7070`); an empty value without quotes is written as `""`, or, where the engine cannot tell whether it is missing, the outputs after it get an escaping that is safe both ways (ADR-005); runtime includes, components and slots outside text fail compilation (`TM_7071`); `SafeString` skips escaping only in HTML text and comments | keep `{!! !!}` and `raw` out of templates it does not trust | `EscapingTest`, `IncludeAndComponentTest`, `EscapeContextDetectorTest`, `EscaperServiceTest` |
| V1.2.2 safe URLs | 1 | a value at the start of a URL attribute renders empty when its scheme is outside http, https, mailto, tel, ftp and sms (`javascript:` and `data:` included, also behind control characters), also when it starts with the end of one, such as `:x` or `-word:x`, because the output before it may have written the rest (an end that is itself in the list is printed, such as the `ftp:` of `sftp:`); literal whitespace, literal letters, digits, `+`, `-` and `.`, earlier outputs and literal text of a branch or loop that wrote nothing do not end the start; the values that an SVG `<animate>` or `<set>` writes are checked too; a `&` of the template in front of a value is written as `&amp;` where a URL may start, because `&` and `Tab;` are a tab for a browser; the rest is encoded for the attribute | print the whole start of a URL as one value: no literal `:` after an output (`{{ scheme }}:{{ rest }}`) | `EscapingTest`, `EscaperServiceTest` |
| V1.2.3 JavaScript and JSON encoding | 1 | values in script and event-handler context become JSON literals with `<`, `>`, `&`, `'` and `"` hex-escaped; there, an output inside a JavaScript or JSON string, template literal or regular expression fails compilation (`TM_7070`), so a literal's quotes never meet the author's | write values in code position: `let n = {{ n }};`; put no output inside a literal `javascript:` URL, which gets attribute escaping only | `EscapingTest`, `JavaScriptScannerTest`, `EscapeContextDetectorTest` |
| V1.3.2 no dynamic code from input | 1 | templates compile to PHP made only of validated names, `var_export`ed literals and a fixed operator table; data never becomes code; `src/` has no `eval()`: constants are calculated, and compiled templates are included from verified files (ADR-013) | register only filters and functions it would let any template call | `ExpressionCompilerTest`, `TemplateCompilerTest`, `NumericExpressionTest`, `CompiledFilesTest` |
| V1.3.7 template injection | 2 | the expression language is closed and unknown filters and functions fail at compile time; in `RenderMode::Sandbox` a `SecurityPolicy` is checked before the template runs, method calls and getters are off, and includes and imports, at any depth, are off by default | render user-authored templates in sandbox mode with the narrowest policy | `FormatsSandboxCacheTest`, `ExpressionLanguageEdgesTest` |
| V1.5.2 safe deserialization | 2 | `CachedLoader` stores strings only (layout, content, format, path), rebuilds and validates them on read, and never deserializes objects | treat the PSR-16 backend as trusted storage | `CachedLoaderTest` |
| V5.3.1 generated files not executed from a public folder | 1 | compiled templates go to a private directory, by default under the system temporary directory; a file only defines a function, so requesting it prints nothing | configure a compiled directory outside the document root | `CompiledFilesTest`, `CompiledDirectoryTest` |
| V5.3.2 trusted file paths | 1 | `TemplateName` rejects empty, absolute, `.` and `..` names before a loader touches storage; compiled files are named by a digest | — | `ValueObjectsTest`, `ContextAndLoaderTest`, `CompiledFilesTest` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; `composer audit` in CI | keep the application's own inventory | CI, `composer sbom` |
| V15.1.3, V15.2.2 resource-demanding functions | 2 | include depth 64, inheritance depth 16, static inlining depth 8, nesting 256 levels (`TM_7014`); the documentation states that loops and strings are not bounded | render untrusted templates in a separate process whose end the application survives, with `memory_limit` and `max_execution_time` set | `IncludeAndComponentTest`, `TemplateCompilerTest`, `OptimizerTest`, `NestingLimitTest` |
| V16.2.5 sensitive data in logs | 2 | render logs record template name, format, timing, memory and the cache flag; events carry context keys, never values | — | `IntegrationsTest` |
| V16.5.1 generic error messages | 2 | messages name the failure, line and template, never the rejected identifier or render data (E-047); the identifier goes to `$subject` | answer clients without exception messages | `ErrorCodesTest` |

The tests of the group `fail-closed` inject faults and hostile input into these controls and expect a
refusal: `kcode test --group=fail-closed`, part of `composer security`.

## Supply chain

- Runtime dependencies: `kariricode/contract` (interfaces of the ecosystem), `kariricode/exception` (the bases
  of the exceptions), `psr/event-dispatcher`, `psr/log` and `psr/simple-cache` (interfaces for events, logs and
  the cache of sources), and the extensions `ctype` and `mbstring`. The `markdown` filter needs
  `league/commonmark`, which the application installs.
- `composer.lock` and `devkit.lock` are committed. `composer security` audits the runtime and the toolchain,
  scans the tree for secrets and runs the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build artifact.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Each release is a signed tag (Specification 4.12.0 §32.2).

## Hardening checklist for applications

- Render user-authored templates only with `RenderMode::Sandbox` and the narrowest `DefaultSecurityPolicy` that works.
- Register only side-effect-free filters and functions in engines that render untrusted templates.
- Keep `{!! !!}` and the `raw` filter out of templates whose authors you do not trust.
- In `<script>` and `on*` attributes, write values in code position (`let n = {{ n }};`); the compiler refuses them inside quotes (`TM_7070`). Use these, never an output inside a `javascript:` URL.
- Build a URL with a variable scheme or host in PHP and print it as one value: `href="{{ url }}"`.
- Render untrusted templates in a separate process whose end the application survives, with `memory_limit` and `max_execution_time` set: a template can crash PHP below the memory limit.
- Set `EngineOptions::$compiledDirectory` to a directory of the application that only the user of the PHP process can write, outside the document root.
- Point `CachedLoader` only at a cache backend that untrusted parties cannot write.

## References

- OWASP ASVS 5.0: https://owasp.org/www-project-application-security-verification-standard/
- OWASP Cross Site Scripting Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
- OWASP Server-Side Template Injection testing guide: https://owasp.org/www-project-web-security-testing-guide/latest/4-Web_Application_Security_Testing/07-Input_Validation_Testing/18-Testing_for_Server-side_Template_Injection
