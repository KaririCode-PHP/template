# KaririCode Template

[![CI](https://github.com/KaririCode-PHP/template/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/template/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/template)](https://packagist.org/packages/kariricode/template)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Component-driven template engine with a closed expression language and context-aware escaping.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Template syntax](#template-syntax)
- [Context-aware escaping (ADR-005)](#context-aware-escaping-adr-005)
- [Components](#components)
- [DPO integration](#dpo-integration)
- [Multi-format output (ADR-004)](#multi-format-output-adr-004)
- [Sandbox mode](#sandbox-mode)
- [Caching](#caching)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

- **Context-aware escaping.** Output is escaped for its position (text, attribute, unquoted attribute, URL, `<script>`, event handler, `style`, `srcdoc`), the model Latte uses; values inside JavaScript strings fail compilation instead of breaking out. Engines that apply `htmlspecialchars()` everywhere, which is Blade's default behaviour, are unsafe inside scripts, event handlers and unquoted attributes (OWASP XSS rules #1–#5).
- **No PHP in templates.** Expressions form a closed language compiled to PHP (like Twig). `{{ system('id') }}` is a compile-time error, not code execution.
- **One syntax, seven formats.** HTML, e-mail HTML, JSON, text, Markdown, RSS and Atom share the grammar; each format has its own escaping.
- **Components and directives.** Blade-style `<x-card>` components with typed props and slots, and Latte-style `t:if` / `t:foreach` / `t:class` attributes.
- **Typed ecosystem integration.** Events, logging and caching go through PSR-14, PSR-3 and PSR-16; exceptions belong to the `kariricode/contract` families, so an HTTP edge can map them without knowing this package.

Current limits: compiled templates are cached per process (one process does not reuse the compilation of another), `stream()` is buffered, `extends` must be a literal, and sandboxed rendering does not bound CPU or memory (see [SECURITY.md](SECURITY.md)).

## Requirements

- PHP ^8.4
- `ext-ctype`
- `ext-mbstring`
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.0.2 || ^3.0
- [psr/event-dispatcher](https://packagist.org/packages/psr/event-dispatcher)
  ^1.0
- [psr/log](https://packagist.org/packages/psr/log) ^3.0
- [psr/simple-cache](https://packagist.org/packages/psr/simple-cache) ^3.0

## Installation

```bash
composer require kariricode/template
```

Requirements: PHP 8.4+, `ext-mbstring`, `ext-ctype`, `kariricode/contract` ^2.11, `kariricode/exception` ^2.0.2 || ^3.0 (the exception bases, which build on the contract alone) and the PSR-3, PSR-14 and PSR-16 interface packages.

## Quickstart

After installation, save the following as `quickstart.php` in the Composer project root and run `php quickstart.php`.
The in-memory loader needs no template directory.

```php
<?php
require_once getcwd() . '/vendor/autoload.php';

use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\TemplateEngine;

$engine = new TemplateEngine(new ArrayLoader(['welcome' => 'Hello {{ name }}!']));
echo $engine->render('welcome', ['name' => 'Ana'])->output;
// Hello Ana!
```

## Usage

```php
// illustrative — reads templates from your templates/ directory
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Loader\FileLoader;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\CacheStrategy;
use KaririCode\Template\Enum\FormatType;

$engine = new TemplateEngine(
    new FileLoader([__DIR__ . '/templates']),            // templates/emails/welcome.html → "emails/welcome"
    new EngineOptions(cache: CacheStrategy::Smart),      // recompiles when a layout or partial changes
);

$result = $engine->render('emails/welcome', ['name' => 'Ana']);

echo $result->output;        // rendered HTML
echo $result->mimeType;      // text/html
echo $result->renderTimeMs;  // telemetry

$json = $engine->render('api/user', ['name' => 'Ana'], FormatType::Json);   // format override

foreach ($engine->stream('reports/big', $data, 8192) as $chunk) {
    echo $chunk;             // chunked output for progressive flushing (buffered internally)
}
```

## Template syntax

The outputs shown below were produced by running each snippet through the engine.

### Output and filters

```twig
{{ title|upper }} · {{ bio|truncate(20) }} · {{ bio|truncate:10,"~" }} · {{ missing|default("n/a") }} · {{ user.nickname?|upper }}
```
→ `KARIRI · Developer building… · Developer~ · n/a · `

`{{ }}` escapes; `{!! !!}` prints raw. Filter arguments use `(a, b)`, `:a, b` or named
arguments `(length=20)`. `?|` skips the whole filter chain when the value is `null`.
Missing variables and `null` are tolerated by every built-in filter. There are 41 filters
(string, naming, number, date, collection, `json`, `markdown`) and 8 functions (`date`,
`range`, `random`, `max`, `min`, `cycle`, `attribute`, `dump`). Translation filters are
composed by the application (see [Ecosystem Integration](#ecosystem)).

### Expressions

```twig
{{ price * qty }} {{ "Total: " ~ price * qty }} {{ n is even ? "even" : "odd" }} {{ "admin" in roles }} {{ 7 // 2 }}
```
→ `10 Total: 10 even 1 3`

- **Arithmetic and concatenation:** `+ - * / // % **`, and `~` for string concatenation. `~` binds looser than `+` and `-`, as in PHP 8.
- **Comparison and logic:** comparisons, `and` / `or` / `not`, `in`, `not in`, and `..` for ranges.
- **Conditional and fallback:** the ternary `?:` and `??`.
- **Tests:** `is defined`, `null`, `empty`, `even`, `odd`, `iterable`, `string`, `number`, `divisible by(n)` and `same as(x)`.
- **Access and literals:** member access `user.address.city`, subscripts `m[k]`, method calls, lists `[1, 2]` and hashes `{a: 1}`.

### Control flow

```twig
{% for item in items %}{{ loop.index }}/{{ loop.length }} {{ item }}{{ loop.last ? "" : ", " }}{% else %}empty{% endfor %}
```
→ `1/2 a, 2/2 b`

The `loop` variable provides `index`, `index0`, `revindex`, `first`, `last`, `length` and `parent`.
Loops restore the outer context when they end, and `{% for k, v in map %}` iterates keys.
The other control tags are `{% if %}…{% elseif %}…{% else %}`, `{% set x = … %}`, the capture form
`{% set html %}…{% endset %}` and `{% spaceless %}`.

### Inheritance

```twig
{# base #}  <title>{% block title %}Site{% endblock %}</title><main>{% block content %}{% endblock %}</main>
{# page #}  {% extends "base" %}{% block title %}Docs · {{ parent() }}{% endblock %}{% block content %}Hi {{ name }}{% endblock %}
```
→ `<title>Docs · Site</title><main>Hi Ana</main>`

Inheritance is resolved at compile time and supports multiple levels, with cycles detected (ADR-007).

### Macros, imports and includes

```twig
{# forms #}  {% macro input(name, type = "text") %}<input type="{{ type }}" name="{{ name }}">{% endmacro %}
{% import "forms" as f %}{{ f.input("email", type = "email") }}
```
→ `<input type="email" name="email">`

The other macro forms are `{% from "forms" import input as field %}` and `{% import _self as ui %}`.
Includes are written `{% include "partials/nav" with {active: "docs"} %}`, and accept `only`
and `ignore missing`. Literal includes are inlined at compile time; dynamic ones are resolved
at runtime, guarded by an include-depth limit of 64 (`TM_7022`).

### Whitespace control and verbatim

```twig
<p>
    {{- name -}}
</p>{% verbatim %}{{ vue_binding }}{% endverbatim %}
```
→ `<p>Ana</p>{{ vue_binding }}`

## Context-aware escaping (ADR-005)

```twig
<a href="{{ url }}" title="{{ t }}">{{ t }}</a><script>const t = {{ t }};</script>
```
With `url = "javascript:alert(1)"` and `t = "\"><script>x</script>"`:
```html
<a href="" title="&quot;&gt;&lt;script&gt;x&lt;/script&gt;">&quot;&gt;&lt;script&gt;x&lt;/script&gt;</a><script>const t = "\u0022\u003E\u003Cscript\u003Ex\u003C\/script\u003E";</script>
```

| Context | Strategy |
|---|---|
| Text | `htmlspecialchars`; `SafeString` (from `raw`, `e`, `nl2br`, `markdown`, macros) passes through |
| Attribute / unquoted attribute | HTML5 attribute escaping / `&#x..;` per code point |
| URL at value start | scheme allow-list (`http(s)`, `mailto`, `tel`, `ftp`, `sms`, relative) + escaping |
| `<script>` | JSON literal with `JSON_HEX_*` |
| `on*=` | JSON literal, then attribute escaping |
| `<style>`, `style=` | CSS `\XXXXXX` escapes |
| `srcdoc=` | text escaping, then attribute escaping |

Values in JavaScript are complete literals, so they go in code position:

```twig
<script>const name = {{ name }}; const greeting = `Hi, ${ {{ name }} }`;</script>
```

`"{{ name }}"`, a value inside a template literal's text or inside a regular expression
fails compilation (`TM_7070`); so do runtime includes, components and `{% slot %}` inside a
script, style or attribute value (`TM_7071`), whose markup is escaped for text. The
detector analyses literal markup only. Dynamic tag or attribute names and markup printed
with `{!! !!}` are not analysed (see ADR-005 *Limits*).

## Components

```twig
<x-alert type="warning" :count="errors|length">Check the form<x-slot name="footer">Contact support</x-slot></x-alert>
```
```php
// illustrative — uses the engine of the quickstart
$engine->addComponentTemplate('alert', 'ui/alert', new ComponentDefinition('alert', [
    'type'  => ['type' => 'string', 'required' => true],
    'count' => ['type' => 'int', 'default' => 0],
]));
```
With `ui/alert` = `<div class="alert alert-{{ type }}">{{ slot("default") }} ({{ count }}){% slot footer %}{% endslot %}</div>`:
→ `<div class="alert alert-warning">Check the form (2)Contact support</div>`

- **Props:** static attributes are strings, while `:prop="expr"` evaluates an expression. Props are validated against the definition (`TM_7051`).
- **Class components** implement `Contract\Component`, whose `$definition` is an interface property, and register with `addComponent()`. Discovering component classes is the application's job: pass what your discovery tool finds to `addComponent()`.

**Directives:**
```twig
<ul><li t:foreach="items as item" t:class="{first: loop.first}" class="row">{{ item }}</li></ul><p t:if="items is empty">No items</p>
```
→ `<ul><li class="row first">a</li><li class="row">b</li></ul>`

## DPO integration

```php
// illustrative — a fragment of the DPO integration; needs the attribute and adapter imports of src/Integration
final class UserView
{
    #[TemplateVar(alias: 'displayName')] public string $name = 'Ana';
    #[TemplateVar(raw: true)]            public string $bioHtml = '<em>dev</em>';
    public string $password = 'never exported';   // skipped: other properties are annotated
}

$context = DpoContextAdapter::merge(new UserView(), TemplateContext::of([]), prefix: 'user');
// {{ user.displayName }}  {{ user.bioHtml }} (SafeString, not escaped)
```

`TemplateContext::of($vars, new ContextSchema(required: ['user'], types: ['page' => 'int'], defaults: ['page' => 1]))`
applies defaults and validates the context (`TM_7021`). Derived contexts (`with()`, `merge()`) are re-validated.

## Multi-format output (ADR-004)

| `FormatType` | `{{ expr }}` produces | MIME type |
|---|---|---|
| `Html`, `Email` | context-escaped HTML | `text/html` |
| `Json` | a JSON value | `application/json` |
| `Text`, `Markdown` | the raw string | `text/plain`, `text/markdown` |
| `Rss`, `Atom` | XML-escaped text | `application/rss+xml`, `application/atom+xml` |

In JSON templates, structural output such as separators uses raw output:
```twig
{"user": {{ name }}, "tags": [{% for t in tags %}{{ t }}{!! loop.last ? "" : "," !!}{% endfor %}]}
```
→ `{"user": "Ana", "tags": ["php","ai"]}`

Formats are `FormatType` cases in the API; strings from configuration are converted at the edge, and an unknown one raises `TM_7003`.

## Sandbox mode

`new TemplateEngine($loader, new EngineOptions(mode: RenderMode::Sandbox))` renders user-authored templates:
- **Allow-lists before execution.** `SecurityPolicy::enforce()` checks tags, filters, functions and method calls against `DefaultSecurityPolicy` before any code runs. `include`, `import`, `raw`, `dump` and method calls are denied by default (`TM_7031`–`TM_7034`).
- **Restricted runtime.** Member access follows `MemberAccess`, and no include resolver is wired.
- **Custom policies.** `new DefaultSecurityPolicy(allowedFilters: [...DefaultSecurityPolicy::FILTERS, 'raw'])`.
- **Not bounded:** CPU time and memory. Set PHP limits for processes that render untrusted templates ([SECURITY.md](SECURITY.md)).

## Caching

| `CacheStrategy` | Recompiles when | Use |
|---|---|---|
| `Always` (default) | the template's own content changes | production with deploy-time restarts |
| `Smart` | the template **or** any merged parent, library or inlined partial changes | development, long-running workers |
| `Never` | every render | debugging |

Keys are hashes of the content and the format (xxh128), never mtimes (ADR-003). The compiled cache is in-memory per process. The engine writes the PHP it runs to files, in `EngineOptions::$compiledDirectory` or a private directory under the system temporary directory (see [Limits](#limits)), but it does not read them to skip a compilation; `template:compile` validates every template (CI gate) but cannot warm web workers. `CachedLoader` caches *sources* in any PSR-16 pool (`new CachedLoader($loader, $psr16, ttlSeconds: 3600)`), validated against the inner loader's `cacheKey()` on every read; it only helps loaders whose `cacheKey()` is cheaper than `load()`. In a loader of your own, `cacheKey()` must return `TemplateSource::$cacheKey` of the source that `load()` returns: with a hash of the content alone, `CachedLoader` never serves an entry and `Smart` recompiles templates with parents or partials on every render.

## Limits

- Rendering writes files. Each compiled template is a PHP file in `new EngineOptions(compiledDirectory: '/app/var/templates')`, or else in `kariricode-template-<user id>` under the system temporary directory. The directory must belong to the user of the PHP process and be writable by nobody else, or the render stops with `TM_7061`; it is created with mode 0700 when it is missing. On a read-only file system, configure a writable one. Above 4,096 files the engine removes the oldest; `clearCache()` removes none ([ADR-013](docs/adr/ADR-013-compiled-templates-run-from-files.md)).
- Nesting stops at 256 levels (`NestingLimit::LEVELS`), or compilation fails with `TM_7014`. In one expression, each operator, bracket and filter counts, so a chain such as `a ~ b ~ c` holds at most 256 operators; items of a list and arguments of a call count separately. Around content, each block, element with a `t:*` directive and component counts; plain HTML elements do not.
- Context-aware escaping sees only literal template text: dynamic tag or attribute names and markup emitted by `{!! !!}` are not analysed, and take the context of the surrounding text ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).
- Inside CSS, values are escaped but `url(...)` schemes are not validated ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).
- `CachedLoader` pays off only when `cacheKey()` is cheaper than `load()` ([ADR-003](docs/adr/ADR-003-content-hash-cache.md)).

## Architecture

```
TemplateEngine ─► Loader (File | Array | Chain | Cached[PSR-16]) ─► TemplateSource (xxh128)
      │
      ├─► TemplateCompiler
      │     TemplateLexer ─► TemplateParser ─► AST (17 node types)
      │       └─ ExpressionLexer / ExpressionCompiler (closed language)
      │     inheritance merge ─► import resolution
      │     StaticInclude ─► ConstantFolding ─► DeadCode ─► Whitespace (html/email)
      │     optional contract Processor (extra AST passes)
      │     {Html | Json | Text | Xml}CodeGenerator ─► CompilationResult
      │
      ├─► Renderer (Sync | Stream | Sandbox) ─► TemplateRuntime ─► RenderResult
      └─► LifecycleEvents (PSR-14) · RenderLog (PSR-3)
```

## Ecosystem

Every coupling goes through `kariricode/contract` or a PSR interface (Spec V4.3.3 §31, ADR-009):

| Concern | Interface | How to use it |
|---|---|---|
| Lifecycle events | PSR-14 `EventDispatcherInterface` | `new EngineOptions(events: $dispatcher)` dispatches `TemplateCompilationStarted`, `TemplateCompiled`, `TemplateRenderStarted`, `TemplateRendered` |
| Render telemetry | PSR-3 `LoggerInterface` | `new EngineOptions(logger: $logger)` logs `template.render`: `debug` on cache hits, `warning` above the slow threshold, `info` otherwise |
| Source cache | PSR-16 `CacheInterface` | `CachedLoader` |
| Extra AST passes | `Contract\Processor\Processor` | `new EngineOptions(astProcessor: $pipeline)`; the result must be a `TemplateNode` (`TM_7043`) |
| Container wiring | `Contract\DI\ServiceProvider` | `TemplateServiceProvider` binds `TemplateEngine`, `Contract\Engine` and `CompileCommand` in `register()`; a PSR-3, PSR-14 or PSR-16 entry of another type is refused (`TM_7044`) |
| Error mapping | `Contract\Exception\*` families | see [Error Handling](#errors) |

Translation, validation of domain objects and class discovery have no contract yet, so the application composes them at its edge instead of this package depending on sibling components:

```php
// illustrative — uses the engine of the quickstart
$engine->addFilter('trans', static fn(?string $key): string => $translator->translate((string) $key));
```

## Errors

Every exception implements `TemplateException` (a `Contract\Exception\ExceptionInterface`) and extends the kariricode/exception base of exactly one contract family, so an edge maps it without knowing this package (ADR-011). `$e->errorCode` is its `TmCode` case and `getCode()` the integer:

| Family | Exceptions | Typical HTTP mapping |
|---|---|---|
| `NotFound` | `TemplateNotFoundException` (7001) | 404 |
| `Validation` | `InvalidTemplateNameException` (7002), `UnsupportedFormatException` (7003), `SecurityException` (7030–7034) | 422 |
| `Configuration` | compile errors (7010–7019, 7070–7071), `ExtensionException` (7040–7044), `ComponentException` (7050–7052) | 500 |
| `Runtime` | `RenderException` (7020–7023), `CacheException` (7060), `CompiledFileException` (7061) | 500 / 503 |

Each failure has its own named constructor, which states its rule (`SyntaxException::closingParenthesisMissing()`, `ComponentException::requiredPropMissing()`); what a handler reads is in typed properties: `$position`, `$subject`, the kind of token found (`SyntaxException::$found`), the prop or variable and the types (`$prop`, `$variable`, `$expectedType`, `$givenType`), the include depth (`$maxDepth`) and the rule of a custom policy (`SecurityException::$ruleName`) (ADR-012). Messages carry the code, template name and line, but never the rejected value (E-047); the rejected identifier is available as `$e->subject`. Compile errors are `Configuration` because templates usually ship with the application; when templates are user input (sandbox), map `CompilationException` to 422 at your edge. The full table is in [CONTRIBUTING.md](CONTRIBUTING.md#error-code-allocation-70007099).

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

### ARFA 1.3 and Spec 4.8.1 compliance

| Principle | Implementation |
|---|---|
| P1 Immutable State Transformation | Values are immutable; every compiler pass returns a new tree; hooked value objects use the E-040 alternative form (`final class`, readonly backed properties, get-only virtual hooks) |
| P4 Protocol Agnosticism | Ports and adapters: seven output formats, loaders, renderers, CLI and PSR integrations at the edge |
| P5 Continuous Observability | Typed PSR-14 events, PSR-3 telemetry with cache hits, coded exceptions with positions |
| P2, P3 | Not claimed: Level 1 (structural) component — the Spec reserves them for Level 2 runtimes (E-009) |

Declared in `composer.json` as `extra.kariricode` = ARFA 1.3 level 1, ASVS 5.0 level 2, Spec 4.8.1. Compliance is measured by tools, not asserted: `composer check` runs, through KaririCode Devkit (ADR-010), PER-CS, PHPStan (max, with the cognitive-complexity rule), Psalm (level 1), the complexity budgets, the tests with the 27-rule conformance suite, and mutation testing; `composer security` audits both locks and scans for secrets — see [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md). `composer perf-cachegrind`, where Valgrind is installed, counts the instructions of a render in the lane `template-render` and fails when they grow more than 1% over the baseline in [tools/quality/devkit-instructions.json](tools/quality/devkit-instructions.json) (ADR-012).

### Metrics

| Metric | Value |
|---|---:|
| Source files | 100 |
| Source lines (physical / logical, excl. comments) | 10,279 / 5,624 |
| Test files / lines | 27 / 4,545 |
| Tests: unit / integration / conformance | 508 / 128 / 30 (666 tests, 1,503 assertions) — OK |
| Conformance rules (Spec V4.3.3) | 27/27, and the CODE-BLOCKS.md registry check |
| PHPStan level max, cognitive complexity ≤ 15 | No errors |
| Psalm error level 1 | No errors found (99.8022% types inferred) |
| PER-CS | 0 of 135 files to fix |
| Complexity budgets (§13) | 452 methods within budget; 1 accepted breach |
| Mutation score (MSI / covered MSI, gate 80) | 87.23 % / 87.23 % (2,882 mutants of covered code) |
| Built-in filters / functions | 41 / 8 |
| AST node types | 17 |
| Output formats | 7 |
| Exception classes / codes | 11, the `TemplateException` interface and `TmCode` / 30 |
| Runtime dependencies | kariricode/contract, kariricode/exception, psr/event-dispatcher, psr/log, psr/simple-cache |
| ADRs / SPECs | 11 / 1 |

Measured on PHP 8.4.28 with KaririCode Devkit 1.2.2 (2026-11-27, release 4.0.0); regenerate with `composer check`. The gates of this revision, measured on its CI run, are in [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md).

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # KaririCode Devkit 1.14.0: the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind  # the render lane's instructions, with OPcache and with JIT, where Valgrind is installed
```

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 99 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). The 6 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`); nothing
is in `require-dev`.

```bash
composer install   # the runtime dependencies
kcode init         # the toolchain pinned in devkit.php, into .kcode/
composer check     # every gate: style, static analysis, complexity, tests, mutation
composer test      # the test suites
composer mutation  # mutation testing
composer security  # Composer audit and the secret scan
composer sbom      # CycloneDX SBOM
composer perf-cachegrind  # the render lane's instructions, where Valgrind is installed (ADR-012)
```

## Documentation

| Document | Description |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-template-engine.md) | Technical specification (pipeline, language, runtime contract, error codes) |
| [ADR-001](docs/adr/ADR-001-parser-reuse.md) | Reuse KaririCode\Parser — *superseded by ADR-008* |
| [ADR-002](docs/adr/ADR-002-duck-typed-bridges.md) | Duck-typed ecosystem bridges — *superseded by ADR-009* |
| [ADR-003](docs/adr/ADR-003-content-hash-cache.md) | Content-hash keys and dependency-aware invalidation |
| [ADR-004](docs/adr/ADR-004-multi-format.md) | Multi-format output via code generators |
| [ADR-005](docs/adr/ADR-005-context-aware-escaping.md) | Context-aware escaping |
| [ADR-006](docs/adr/ADR-006-smart-html-attributes.md) | `t:*` directives |
| [ADR-007](docs/adr/ADR-007-compile-time-inheritance.md) | Compile-time inheritance, imports, visitor split |
| [ADR-008](docs/adr/ADR-008-self-contained-front-end.md) | Self-contained front-end and closed expression language |
| [ADR-009](docs/adr/ADR-009-contract-and-psr-coupling.md) | Ecosystem coupling through kariricode/contract and PSR interfaces |
| [ADR-010](docs/adr/ADR-010-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit, complexity and mutation gates |
| [ADR-011](docs/adr/ADR-011-exceptions-on-the-family-bases.md) | Exceptions on the kariricode/exception bases, codes in TmCode |
| [ADR-012](docs/adr/ADR-012-specification-4.8.1-failures-and-a-render-lane.md) | Specification 4.8.1: one rule per named constructor, typed failure data, a render lane |
| [ADR-013](docs/adr/ADR-013-compiled-templates-run-from-files.md) | Compiled templates run from verified files, never through `eval()` |
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | the gates of Specification 4.8.1, measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | the gates of Specification 4.6.0, measured |
| [QD-V433](docs/quality/QD-V433-COMPLIANCE.md) | Generated compliance report |
| [Deep Review R2](docs/quality/DEEP-REVIEW-R2.md) | Findings, fixes and regression tests |
| [SECURITY](SECURITY.md) · [CONTRIBUTING](CONTRIBUTING.md) · [CHANGELOG](CHANGELOG.md) | Threat model · rules, gates, error codes · release notes |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/template/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
