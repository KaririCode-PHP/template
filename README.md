# KaririCode Template

[![CI](https://github.com/KaririCode-PHP/template/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/template/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/template)](https://packagist.org/packages/kariricode/template)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.12.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.12.0)

Component-driven template engine with a closed expression language and context-aware escaping.

A value printed into a page is safe only when it is escaped for the place where
it lands: text, an attribute, a link and a script each need something different,
and one missed place can be a cross-site scripting hole. This library compiles
templates to PHP and chooses the escaping of each output from the markup around
it. Templates contain no PHP: they use a closed expression language with
inheritance, macros, components and filters.

Use it to render the pages of a web application, the HTML and text parts of
e-mails, JSON documents and RSS or Atom feeds with one syntax, to keep a library
of UI components with checked props, or to let users write their own templates in
a sandbox. It needs no framework and no running service. It does need a directory
that the user of the PHP process owns and can write, because compiled templates
run from files: see [Requirements](#requirements).

## Contents

- [Overview](#overview)
- [Features](#features)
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

A loader finds a template by name. The compiler parses it, merges its parents,
macros and literal partials, and writes PHP in which every output already has the
escaping of its format and position. A renderer runs that PHP with your variables and returns the output, its
MIME type and timing. A syntax error, an unknown filter or an output in a place
that no escaping makes safe stops the compilation, before anything is printed.

| You want to | Use | See |
|---|---|---|
| render the pages of a site from shared layouts and partials | inheritance, includes and macros, loaded from files | [Template syntax](#template-syntax) |
| print user data in text, links, attributes and scripts | context-aware escaping, on by default for HTML | [Context-aware escaping](#context-aware-escaping-adr-005) |
| keep buttons, alerts and cards in one place | `<x-…>` components with typed props and slots | [Components](#components) |
| produce e-mail bodies, JSON or feeds with the same syntax | an output format for each loader or render | [Multi-format output](#multi-format-output-adr-004) |
| expose only some fields of a view object | attributes on its properties, and a checked context | [DPO integration](#dpo-integration) |
| render a template that a customer wrote | the sandbox and its allow-lists | [Sandbox mode](#sandbox-mode) |
| find broken templates before a deployment | the `template:compile` command | [Checking templates before a deployment](#checking-templates-before-a-deployment) |
| see which renders are slow | PSR-3 records and PSR-14 events | [Ecosystem](#ecosystem) |

**What stays your work.** The library returns text: your application sends the
response or the message ([KaririCode Email](https://github.com/KaririCode-PHP/email)
writes and sends e-mail). It has no translation, which you register as a filter,
for example over [KaririCode I18n](https://github.com/KaririCode-PHP/i18n); it does
not inline CSS for e-mail; and it does not limit the time or memory of a render.
Its links to other code are PSR interfaces and
[kariricode/contract](https://github.com/KaririCode-PHP/contract), so any PSR-3
logger, PSR-14 dispatcher or PSR-16 cache works.

## Features

**Writing templates**

- **Expression language.** Arithmetic, comparisons, ranges, tests, `??`, lists and
  hashes, and access to arrays, properties and methods. An unregistered function
  such as `system()` is a compilation error. [Expressions](#expressions)
- **Filters and functions.** Built-in filters for strings, naming styles, numbers,
  dates, collections, JSON and Markdown, and functions such as `range` and `cycle`.
  Your own come one by one or as a named extension, which may add global variables.
  [Output and filters](#output-and-filters), [Ecosystem](#ecosystem)
- **Reuse.** Layouts with several levels of inheritance, macros with default and
  named arguments, and includes by literal or computed name.
  [Inheritance](#inheritance), [Macros, imports and includes](#macros-imports-and-includes)
- **Components and directives.** A component is a template or a PHP class, with
  props checked by type and named slots. `t:if`, `t:foreach` and `t:class` put
  control flow on an HTML element. [Components](#components)

**Output**

- **Context-aware escaping.** HTML text, quoted and unquoted attributes, URLs,
  scripts, event handlers, styles and `srcdoc` each get their own. An output inside
  a JavaScript string does not compile. The escaper can also be called from PHP.
  [Context-aware escaping](#context-aware-escaping-adr-005)
- **Seven formats.** HTML, e-mail HTML, JSON, RSS and Atom encode each value; text
  and Markdown print it as it is. [Multi-format output](#multi-format-output-adr-004)
- **Whole or in chunks.** `render()` returns a result with its MIME type, time and
  memory; `stream()` hands out the finished output in pieces. [Usage](#usage)

**Where templates and data come from**

| Loader | Reads from | Choose it for |
|---|---|---|
| `FileLoader` | directories, searched in order | an application's templates; one extension and one format for each loader |
| `ArrayLoader` | memory | tests and short generated templates |
| `ChainLoader` | other loaders; the first that has the name wins | themes that override a base, or one loader for each format |
| `CachedLoader` | a PSR-16 cache in front of another loader | a source that is slow to read but has a cheap key ([Caching](#caching)) |
| your own | `Contract\Loader` | a database or an object store |

- **Typed data.** A context schema sets required variables, types and defaults. An
  adapter exports the public properties of an object, or only the ones you mark.
  [DPO integration](#dpo-integration)

**Running it**

- **Sandbox.** Allow-lists for tags, filters, functions and methods, checked before
  the template runs, or a policy of your own. [Sandbox mode](#sandbox-mode)
- **Compiled-template cache.** In the memory of the process, with three strategies:
  follow the template, follow its parents and partials too, or none.
  [Caching](#caching)
- **Template check.** `template:compile` compiles every template of a loader and
  reports each failure with its code.
  [Checking templates before a deployment](#checking-templates-before-a-deployment)
- **Observability.** Four PSR-14 events around compilation and rendering, and one
  PSR-3 record for each `render()`, a warning when it was slow. Neither carries the
  values of variables. [Ecosystem](#ecosystem)
- **Container.** A service provider for containers of `kariricode/contract` uses the
  logger, dispatcher and cache that are bound there. [Ecosystem](#ecosystem)
- **Compiler parts.** Lexer, parser, syntax tree, visitors, optimizers and code
  generators are public. Use them to list what a template uses, or to change the
  tree with a pass of your own. [Architecture](#architecture)
- **Coded errors.** Every exception of the package has a code and belongs to
  one error family, which an HTTP layer can map to a status; a compilation error
  also names the template and the line. [Errors](#errors)

## Requirements

- PHP ^8.4
- `ext-ctype`
- `ext-mbstring`
- A directory for compiled templates that **belongs to the user of the PHP process**
  and that nobody else can write. By default it is `kariricode-template-<user id>`
  under the system temporary directory, created on the first render. In production,
  configure one outside the document root; on a read-only file system, name a
  subdirectory of a writable mount and let the engine create it ([Usage](#usage),
  [ADR-013](docs/adr/ADR-013-compiled-templates-run-from-files.md))
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11 || ^3.0
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0
- [psr/event-dispatcher](https://packagist.org/packages/psr/event-dispatcher)
  ^1.0
- [psr/log](https://packagist.org/packages/psr/log) ^3.0
- [psr/simple-cache](https://packagist.org/packages/psr/simple-cache) ^3.0
- Optional: [league/commonmark](https://packagist.org/packages/league/commonmark),
  for the `markdown` filter; without it the filter only escapes the text and keeps
  its line breaks

## Installation

```bash
composer require kariricode/template
```

## Usage

Save this as `welcome.php` in the root of your Composer project and run
`php welcome.php`. The templates are in memory, so it needs no template directory;
the compiled PHP goes to the default directory under the system temporary
directory.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\TemplateEngine;

$engine = new TemplateEngine(new ArrayLoader([
    'layout'  => '<h1>{% block title %}Shop{% endblock %}</h1>{% block content %}{% endblock %}',
    'welcome' => '{% extends "layout" %}{% block content %}<a href="{{ site }}">Hello, {{ name }}!</a>{% endblock %}',
]));

$page = $engine->render('welcome', ['name' => '<b>Ana</b>', 'site' => 'javascript:alert(1)']);

assert($page->output === '<h1>Shop</h1><a href="">Hello, &lt;b&gt;Ana&lt;/b&gt;!</a>');

echo $page->output, PHP_EOL;
```

It prints `<h1>Shop</h1><a href="">Hello, &lt;b&gt;Ana&lt;/b&gt;!</a>`: the name is
escaped as text, and the link is empty because `javascript:` is not an allowed
scheme.

In an application, load templates from files and choose the directory of the
compiled ones. **Before the first production render**, make sure that the user of
the PHP process (the PHP-FPM pool user, for example) owns that directory and that
neither its group nor others can write it. When it is missing, the engine creates
it with mode 0700; when it is not safe, the render stops with `TM_7061`.

```php
// illustrative: reads templates from your templates/ directory
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Loader\ChainLoader;
use KaririCode\Template\Core\Loader\FileLoader;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\CacheStrategy;
use KaririCode\Template\Enum\FormatType;

$engine = new TemplateEngine(
    new ChainLoader([
        new FileLoader([__DIR__ . '/templates']),                             // templates/emails/welcome.html → "emails/welcome"
        new FileLoader([__DIR__ . '/templates'], '.json', FormatType::Json),  // templates/api/user.json → "api/user"
    ]),
    new EngineOptions(
        cache: CacheStrategy::Smart,                       // also recompiles when a layout or partial changes
        compiledDirectory: __DIR__ . '/var/templates',     // owned by the PHP user, outside the document root
    ),
);

$result = $engine->render('emails/welcome', ['name' => 'Ana']);

echo $result->output;        // the rendered HTML
echo $result->mimeType;      // text/html
echo $result->renderTimeMs;  // the time of the render, in milliseconds

foreach ($engine->stream('reports/big', ['rows' => $rows], 8192) as $chunk) {
    echo $chunk;             // pieces of 8192 bytes of the finished output
}
```

## Template syntax

### Output and filters

```twig
{{ title|upper }} · {{ bio|truncate(20) }} · {{ bio|truncate:10,"~" }} · {{ missing|default("n/a") }} · {{ user.nickname?|upper }}
```

→ `KARIRI · Developer building… · Developer~ · n/a · `

`{{ }}` escapes; `{!! !!}` prints raw. Filter arguments use `(a, b)`, `:a, b` or named
arguments `(length=20)`. `?|` skips the whole filter chain when the value is `null`.
Missing variables and `null` are tolerated by every built-in filter. An array prints
nothing by itself: print its items with `join`, `json` or a loop.

| Group | Filters |
|---|---|
| Text | `upper`, `lower`, `title`, `capitalize`, `ucfirst`, `lcfirst`, `trim`, `truncate`, `replace`, `striptags`, `nl2br` |
| Escaping | `e` and `escape` (with a strategy: `html`, `html_attr`, `js`, `css`, `url`), `raw`, `url_encode` |
| Naming | `kebab`, `snake`, `camel`, `pascal` |
| Numbers and dates | `number_format`, `abs`, `round`, `date` |
| Collections | `length`, `first`, `last`, `keys`, `values`, `sort`, `rsort`, `unique`, `reverse`, `merge`, `join`, `split`, `slice`, `batch`, `chunk` |
| Other | `default`, `json`, `markdown` |

The functions are `date`, `range`, `random`, `max`, `min`, `cycle`, `attribute` and `dump`.
The application adds its own, translation included (see [Ecosystem](#ecosystem)).

### Expressions

```twig
{{ price * qty }} {{ "Total: " ~ price * qty }} {{ n is even ? "even" : "odd" }} {{ "admin" in roles }} {{ 7 // 2 }}
```

→ `10 Total: 10 even 1 3`

- **Arithmetic and concatenation:** `+ - * / // % **`, and `~` for string concatenation. `~` binds looser than `+` and `-`, as in PHP 8.
- **Comparison and logic:** comparisons, `and` / `or` / `not`, `in`, `not in`, and `..` for ranges.
- **Conditional and fallback:** the ternary `?:` and `??`.
- **Tests:** `is defined`, `null`, `empty`, `even`, `odd`, `iterable`, `string`, `number`, `divisible by(n)` and `same as(x)`.
- **Access and literals:** member access `user.address.city` and `rows.0.1`, subscripts `m[k]`, method calls, lists `[1, 2]` and hashes `{a: 1}`.

### Control flow

```twig
{% for item in items %}{{ loop.index }}/{{ loop.length }} {{ item }}{{ loop.last ? "" : ", " }}{% else %}empty{% endfor %}
```

→ `1/2 a, 2/2 b`

The `loop` variable provides `index`, `index0`, `revindex`, `first`, `last`, `length` and `parent`.
Loops restore the outer context when they end, and `{% for k, v in map %}` iterates keys.
The other control tags are `{% if %}…{% elseif %}…{% else %}`, `{% set x = … %}`, the capture form
`{% set html %}…{% endset %}` and `{% spaceless %}`, which leaves out the whitespace between two tags
and at its ends; an end that stands in a tag keeps it, because there it separates the attributes.

### Inheritance

```twig
{# base #}  <title>{% block title %}Site{% endblock %}</title><main>{% block content %}{% endblock %}</main>
{# page #}  {% extends "base" %}{% block title %}Docs · {{ parent() }}{% endblock %}{% block content %}Hi {{ name }}{% endblock %}
```

→ `<title>Docs · Site</title><main>Hi Ana</main>`

Inheritance is resolved at compile time and supports multiple levels, with cycles detected (ADR-007).
A block of the page goes to its place in the base, so a condition or a loop around it has no effect there and
does not compile (`TM_7012`), unless another block stands around both: write it inside the block.
A block inside another block of the page is printed where it stands, and it also replaces the block of its name
elsewhere in the base, whatever a condition around it says.

### Macros, imports and includes

```twig
{# forms #}  {% macro input(name, type = "text") %}<input type="{{ type }}" name="{{ name }}">{% endmacro %}
{% import "forms" as f %}{{ f.input("email", type = "email") }}
```

→ `<input type="email" name="email">`

The other macro forms are `{% from "forms" import input as field %}` and `{% import _self as ui %}`.
Includes are written `{% include "partials/nav" with {active: "docs"} %}`, and accept `only`
and `ignore missing`, in any order. Literal includes are inlined at compile time; dynamic ones
are resolved at runtime, guarded by an include-depth limit of 64 (`TM_7022`).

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
| Attribute / unquoted attribute | HTML5 attribute escaping / `&#x..;` per code point, and `""` for an empty value before a space |
| URL at value start | scheme allow-list (`http(s)`, `mailto`, `tel`, `ftp`, `sms`, relative) + escaping |
| `<script>` | JSON literal with `JSON_HEX_*` |
| `on*=` | JSON literal, then attribute escaping |
| `<style>`, `style=` | CSS `\XXXXXX` escapes, preserving complete decimal numbers and hex colors |
| `srcdoc=` | text escaping, then attribute escaping, in the text of its document and in quoted values of plain attributes; elsewhere in that document an output does not compile (`TM_7070`) |

Values in JavaScript are complete literals, so they go in code position:

```twig
<script>const name = {{ name }}; const greeting = `Hi, ${ {{ name }} }`;</script>
```

`"{{ name }}"`, a value inside a template literal's text or inside a regular expression
does not compile (`TM_7070`); neither do runtime includes, components and `{% slot %}` inside a
script, style or attribute value (`TM_7071`), whose markup is escaped for text. The
detector analyses literal markup only (see [Limits](#limits)).

To escape a value in PHP, outside a template, call `EscaperService::escape()` with an `EscapeStrategy`:

```php
use KaririCode\Template\Core\Security\EscaperService;
use KaririCode\Template\Enum\EscapeStrategy;

assert((new EscaperService())->escape('<b>', EscapeStrategy::Html) === '&lt;b&gt;');
```

## Components

```twig
<x-alert type="warning" :count="errors|length">Check the form<x-slot name="footer">Contact support</x-slot></x-alert>
```

The markup is a template, `ui/alert`, registered under the name of the component:

```php
use KaririCode\Template\Core\Component\ComponentDefinition;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\TemplateEngine;

$engine = new TemplateEngine(new ArrayLoader([
    'ui/alert' => '<div class="alert alert-{{ type }}">{{ slot("default") }} ({{ count }}){% slot footer %}{% endslot %}</div>',
    'form'     => '<x-alert type="warning" :count="errors|length">Check the form<x-slot name="footer">Contact support</x-slot></x-alert>',
]));

$engine->addComponentTemplate('alert', 'ui/alert', new ComponentDefinition('alert', [
    'type'  => ['type' => 'string', 'required' => true],
    'count' => ['type' => 'int', 'default' => 0],
]));

assert($engine->render('form', ['errors' => ['name', 'e-mail']])->output
    === '<div class="alert alert-warning">Check the form (2)Contact support</div>');
```

- **Props:** static attributes are strings, while `:prop="expr"` evaluates an expression. Props are validated against the definition (`TM_7051`).
- **Class components** implement `Contract\Component`, whose `$definition` is an interface property, and register with `addComponent()`. Discovering component classes is the application's job: pass what your discovery tool finds to `addComponent()`.

**Directives:**

```twig
<ul><li t:foreach="items as item" t:class="{first: loop.first}" class="row">{{ item }}</li></ul><p t:if="items is empty">No items</p>
```

→ `<ul><li class="row first">a</li><li class="row">b</li></ul>`

The value stands in quotes, and each directive once in a tag. The names are read in any letter case, on every element except components and slots. A directive inside an `{% if %}` of its tag applies whatever the condition says, so write the condition into the directive, and a class that depends on one into `t:class`. A template comment around a directive turns it off. An attribute that starts with `t:` and cannot be applied, such as `t:fi="user"` or `t:if=user`, stops the compilation (`TM_7011`, `TM_7012`), because on the page it would hide nothing. To print one, for another tool or an XML namespace, put it between `{% verbatim %}` and `{% endverbatim %}` ([ADR-014](docs/adr/ADR-014-templates-that-6.0.0-refuses.md)).

## DPO integration

Objects can go into the context as they are: `{{ user.name }}` reads a public property
and, outside the sandbox, `name()`, `getName()`, `isName()` or `hasName()`. To choose what
a template may see of a view object (a DPO, in the terms of the KaririCode Specification),
mark its properties and export it:

```php
use KaririCode\Template\Attribute\TemplateVar;
use KaririCode\Template\Core\Context\ContextSchema;
use KaririCode\Template\Core\Context\DpoContextAdapter;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\TemplateEngine;

final class UserView
{
    #[TemplateVar(alias: 'displayName')] public string $name = 'Ana';
    #[TemplateVar(raw: true)] public string $bioHtml = '<em>dev</em>';   // trusted markup, not escaped
    public string $password = 'secret';                                  // not exported: others are marked
}

$schema  = new ContextSchema(types: ['page' => 'int'], defaults: ['page' => 1]);
$context = DpoContextAdapter::merge(new UserView(), TemplateContext::of([], $schema), prefix: 'user');

$engine = new TemplateEngine(new ArrayLoader([
    'profile' => '{{ user.displayName }}, {{ user.bioHtml }}, [{{ user.password }}], page {{ page }}',
]));

assert($engine->render('profile', $context->variables)->output === 'Ana, <em>dev</em>, [], page 1');
```

When no property is marked, every public one is exported. Objects inside become arrays, and
an object that contains itself, as a child that knows its parent does, is `null` where it
comes back. A countable traversable such as `ArrayObject` exports its items with their keys;
object items follow the same `#[TemplateVar]` rules, including cycle detection. Plain arrays
remain unchanged. Iteration may run user code, so pass only finite, trusted collections.

A schema also takes `required: ['user']`. A context that breaks its schema fails with
`TM_7021`, and the ones derived from it with `with()`, `merge()` or `without()` are checked
again.

## Multi-format output (ADR-004)

| `FormatType` | `{{ expr }}` produces | MIME type |
|---|---|---|
| `Html`, `Email` | context-escaped HTML | `text/html` |
| `Json` | a JSON value | `application/json` |
| `Text`, `Markdown` | the raw string | `text/plain`, `text/markdown` |
| `Rss`, `Atom` | XML-escaped text | `application/rss+xml`, `application/atom+xml` |

`Text` and `Markdown` do not escape: do not send their output as HTML.

In JSON templates, structural output such as separators uses raw output:

```twig
{"user": {{ name }}, "tags": [{% for t in tags %}{{ t }}{!! loop.last ? "" : "," !!}{% endfor %}]}
```

→ `{"user": "Ana", "tags": ["php","ai"]}`

Every value gives valid JSON, here and in a `<script>`: what JSON has no form for, such as
`NAN` or a resource, is `null`, also inside an array or an object.

The format belongs to the loader, and `render()` can replace it for one call:
`$engine->render('feed', $data, FormatType::Rss)`. The replacement covers the template and
what is merged into it. A partial of another format and the template of a component keep the
format of their loader (see [Limits](#limits)).

Formats are `FormatType` cases in the API; strings from configuration are converted at the edge, and an unknown one raises `TM_7003`.

## Sandbox mode

`RenderMode::Sandbox` renders templates whose authors you do not trust:

```php
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\RenderMode;
use KaririCode\Template\Exception\SecurityException;

$engine = new TemplateEngine(
    new ArrayLoader(['greeting' => 'Hi {{ name|upper }}', 'probe' => '{{ dump(name) }}']),
    new EngineOptions(mode: RenderMode::Sandbox),
);

assert($engine->render('greeting', ['name' => 'Ana'])->output === 'Hi ANA');

try {
    $engine->render('probe', ['name' => 'Ana']);
    $refused = null;
} catch (SecurityException $exception) {
    $refused = $exception->getCode();
}

assert($refused === 7031);
```

- **Allow-lists before execution.** `SecurityPolicy::enforce()` checks tags, filters, functions and method calls before any code runs. By default `extends`, `include`, `import`, the `raw` filter, `dump` and method calls are denied (`TM_7031`–`TM_7034`), and so are filters and functions that you registered until the policy names them.
- **Restricted runtime.** Getters are never called, and an include that has to be resolved while rendering always fails (`TM_7023`).
- **Custom policies.** `new DefaultSecurityPolicy(allowedFilters: [...DefaultSecurityPolicy::FILTERS, 'raw'])`, or your own `Contract\SecurityPolicy`, given as `EngineOptions::$securityPolicy`.
- **What the template can read.** Every public property of the objects in the context. Pass only the data its author may see.
- **What it can print.** Any markup, scripts included: the author writes the HTML, and `{!! !!}` prints a value unescaped. The sandbox protects your server, not the visitors of the page: show the result in an isolated frame, or clean it, when they are not the author.
- **Not bounded:** CPU time and memory. A template can end the PHP process, even below `memory_limit`: render untrusted templates in a separate process whose end the application survives, with PHP limits set ([SECURITY.md](SECURITY.md)).

## Caching

| `CacheStrategy` | Recompiles when | Use |
|---|---|---|
| `Always` (default) | the template's own content changes | production with deploy-time restarts |
| `Smart` | the template **or** any merged parent, library or inlined partial changes | development, long-running workers |
| `Never` | every render | debugging |

Keys are hashes of the content and the format (xxh128), never modification times ([ADR-003](docs/adr/ADR-003-content-hash-cache.md)). The cache is in the memory of one engine: under PHP-FPM, where each request builds a new engine, each request compiles the templates that it renders. The PHP files in the compiled directory are what the engine runs; it does not read them to skip a compilation.

`CachedLoader` caches the *sources*, not the compiled code, in any PSR-16 pool: `new CachedLoader($loader, $psr16, ttlSeconds: 3600)`. It checks each entry against the inner loader's `cacheKey()`, so it only helps when that key is cheaper to get than the source, as with a database column that holds it; in front of `FileLoader` it brings nothing. A cache that refuses a write stops the render with `TM_7060`.

In a loader of your own, `cacheKey()` must return `TemplateSource::$cacheKey` of the source that `load()` returns: with a hash of the content alone, `CachedLoader` never serves an entry and `Smart` recompiles templates with parents or partials on every render.

### Checking templates before a deployment

`CompileCommand` compiles every template that the loader can list, writes one line for each failure and returns 0, or 1 when one failed. The package installs no executable: call the command from a script or from your console application.

```php
// illustrative: bin/check-templates.php of your application, with its $engine
use KaririCode\Template\Core\Console\CompileCommand;

exit((new CompileCommand(compiler: $engine->compiler, loader: $engine->loader, engineOptions: $engine->options))->run([
    '--verbose' => true,
    '--sandbox' => true,
    '--diagnostics' => true,
    '--check-compiled-directory' => true,
]));
```

`--diagnostics` reports ignored legacy tag headers and repeated literal hash keys with template names and line numbers. It does not refuse templates accepted by 6.0 or change the exit status. For HTML and email, it also warns about literal partials, macros and captured set blocks containing misplaced directives or unmatched opening tags. For straight-line fragments with interpolated values, it reports potential structural problems without evaluating those values. It does not infer the output of branches, loops or runtime includes. Multiple warnings and independently detectable output syntax errors can be reported in one run. The diagnostic pass does not resolve application filter/function names, inheritance or macro calls; the ordinary compilation remains authoritative and still stops at its first fatal error per source. If lexing stops early, the tool preserves diagnostics for the tokens already emitted without guessing subsequent boundaries.

`--format=json` compiles every template as that format. Opt in to `--sandbox` to enforce the configured
policy against compilation metadata and `--check-compiled-directory` to check the directory the renderer
uses (creating it if missing). The command executes no template code, warms no web-worker cache, and
reports the first compilation or policy error per template.

## Limits

- **Rendering writes files.** Each compiled template is a PHP file in `new EngineOptions(compiledDirectory: '/app/var/templates')`, or else in `kariricode-template-<user id>` under the system temporary directory. The directory must belong to the user of the PHP process and be writable by nobody else, or the render stops with `TM_7061`; it is created with mode 0700 when it is missing. On a read-only file system, configure a subdirectory of a writable mount, so that the engine creates it with the right owner and mode. Two system users cannot share one: a deployment tool and PHP-FPM each need their own. On Windows, where PHP reports neither owner nor permissions, only links are refused. Above 4,096 files the engine removes the oldest; `clearCache()` removes none ([ADR-013](docs/adr/ADR-013-compiled-templates-run-from-files.md)).
- **Compiled templates are not shared.** Each engine compiles for itself and keeps the result in memory, with no size limit; in a long-running worker whose templates keep changing, call `clearCache()`. PHP itself keeps about 300 bytes for each time that the engine includes a compiled file, until the process ends, so do not use `CacheStrategy::Never`, which includes one on every render, in such a worker. Use one engine for each worker or coroutine ([ADR-003](docs/adr/ADR-003-content-hash-cache.md)).
- **A partial keeps its own format.** A partial of another format than the page, and the template of a component, are rendered as their loader says. A partial from a `Text` loader puts unescaped values into an HTML page, and an HTML partial puts HTML escaping into JSON. Give a page and its partials one format ([ADR-004](docs/adr/ADR-004-multi-format.md)).
- **The sandbox bounds neither CPU nor memory**, and its output is markup that you should not trust ([Sandbox mode](#sandbox-mode), [SECURITY.md](SECURITY.md)).
- `stream()` renders everything first, so it saves no memory; it also sends no `TemplateRendered` event and writes no log record.
- `extends` takes a literal name, and the seven formats are a closed set ([SPEC-001](docs/spec/SPEC-001-template-engine.md)).
- A generator can be read once. `first` takes only its first item; a loop, or any other filter that needs the items, reads all of them, and the next reading fails the render (`TM_7020`). `length` gives 0 for a generator, and for any iterator that is not `Countable`, because counting would leave nothing for the loop after it. Pass an array when a template needs the items more than once.
- `CompileCommand` finds nothing in a loader that does not implement `TemplateCatalog`: it reports 0 templates and returns 0. Check the count when the loader is your own.
- The arguments of a call are checked when it runs, not when the template compiles. A filter or a function that gets an unknown name, a name twice or too few arguments fails the render (`TM_7020`), and [the template check](#checking-templates-before-a-deployment) does not report it. A method does the same, but takes the last value of a repeated name. A macro ignores what it does not declare.
- E-mail output is plain HTML: no CSS inlining ([ADR-004](docs/adr/ADR-004-multi-format.md)).
- Nesting stops at 256 levels, or compilation fails with `TM_7014`. In one expression, each operator, bracket and filter counts, and each pair of numbers in a path such as `rows.0.1`, so a chain such as `a ~ b ~ c` holds at most 256 operators; items of a list and arguments of a call count separately. Around content, each block, element with a `t:*` directive and component counts; plain HTML elements do not.
- A `t:*` directive must stand in the same template as the tag of its element. In a macro, a `{% set %}` block or a partial included at runtime that writes only attributes, the engine does not see the tag around them and prints the directive.
- Inside an element with `t:if` or `t:foreach`, close what you open, in the same template and in the same branch of a condition. In HTML, e-mail, RSS and Atom the engine reads the element as a browser does, and refuses to compile when it leaves a tag, a comment, a script, a quoted value or an element of its own name open, or closes one that it did not open (`TM_7013`). It does not check inner elements of other names, such as the `<div>` in `<span t:if="a"><div></span>`, and it takes `<div/>` for an empty element, although a browser ignores the `/`: write `<div></div>`. Nor can it check tags that it does not see: those that a macro, a component, a slot, a `{% set %}` block, `{!! !!}` or a partial included at runtime prints (with `optimize: false` that is every partial), and those whose name an output writes. When such a part opens an element of the same name and the template closes it, the element ends too early, and the rest is shown although `t:if` is false. The same happens when only one branch of a condition closes an element that stands open: `<div t:if="a"><div>{% if b %}</div>{% endif %}…` ([ADR-014](docs/adr/ADR-014-templates-that-6.0.0-refuses.md)).
- Put quotes around a value that ends in an output right before `/>`. Without them only the closing tags tell whether the element is empty, as in `<circle t:if="on" cx={{ x }}/>`, or has content, as in `<a t:if="user" href=/u/{{ id }}/>name</a>`. When a template uses one element name in both ways, a directive can count the content of one as that of another ([ADR-014](docs/adr/ADR-014-templates-that-6.0.0-refuses.md)).
- Context-aware escaping sees only literal template text. An output that stands in a tag but in no value, as in `<h{{ level }}>` or `<p {{ name }}>`, is escaped as text, so each word of it counts as an attribute: print only names that you chose. An output right after the name of an element, as in `<a{!! attributes !!}>`, is read as attributes. Leave a space before an attribute that you write after it, because an empty output would join it to the name. Where an output writes the name of an attribute, or its end, the value is escaped as that of a plain attribute, not for a URL, a script or a style: check a URL before you print it there. That output has to print a name: after an empty one a browser takes the quote for a part of a name, and each word of the value for an attribute, so write `{% if name %}{{ name }}="{{ value }}"{% endif %}`. The content of an element that an output names, as in `<{{ tag }}>`, is escaped as text, so never let it name a `<script>` or a `<style>`. Markup that `{!! !!}` prints is not analysed either ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).
- Close in the body of a loop what it opens. It is read once, from the place where the loop starts, so when it ends inside a tag or a quote that it opened, the values in it and after it are escaped as if the loop had one round. The branches of a condition may end at different places: a value after them is escaped so that it is safe at each, or the template does not compile ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).
- Open and close markup in one `{% set %}` block. A block is read where it stands, not where you print it: when one block opens a tag, a quote or a script and another one closes it, the values between the two are escaped for the place where the blocks stand, and so is a value in a block that you print at another place with `{!! !!}` ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).
- The scheme of a URL is checked in the attributes that hold one in HTML, such as `href`, `src`, `action`, `data` and `poster`, and in what the SVG elements `<animate>` and `<set>` write (`to`, `from`, `by`, and each part of `values`); check a URL in PHP before you print it in any other attribute. The check reads the value that writes the scheme, so print the start of a URL as one value: in `href="{{ host }}{{ port }}"` a port such as `:8080` is left out, because a value that starts with `:` could complete a scheme, and a relative URL such as `10:30` needs `./` in front; behind letters, digits, `+`, `-` and `.` of the template the check goes on, so in `href="page-{{ id }}"` a value such as `a:b` is left out; in `href="{{ scheme }}:{{ rest }}"` the literal colon completes a scheme that nobody checked ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).
- An output inside a literal `javascript:` URL, as in `href="javascript:go({{ id }})"`, is escaped for the attribute only, so a hostile value runs as code. Use an event handler or a script, where values are written as JSON literals ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).
- Inside CSS, values are escaped but `url(...)` schemes are not validated, and `srcset` is checked only at the start of its value ([ADR-005](docs/adr/ADR-005-context-aware-escaping.md)).

## Architecture

```text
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

The parts also work without the engine. A compilation tells what a template uses, for example
to review the templates of customers:

```php
use KaririCode\Template\Core\Compiler\TemplateCompiler;
use KaririCode\Template\ValueObject\TemplateSource;

$compiled = (new TemplateCompiler())->compile(
    TemplateSource::fromString('page', '{% if name %}Hi {{ name|upper }}, {{ date("Y") }}{% endif %}'),
);

assert($compiled->usedTags === ['if']);
assert($compiled->usedFilters === ['upper']);
assert($compiled->usedFunctions === ['date']);
```

To change the tree, extend `AbstractAstTransformer` and give a processor that calls it as
`EngineOptions::$astProcessor`; it runs after the built-in optimizers.

## Ecosystem

Every coupling goes through `kariricode/contract` or a PSR interface (Spec §31, [ADR-009](docs/adr/ADR-009-contract-and-psr-coupling.md)):

| Concern | Interface | How to use it |
|---|---|---|
| Lifecycle events | PSR-14 `EventDispatcherInterface` | `new EngineOptions(events: $dispatcher)` dispatches `TemplateCompilationStarted`, `TemplateCompiled`, `TemplateRenderStarted`, `TemplateRendered` |
| Render telemetry | PSR-3 `LoggerInterface` | `new EngineOptions(logger: $logger)` logs `template.render`: `warning` above `slowRenderThresholdMs` (50 ms unless you change it), `debug` on cache hits, `info` otherwise |
| Source cache | PSR-16 `CacheInterface` | `CachedLoader` ([Caching](#caching)) |
| Extra AST passes | `Contract\Processor\Processor` | `new EngineOptions(astProcessor: $pipeline)`; the result must be a `TemplateNode` (`TM_7043`) |
| Container wiring | `Contract\DI\ServiceProvider` | `TemplateServiceProvider` binds `TemplateEngine`, `Contract\Engine` and `CompileCommand` over the template directories you give it, all of one format; a PSR-3, PSR-14 or PSR-16 entry of another type is refused (`TM_7044`) |
| Error mapping | `Contract\Exception\*` families | see [Errors](#errors) |

Translation, validation of domain objects and the discovery of component classes are composed by the application, with a filter, a function or a component:

```php
// illustrative: $engine, $translator and $urls are your application's
$engine->addFilter('trans', static fn(?string $key): string => $translator->translate((string) $key));
$engine->addFunction('path', static fn(string $route): string => $urls->path($route));
```

A set of filters, functions and globals that belong together implements `Contract\Extension` and is registered with `addExtension()`. They run with the privileges of the application, whoever wrote the template.

## Errors

Every exception implements `TemplateException` (a `Contract\Exception\ExceptionInterface`) and extends the kariricode/exception base of exactly one contract family, so an edge maps it without knowing this package (ADR-011). `$e->errorCode` is its `TmCode` case and `getCode()` the integer:

| Family | Exceptions | Typical HTTP mapping |
|---|---|---|
| `NotFound` | `TemplateNotFoundException` (7001) | 404 |
| `Validation` | `InvalidTemplateNameException` (7002), `UnsupportedFormatException` (7003), `SecurityException` (7030–7034) | 422 |
| `Configuration` | `CompilationException` and its subclasses `SyntaxException` and `TokenizationException` (7010–7019, 7070–7071), `ExtensionException` (7040–7044), `ComponentException` (7050–7052) | 500 |
| `Runtime` | `RenderException` (7020–7023), `CacheException` (7060), `CompiledFileException` (7061) | 500 / 503 |

Each failure has its own named constructor, which states its rule (`SyntaxException::closingParenthesisMissing()`, `ComponentException::requiredPropMissing()`); what a handler reads is in typed properties: `$position`, `$subject`, the kind of token found (`SyntaxException::$found`), the prop or variable and the types (`$prop`, `$variable`, `$expectedType`, `$givenType`), the include depth (`$maxDepth`) and the rule of a custom policy (`SecurityException::$ruleName`) (ADR-012). Messages carry the code, template name and line, but never the rejected value (E-047); the template is the one that holds the fault, also when it is a parent, a partial or a macro library; the rejected identifier is available as `$e->subject`. Compile errors are `Configuration` because templates usually ship with the application; when templates are user input (sandbox), map `CompilationException` to 422 at your edge. The full table is in [CONTRIBUTING.md](CONTRIBUTING.md#error-code-allocation-70007099).

## Conformance

This revision declares KaririCode Specification 4.12.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4120-COMPLIANCE](docs/quality/QD-V4120-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality). The ASVS 5.0 requirements, one by one, with the tests behind them, are in [SECURITY.md](SECURITY.md#asvs-50-requirement-map).

### ARFA 1.3 principles

| Principle | Implementation |
|---|---|
| P1 Immutable State Transformation | Values are immutable; every compiler pass returns a new tree; hooked value objects use the E-040 alternative form (`final class`, readonly backed properties, get-only virtual hooks) |
| P4 Protocol Agnosticism | Ports and adapters: seven output formats, loaders, renderers, CLI and PSR integrations at the edge |
| P5 Continuous Observability | Typed PSR-14 events, PSR-3 telemetry with cache hits, coded exceptions with positions |
| P2, P3 | Not claimed: Level 1 (structural) component — the Spec reserves them for Level 2 runtimes (E-009) |

## Compatibility

The version number covers the types tagged `@api`: within 6.x, a release does not remove or rename one of them, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.12.0 §32.3). Types tagged `@internal` may change in any release; no type is experimental. Message texts, performance, cache formats, the generated PHP and the names and content of the compiled files are not part of the promise.

**Upgrading from 5.x: check your templates.** 6.0.0 refuses some templates that 5.2.0 rendered, because it cannot know what their author meant and the page showed what a template should hide, escaped a value for the wrong place, or could end the PHP process:

- a `t:*` attribute that cannot be applied, and an element with a directive that is not closed, or only inside a comment, a script or a quoted value (`TM_7011`, `TM_7012`, `TM_7013`);
- an element with `t:if` or `t:foreach` that a browser would end at another place, because what stands in it leaves something open or closes what it has not opened, and a tag in it whose name goes on behind template syntax (`TM_7013`, `TM_7011`);
- a block of a child template inside a condition or a loop, when no other block stands around them (`TM_7012`);
- an output in the document of a `srcdoc` attribute, except in its text and in quoted values of plain attributes (`TM_7070`);
- in that document, in a `style` or an event handler, or where a URL may start, an output behind the start of a character reference, as in `&#x{{ code }};`, when the character could change what a browser reads there (`TM_7070`);
- nesting above 256 levels, and a chain of more than 256 operators or filters in one expression (`TM_7014`);
- an output inside a JavaScript string, and an include outside text, where 5.2.0 misread the branches or the markup before it (`TM_7070`, `TM_7071`);
- an output after branches that end at different places of the markup, such as inside a script and outside it, or after a `<` in a text right before another output, when no escaping is safe at each of the places, and conditions or outputs that leave more than 64 of them (`TM_7070`);
- an output, an include, a component or a slot after a `{% set %}` block that leaves a script, a quote or a tag open, or closes the one around it (`TM_7070`, `TM_7071`). Where such an output still compiles, the text after a block that closes a script, a style sheet or a URL can show the value as a JSON literal or with CSS escapes, or leave it out;
- in the sandbox, an import inside a block that the policy does not allow (`TM_7033`);
- every template, while no directory is safe for the compiled files (`TM_7061`).

The PHP API of 5.2.0 is complete in 6.0.0: no class, method or property is gone, and what 5.1.0 deprecated stays until 7.0.0 ([ADR-012](docs/adr/ADR-012-specification-4.8.1-failures-and-a-render-lane.md)). [ADR-014](docs/adr/ADR-014-templates-that-6.0.0-refuses.md) lists each case and what to write instead. [The template check](#checking-templates-before-a-deployment) of 6.0.0 finds them in your templates, except for the last two: they depend on the sandbox policy and on the machine.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`); none of
them is in `require-dev`. Install once the release that
[ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run:

```bash
composer install   # the runtime dependencies and league/commonmark, from composer.lock
kcode init         # the toolchain pinned in devkit.php, into .kcode/
composer check     # style, PHPStan, Psalm, complexity, tests, mutation
composer test      # the test suites
composer mutation  # mutation testing
composer security  # manifest, audit of both locks, secret scan, fail-closed tests
composer sbom      # CycloneDX SBOM, to sbom.cdx.json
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
| [ADR-014](docs/adr/ADR-014-templates-that-6.0.0-refuses.md) | Templates that 5.2.0 rendered and 6.0.0 refuses |
| [QD-V4120-COMPLIANCE](docs/quality/QD-V4120-COMPLIANCE.md) | Quality record of 6.1.0, measured |
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | the gates of Specification 4.8.1, measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | the gates of Specification 4.6.0, measured |
| [QD-V433-COMPLIANCE](docs/quality/QD-V433-COMPLIANCE.md) | the gates of Specification 4.3.3, for 4.0.0 |
| [QD-EXCEPTION-3-COMPATIBILITY](docs/quality/QD-EXCEPTION-3-COMPATIBILITY.md) | Historical: the checks with `kariricode/exception` 2.x and 3.x, before 6.0.0 required 3.x |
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

[MIT](LICENSE) © Walmir Silva / KaririCode Framework
