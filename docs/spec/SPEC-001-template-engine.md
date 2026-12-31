# SPEC-001: KaririCode\Template V4.0 Technical Specification

**Status:** Accepted  
**Version:** 4.0 (revised 2026-11-27: kariricode/exception bases, gates through KaririCode Devkit; 2026-12-07: escaping review, codes 7070–7071; 2026-12-17: one named constructor per rule, Specification 4.8.1, ADR-012; 2026-12-28: compiled templates run from files, ADR-013, nesting limit, cache key over the format, a URL value after a branch that wrote nothing, directives applied or refused, ADR-014, an element with a directive that ends at its own closing tag, markup read by the rules of the HTML standard and on every way through the conditions, `""` for an empty value without quotes; 2026-12-30: Specification 4.12.0, the end of an element with a directive as a browser finds it, blocks inside a condition refused, places in the document of a `srcdoc`)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Conformance:** ARFA 1.3 Level 1 (structural) · KaririCode Specification 4.12.0 · OWASP ASVS 5.0 target level 2

---

## 1. Scope

A template engine for PHP 8.4+ that compiles templates to PHP closures executed in an
isolated scope. It covers a template grammar with inheritance, macros, includes,
components and directives; a closed expression language; context-aware HTML escaping;
seven output formats; a sandbox for user-authored templates; and typed integration with
the ecosystem through `kariricode/contract` and PSR-3/14/16 (Spec V4.3.3 §31).

Out of scope: a compiled-template cache shared by processes, incremental streaming, dynamic
`extends`, CSS inlining for e-mail, CPU/memory bounds for sandboxed rendering.

## 2. Architecture

```
Contract/        Engine · Loader · TemplateCatalog · Compiler · Renderer · Component · Extension · SecurityPolicy
Core/            TemplateEngine (facade, include resolver, compiled cache) · EngineOptions
Loader/          FileLoader · ArrayLoader · ChainLoader · CachedLoader (PSR-16)
Lexer/ Parser/   TemplateLexer · TemplateParser (tokens → AST)
Expression/      ExpressionLexer · ExpressionCompiler (closed language → PHP)
AST/             Node + 17 node types · AbstractAstVisitor · AbstractAstTransformer
Compiler/        TemplateCompiler · 4 optimizers · 4 code generators · AssignedVariables · MarkupPlace
Renderer/        TemplateRuntime · CompiledFiles · CompiledDirectory · Sync · Stream · Sandbox · MemberAccess
                 TraversedItems
Security/        EscapeContextDetector · HtmlReading · HtmlTokenizer · OpenElements · JavaScriptScanner · EscaperService
                 JsonLiteral · ValueText · DefaultSecurityPolicy
Integration/     LifecycleEvents (PSR-14) · RenderLog (PSR-3)
Event/           TemplateCompilationStarted · TemplateCompiled · TemplateRenderStarted · TemplateRendered
Component/ Context/ Extension/ ValueObject/ Enum/ Exception/ Attribute/ Console/ Provider/
```

## 3. Compilation Pipeline

| # | Stage | Input → Output | Failure codes |
|---|---|---|---|
| 1 | `TemplateLexer` | source → template tokens | 7010, 7011, 7012, 7013 |
| 2 | `TemplateParser` | tokens → `TemplateNode` | 7012, 7013, 7014 |
| 3 | Inheritance merge | child + parents → one tree | 7001, 7014, 7015, 7016 |
| 4 | Import resolution | imports → namespaced `MacroNode`s | 7014, 7016, 7019 |
| 5 | `StaticIncludeOptimizer` | literal same-format includes → inlined bodies (depth ≤ 8); a partial with a parent, an import, or a macro at its top is left to run time, and a macro in a block of another one stays in it | 7014 |
| 6 | `ConstantFoldingOptimizer` | numeric literals → text | — |
| 7 | `DeadCodeOptimizer` | comments, constant branches removed | — |
| 8 | `WhitespaceOptimizer` (html, email) | inter-line indentation → `\n` (never inside `<pre>`/`<textarea>`) | — |
| 9 | optional `Contract\Processor\Processor` | user AST pass; must return a `TemplateNode` | 7043 |
| 10 | Code generator | AST → PHP source + metadata | 7003, 7012, 7014, 7017, 7018, 7070, 7071 |

`CompilationResult` carries `compiledCode`, `sourceHash`, `format` (`FormatType`),
`dependencies`, `dependencyHashes`, `usedTags`, `usedFilters`, `usedFunctions`,
`usedMethods`, `templateName` and `compiledAt`.

### 3.1 Optional compile diagnostics

`CompileCommand --diagnostics` reports independent output syntax errors in addition
to legacy header and markup warnings. It uses the existing output parser and the
expression compiler without resolving extensions or context-dependent inheritance
and macro calls. It is an advisory pass; it never executes generated code, changes
the accepted grammar, or substitutes for the ordinary fail-fast compilation. If
the template lexer cannot produce its complete token stream, the advisory pass
inspects the tokens emitted before the first lexical failure. The ordinary
compiler reports that failure; no tokens are inferred beyond it. The command's error count remains the number of failed
templates (plus any failed directory check). Markup diagnostics distinguish definite
literal boundaries from potential boundaries in straight-line fragments that contain
opaque output expressions. Control flow and runtime include content remain unknown.

## 4. Template Language

### 4.1 Delimiters and tags

| Syntax | Meaning |
|---|---|
| `{{ expr [\| filter…] }}` / `{!! expr !!}` | escaped / raw output |
| `{{ expr ?\| filter }}` | filter chain skipped when `expr` is null |
| `{% tag %}` / `{# … #}` | statement / comment |
| `{{-`, `-}}`, `{%-`, `-%}` | trim adjacent whitespace; first newline after `%}`/`#}` is dropped |
| `{% verbatim %}…{% endverbatim %}` | raw passthrough |

Tags: `extends` (first, literal), `block` (long and shorthand), `if/elseif/else`,
`for k, v in x … else`, `set` (assignment and capture), `include … [ignore missing] [with h] [only]`,
`macro name(p, q = default)`, `import "t" as a`, `from "t" import m [as n]`, `spaceless`,
`slot name`. Components: `<x-name attr="s" :prop="expr">…<x-slot name="n">…</x-slot></x-name>`.
`spaceless` leaves out the whitespace between `>` and `<` and at its ends, except at an end that
stands in a tag, outside quotes.
Directives on any element: `t:if`, `t:foreach` (`items as v`, `items as k => v`), `t:class`, in any
letter case, each at most once and with its value in quotes. The tag is read as an HTML parser reads
it, with every template delimiter as a unit. An attribute whose name starts with `t:` is applied or
refused (7011, 7012), never printed; `verbatim` prints it (ADR-014). An element ends at its own
closing tag: one in a comment, a CDATA section, a quoted value or the text of an element such as
`<script>` does not count, and without another the element is unclosed (7013). With `t:if` or
`t:foreach` that has to be the place where a browser ends it (7013; ADR-014 has the rule and its limits); a tag in it whose name goes on
behind template syntax is refused where it could matter (7011). An element that is
void in HTML, such as `<link>`, has content when its closing tag is the next tag with its name. A
tag that ends in `/>` has none; right after an output in a value without quotes the `/` belongs to
the value when more closing tags with the name follow than the elements around need. A directive
inside a condition of its tag applies whatever the condition says; one in a comment, a `verbatim`
block or a string of template syntax does nothing.
A block of a template that extends another one stands in no condition, loop or element with `t:if` or
`t:foreach`, unless another block is around them (7012).

### 4.2 Expression precedence (low → high)

| Level | Operators |
|---|---|
| 0 | ternary `? :`, `?:` |
| 10 | `or`, `\|\|` |
| 15 | `and`, `&&` |
| 20 | `== != === !== < > <= >=`, `in`, `not in` |
| 25 | `..` |
| 27 | `~` |
| 30 | `+ -` |
| 60 | `* / // %` |
| 100 | `is`, `is not` (tests) |
| 200 | `**` (right-assoc.) |
| 300 | `??` (right-assoc.) |
| unary | `not`/`!` (50), `-`/`+` (500) |
| postfix | `.name`, `.method()`, `[expr]`, `\|filter(args)` |

`m.0.1` reads the item 1 of the item 0 of `m`, or its key `"0.1"` where it has one.

Literals: numbers as in PHP, so `010` is octal and `08` a syntax error, strings (`'` or `"`, with
`\n \t \r \\ \" \'`), `true`, `false`, `null`/`none`, lists `[a, b]`, hashes `{k: v, "k": v, (expr): v, k}`.
`$name` is an alias of `name`.
Tests: `defined`, `null`, `none`, `empty`, `even`, `odd`, `iterable`, `string`, `number`,
`divisible by(n)`, `same as(x)`. Any other character is a syntax error (`TM_7014`).

Nesting is limited by one constant, `NestingLimit::LEVELS` = 256, before anything recurses over
the template. An expression has at most 256 levels: each operator, bracket and filter is one level
above what it applies to, the operators of one chain included, and a comma inside brackets starts
again; members count nothing, but for a pair of numbers such as `.0.1`, which is one level. Content
stands inside at most 256 blocks, `t:*` elements and components; the tree is measured again after
inheritance, inlining and AST processors. More of either is a syntax error (`TM_7014`). Elements
without a directive are text and have no limit.

### 4.3 Runtime contract

Compiled code runs from a PHP file, never from a string (ADR-013). `CompiledFiles` writes it to
`EngineOptions::$compiledDirectory`, or to `kariricode-template-<user id>` under the system
temporary directory, compares the file with the compiled code and includes it once for each
compilation. A directory that is a link, belongs to another user, is writable by group or
others, or cannot be created or written stops the render (7061).

Compiled code runs in a closure whose only variables are `$__ctx` (context over globals),
`$__globals`, `$__filters`, `$__fns`, `$__components`, `$__includer`, `$__access`.
`$__access` resolves arrays, `ArrayAccess`, properties, and — outside the sandbox —
Twig-style getters (`name()`, `getName()`, `isName()`, `hasName()`). Loops save and restore
`$__ctx`; macros start from `$__globals`; `only` includes start from `$__globals`. A loop reads an
iterator to its end before its first item, and gives every item with its own key, also a key that is
repeated or that no array can hold (`TraversedItems`). An array has no text (`ValueText`): it is empty in
an output, except where that is a JSON literal, in `~` and in a list of `t:class`, and `in` finds it in no
text.

## 5. Type Taxonomy (Spec V4.3.3 §5, §11)

| Kind | Types | Rule |
|---|---|---|
| Value objects | `TemplateName`, `CompilationResult`, `SourcePosition`, `SafeString`, `Token`, AST nodes, events | `final readonly class` |
| Hooked value objects | `TemplateSource` (`cacheKey`), `RenderResult` (`mimeType`) | E-040 alternative form: `final class`, every backed property `readonly`, get-only virtual hooks — checked by conformance rule F15 |
| Services | engine, compiler, renderers, registries, loaders | `final class`, constructor injection |
| Extension points | `AbstractAstVisitor`, `AbstractAstTransformer`, `AbstractCodeGenerator` | `abstract`, depth ≤ 2 |

PHP 8.4 rejects any hook on a readonly property, and Spec V4.3.3 E-040 resolves this; the
proposal this package had drafted for the same problem was withdrawn as redundant.

## 6. Error Codes and Families (Spec V4.3.3 §8.4)

`getCode()` returns the integer and `$errorCode` its `TmCode` case; messages start with
`[TM_%04d]` and carry the template name and line, never the rejected value (E-047), which is
kept in `$subject`. `$position` and the message name the template that holds the fault, also when it
is a parent, a partial or a macro library (ADR-007); the message names the compiled template after it.
Every class extends the kariricode/exception base of exactly one
`KaririCode\Contract\Exception` family; `TemplateException` is the interface every exception
implements, extending `ExceptionInterface` (ADR-011). The block 7000–7099 and the prefix TM come
from CODE-BLOCKS.md of kariricode/exception.

| Code | Named constructors | Family |
|---|---|---|
| 7001 | `TemplateNotFoundException::forName()` | NotFound |
| 7002 | `InvalidTemplateNameException::forName()` | Validation |
| 7003 | `UnsupportedFormatException::forFormat()` | Validation |
| 7010 | `TokenizationException::unclosedDelimiter()` | Configuration |
| 7011 | `TokenizationException::malformedTag()`, `directiveTagMalformed()`, `directiveWithoutQuotes()`, `nameInterrupted()` | Configuration |
| 7012 | `SyntaxException::tagUnexpected()`, `extendsNotFirst()`, `tagUnknown()`, `directiveUnknown()`, `directiveRepeated()`, `directiveMisplaced()`, `blockConditional()` | Configuration |
| 7013 | `SyntaxException::unclosedBlock()`, `branchesOpposed()`, `closingTagMisplaced()` | Configuration |
| 7014 | `SyntaxException::expressionInvalid()`, `tokenUnexpected()`, `openingParenthesisMissing()`, `closingParenthesisMissing()`, `closingBracketMissing()`, `closingBraceMissing()`, `colonMissing()` and one for each rule of the grammar, from `expressionEmpty()` to `parenthesesUnbalanced()`; `expressionTooDeep()` and `nestingTooDeep()` for the nesting limit | Configuration |
| 7015 | `CompilationException::inheritanceRequiresLoader()` | Configuration |
| 7016 | `CompilationException::circularInheritance()` | Configuration |
| 7017 | `SyntaxException::unknownFilter()` | Configuration |
| 7018 | `SyntaxException::unknownFunction()` | Configuration |
| 7019 | `CompilationException::importNeedsCompiler()`, `importNeedsLoader()`, `importedMacroMissing()` | Configuration |
| 7020 | `RenderException::executionFailed()` | Runtime |
| 7021 | `RenderException::requiredVariableMissing()`, `variableOfAnotherType()` | Runtime |
| 7022 | `RenderException::includeDepthExceeded()` | Runtime |
| 7023 | `RenderException::includeUnavailable()` | Runtime |
| 7030 | `SecurityException::customRuleBroken()` | Validation |
| 7031 | `SecurityException::disallowedFunction()` | Validation |
| 7032 | `SecurityException::disallowedFilter()` | Validation |
| 7033 | `SecurityException::disallowedTag()` | Validation |
| 7034 | `SecurityException::disallowedMethod()` | Validation |
| 7040 | `ExtensionException::alreadyRegistered()` | Configuration |
| 7041 | `ExtensionException::filterNotFound()` | Configuration |
| 7042 | `ExtensionException::functionNotFound()` | Configuration |
| 7043 | `ExtensionException::invalidAstProcessor()` | Configuration |
| 7044 | `ExtensionException::integrationOfAnotherType()` | Configuration |
| 7050 | `ComponentException::notFound()` | Configuration |
| 7051 | `ComponentException::requiredPropMissing()`, `propOfAnotherType()` | Configuration |
| 7052 | `ComponentException::alreadyRegistered()` | Configuration |
| 7060 | `CacheException::writeFailed()` | Runtime |
| 7061 | `CompiledFileException::directoryUnavailable()`, `directoryLinked()`, `directoryOfAnotherUser()`, `directoryWritableByOthers()`, `fileNotWritten()` | Runtime |
| 7070 | `CompilationException::outputInJavaScriptString()`, `outputInTemplateLiteral()`, `outputInRegularExpression()`, `outputInSrcDoc()`, `outputInReference()`, `outputInSeveralPlaces()`, `markupInTooManyPlaces()` | Configuration |
| 7071 | `CompilationException::includeOutsideText()`, `componentOutsideText()`, `slotOutsideText()` | Configuration |

The named constructors that took a text in 5.0 (`SyntaxException::unexpectedTag()` and
`invalidExpression()`, `CompilationException::importFailed()`, `unsafeOutputPosition()` and
`markupOutsideText()`, `RenderException::contextValidationFailed()`,
`ComponentException::invalidProps()` and `SecurityException::policyViolation()`) keep their
codes, deprecated until 7.0.0 (ADR-012).

Ranges: 7001–7009 loading & configuration, 7010–7019 compilation, 7020–7029 rendering,
7030–7039 security, 7040–7049 extensions, 7050–7059 components, 7060–7069 cache and compiled files, 7070–7079
output escaping (compile-time refusals of positions no escaper makes safe, ADR-005). Coded
exceptions raised while rendering propagate unchanged; foreign throwables become 7020 with
the original as `previous`. A context that violates its schema (7021) is `Runtime`: the
context comes from application code, so the failure is a defect, not client input.

## 7. Enum Classification (Spec V4.3.3 §10, E-003)

| Enum | Kind | Purpose |
|---|---|---|
| `FormatType` | backed (`string`) | values arrive from loaders and configuration — an external contract |
| `TmCode` | backed (`int`) | the error codes: kariricode/exception's `ErrorCode` extends `BackedEnum` (ADR-011) |
| `NodeKind`, `CacheStrategy`, `RenderMode`, `EscapeStrategy`, `HtmlContext`, `TokenType`, `MemberAccess` | pure | internal choices; values never leave the process |

## 8. Security Model

1. **Closed language.** Generated PHP is built only from validated names, `var_export`ed literals and a fixed operator table (ADR-008).
2. **Context-aware escaping** at compile time (ADR-005), for the place that the tokenizer of the HTML standard finds on every way through the conditions, including URL scheme allow-listing; an attribute value without quotes that prints nothing before a space is written as `""`; outputs inside the JavaScript strings, template literals and regular expressions of scripts and event handlers, outputs in the document of a `srcdoc` outside its text and its quoted plain values, outputs behind an unfinished character reference in such a document, a `style` or an event handler, or where a URL may start, when it could change what a browser reads there, outputs at places that no one escaping fits (7070), and runtime markup outside HTML text (7071) fail compilation.
3. **Sandbox.** `SecurityPolicy::enforce()` checks tags, filters, functions and method calls against compilation metadata before execution; `MemberAccess` restricts property and method access at runtime; no include resolver is wired.
4. **Names.** `TemplateName` rejects traversal, absolute paths and illegal characters (7002).
5. **Compiled files.** The engine runs only files that it wrote, in a directory that no other user can change (§4.3, 7061).
6. **Limits.** Include depth 64; inheritance depth 16; static inlining depth 8; nesting 256 levels (§4.2). CPU and memory are not bounded by the engine (see `SECURITY.md`).

## 9. Positioning (measured against primary documentation)

| Capability | This package | Twig 3 | Latte 3 | Blade |
|---|---|---|---|---|
| Context-aware escaping | yes (compile-time) | no (one strategy per scope) | yes | no |
| PHP in templates | not possible | not possible | not possible | allowed |
| Sandbox | allow-list policy | allow-list policy | policy | no |
| Components with typed props | yes | via Symfony UX TwigComponent | no | yes |
| Multiple output formats with per-format escaping | 7 | by strategy | content types | HTML |
| Compiled cache shared by processes | **no** | yes | yes | yes |
| Runtime inheritance / dynamic `extends` | **no** | yes | yes | yes |

Sources: twig.symfony.com/doc/3.x, latte.nette.org/en, laravel.com/docs/blade.

## 10. ARFA 1.3 Principle Mapping

| Principle | Where |
|---|---|
| P1 Immutable State Transformation | value objects (§5); every compiler pass returns a new tree; contexts re-validated on derivation |
| P4 Protocol Agnosticism | ports and adapters: formats (ADR-004), loaders, renderers, CLI, PSR integrations |
| P5 Continuous Observability | codes and positions (§6); typed PSR-14 events; PSR-3 telemetry with cache hits |
| P2, P3 | not claimed — Level 1 component; the Spec reserves them for Level 2 runtimes (E-009) |

## 11. Ecosystem Integration (Spec V4.3.3 §31, ADR-009)

| Concern | Interface | Implementation |
|---|---|---|
| Lifecycle events | PSR-14 `EventDispatcherInterface` | `LifecycleEvents`, four typed events |
| Telemetry | PSR-3 `LoggerInterface` | `RenderLog` |
| Source cache | PSR-16 `CacheInterface` | `CachedLoader` |
| AST passes | `Contract\Processor\Processor` | `TemplateCompiler` (via `EngineOptions::$astProcessor`) |
| Error families | `Contract\Exception\*` | every exception class |
| Container | `Contract\DI\ServiceProvider` | `TemplateServiceProvider` |

No sibling KaririCode component is required. Translation, domain validation and class
discovery are composed by the application (`addFilter()`, `ContextSchema`, `addComponent()`).

## 12. Quality Gates (Spec V4.3.3 §29)

| Gate | Command |
|---|---|
| Unit, integration and conformance tests | `composer test` |
| Conformance (27 rules of `tests/Conformance/Rules.php`, the registry check) | `composer test-conformance` |
| Static analysis, level max, cognitive complexity ≤ 15 | `composer phpstan` |
| Psalm, error level 1 | `composer psalm` |
| PER Coding Style | `composer cs-check` |
| Complexity: cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 | `composer complexity` |
| Mutation testing, MSI ≥ 80 | `composer mutation` |
| Security: manifest, audit of both locks, secret scan, fail-closed tests | `composer security` |
| SBOM (CycloneDX 1.5) | `composer sbom` |

The tools come from `devkit.php` through KaririCode Devkit (ADR-010).

## 13. File Inventory

| Directory | Files | Types |
|---|---:|---|
| `Attribute/` | 1 | TemplateVar |
| `Contract/` | 8 | Compiler, Component, Engine, Extension, Loader, Renderer, SecurityPolicy, TemplateCatalog |
| `Core/` | 2 | EngineOptions, TemplateEngine |
| `Core/AST/` | 1 | Node |
| `Core/AST/Node/` | 17 | BlockNode, CommentNode, ComponentNode, DirectiveNode, FilterNode, ForNode, IfNode, ImportNode, IncludeNode, MacroNode, NullsafeFilterNode, SetNode, SlotNode, SpacelessNode, TemplateNode, TextNode, VariableNode |
| `Core/AST/Visitor/` | 2 | AbstractAstTransformer, AbstractAstVisitor |
| `Core/Compiler/` | 1 | TemplateCompiler |
| `Core/Compiler/CodeGenerator/` | 7 | AbstractCodeGenerator, AssignedVariables, HtmlCodeGenerator, JsonCodeGenerator, MarkupPlace, TextCodeGenerator, XmlCodeGenerator |
| `Core/Compiler/Optimizer/` | 5 | ConstantFoldingOptimizer, DeadCodeOptimizer, NumericExpression, StaticIncludeOptimizer, WhitespaceOptimizer |
| `Core/Component/` | 3 | ComponentDefinition, ComponentRegistry, TemplateBackedComponent |
| `Core/Console/` | 1 | CompileCommand |
| `Core/Context/` | 3 | ContextSchema, DpoContextAdapter, TemplateContext |
| `Core/Expression/` | 3 | ExpressionCompiler, ExpressionLexer, NestingLimit |
| `Core/Extension/` | 2 | CoreExtension, ExtensionRegistry |
| `Core/Lexer/` | 12 | Delimiter, DirectiveReader, ElementTags, RawText, SourceText, Tag, TagAttribute, TagOutline, TagReader, TemplateLexer, Token, TokenType |
| `Core/Loader/` | 4 | ArrayLoader, CachedLoader, ChainLoader, FileLoader |
| `Core/Parser/` | 1 | TemplateParser |
| `Core/Renderer/` | 8 | CompiledDirectory, CompiledFiles, MemberAccess, SandboxRenderer, StreamRenderer, SyncRenderer, TemplateRuntime, TraversedItems |
| `Core/Security/` | 9 | DefaultSecurityPolicy, EscapeContextDetector, EscaperService, HtmlReading, HtmlTokenizer, JavaScriptScanner, JsonLiteral, OpenElements, ValueText |
| `Enum/` | 6 | CacheStrategy, EscapeStrategy, FormatType, HtmlContext, NodeKind, RenderMode |
| `Event/` | 4 | TemplateCompilationStarted, TemplateCompiled, TemplateRenderStarted, TemplateRendered |
| `Exception/` | 14 | CacheException, CompilationException, CompiledFileException, ComponentException, ExtensionException, InvalidTemplateNameException, RenderException, SecurityException, SyntaxException, TemplateException, TemplateNotFoundException, TmCode, TokenizationException, UnsupportedFormatException |
| `Integration/` | 2 | LifecycleEvents, RenderLog |
| `Provider/` | 1 | TemplateServiceProvider |
| `ValueObject/` | 6 | CompilationResult, RenderResult, SafeString, SourcePosition, TemplateName, TemplateSource |

Total: **123 source files**. Generated from the source tree on 2026-12-30.

## 14. Metrics

| Metric | Value |
|---|---:|
| Source files | 101 |
| Source lines (physical / logical, excl. comments) | 10,896 / 6,011 |
| Test files / lines | 28 / 4,924 |
| Tests: unit / integration / conformance | 657 / 153 / 30 (840 tests, 1,730 assertions) — OK |
| Conformance rules (Spec V4.3.3) | 27/27, and the CODE-BLOCKS.md registry check |
| PHPStan level max, cognitive complexity ≤ 15 | No errors |
| Psalm error level 1 | No errors found (99.8159% types inferred) |
| PER-CS | 0 of 134 files to fix |
| Complexity budgets (§13) | 491 methods within budget; 1 accepted breach |
| Mutation score (MSI / covered MSI, gate 80) | 86.93 % / 86.93 % (3,909 mutants, 93.58 % of the lines covered) |
| Built-in filters / functions | 41 / 8 |
| AST node types | 17 |
| Output formats | 7 |
| Exception classes / codes | 11, the `TemplateException` interface and `TmCode` / 32 |
| Runtime dependencies | kariricode/contract, kariricode/exception, psr/event-dispatcher, psr/log, psr/simple-cache |
| ADRs / SPECs | 11 / 1 |

Measured before 5.0.0, on PHP 8.4.28 with KaririCode Devkit 1.2.2 (2026-11-27). Section 13 lists the files of this version, and [QD-V4120-COMPLIANCE](../quality/QD-V4120-COMPLIANCE.md) has the results of its gates.
