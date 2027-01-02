# Changelog

All notable changes to this package are documented here. Format based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Tests

- The mutation campaign runs, for each mutant, only the test cases that cover it, and CI divides it over eight machines.
  It took 52 minutes and now takes 7, with the same thresholds (ADR-015). `composer check-code` is `composer check` without it.

## [6.1.0] — 2027-01-02

### Fixed

- CSS escaping preserves decimal numbers and hex colors. Invalid UTF-8 no longer discards surrounding CSS or unquoted attribute text.

### Added

- Countable traversable properties in DPO contexts export their keyed items, applying TemplateVar and cycle handling to object items.
- Optional compile-time sandbox and compiled-directory checks in `CompileCommand`.
- Opt-in markup diagnostics report misplaced directives and unmatched opening tags in statically literal HTML/email partials, macros and captured set blocks; straight-line fragments with opaque interpolations produce qualified warnings.
- Opt-in `--diagnostics` reports ignored legacy tag headers and repeated literal hash keys, including multiple warnings in one source, without changing the accepted grammar or the exit status.
- Independent output syntax diagnostics report multiple malformed output expressions in a single run; ordinary compilation remains fail-fast. Earlier diagnostics survive a later lexical failure, without guessing missing boundaries.

### Changed

- Documented render and stream exceptions in the public contracts.
- Cached the next delimiter and bounded component-prefix detection in the lexer, avoiding repeated suffix scans.

## [6.0.0] — 2026-12-31

This update needs a check of your templates. The PHP API of 5.2.0 is complete: no class, method or property is
gone. In your own code, look at two things under *Changed*: a loader that you wrote, and uses of
`kariricode/exception`.

**Before you update**

1. Run the `CompileCommand` of 6.0.0 over your templates in a test environment. It names each template that
   no longer compiles, with the code and the line of its first error; repeat it until it names none.
2. Search for directives in template comments. They are off now, and no error says so. GNU grep lists the
   files: `grep -rlzP '(?s)\{#(?:(?!#\}).)*t:(if|foreach|class)' templates/`.
3. Rendering writes files now. The default directory, a private one under the system temporary directory, needs
   no setting. Where PHP cannot write there, set `EngineOptions::$compiledDirectory`, or every render stops (7061).

### Security

- **Some templates that 5.2.0 rendered no longer compile**, which is why this is a major version.
  [ADR-014](docs/adr/ADR-014-templates-that-6.0.0-refuses.md) lists every refusal, its reason and
  what to write instead. The `CompileCommand` of 6.0.0 finds them in your templates, except for two: a tag that
  the sandbox policy forbids (7033), and a machine without a directory for the compiled files (7061).
- **A `t:*` directive in a tag is applied or stops the compilation.** Only one that a macro, a `{% set %}`
  block or a partial writes into a tag of another template is still printed. 5.2.0 wrote every directive that
  it did not read to the page as an attribute, and with it the element that `t:if` should hide.
  `T:IF`, elements with a prefix or an unusual name, unquoted values with `=`, and outputs with quotes
  in the same tag now work. One inside a condition of its tag applies whatever the condition says.
  Refused are: a directive without a value in quotes, or in a tag whose quotes do not add up (7011); one
  given twice, one on a component, a slot or a closing tag, and any other attribute that starts with
  `t:`, such as `t:fi` (7012). `{% verbatim %}` prints such an attribute.
- **A directive in a template comment of its tag is off**, and so is one in a `{% verbatim %}` block or in a
  string of a statement. 5.2.0 applied it when spaces stood around it. **Look for such comments before you
  update**: an element that one of them hid is shown now.
- **An element with a directive ends at its own closing tag.** A tag with its name in a comment, a script, a
  style sheet, a `<textarea>` or a quoted value ended it, so the rest of the element was shown although
  `t:if` was false. **Update soon if such an element holds a comment with a closing tag**, as the conditional
  comments of an e-mail often do. An element that has no other closing tag fails to compile now (7013), and
  one with an opening tag in such a place compiles. The content was shown too when the tag ends in `/>` right
  after an output in a value without quotes, as in `<a t:if="user" href=/u/{{ id }}/>name</a>`: the element
  counted as empty. The `/` now belongs to the value there.
- **A tag counts also when a condition or an output stands right behind its name**, as in
  `<li{% if active %} class="on"{% endif %}>`. Inside an element of the same name, 5.2.0 did not count it: it
  ended the outer element at the closing tag of the inner one, and showed the rest although `t:if` was false.
  **Update soon if you write classes this way inside an element with `t:if`.** A tag whose name goes on behind
  the syntax, as in `<d{# c #}iv>`, fails to compile where it could be such a tag (7011).
- **An element with `t:if` or `t:foreach` fails to compile when what stands in it leaves open a tag, a comment, a
  script, a quoted value or another element of its name, or closes one that it has not opened** (7013). A browser
  would end the element at another place. In a text, write `&lt;` for a `<` in front of a letter, because that
  opens a tag. Blocks, inlined partials and `{% verbatim %}` parts count too. 5.2.0 hid or repeated what stood
  up to the closing tag that it found, so a part of the element stayed on the page, or the page lost what
  followed the element. Of a condition in the element one branch counts, not all of them, so
  `{% if a %}<div class="b">{% else %}<div>{% endif %}` opens one element. When one branch opens an element of
  that name and another one closes one, the template fails to compile (7013, or 7012 when that is the element
  itself).
- **A block of a child template fails to compile inside a condition, a loop or an element with `t:if` or
  `t:foreach`** (7012), unless they all stand inside another block. The block goes to its place in the parent, so
  5.2.0 showed it whatever the condition said. **Update soon if a child template has a `{% block %}` inside an
  `{% if %}`.** Write the condition inside the block.
- **An output in the document of a `srcdoc` attribute fails to compile where the escaping of text does not
  protect it** (7070): in a script, a style, an event handler, a comment or a value without quotes, and at the
  start of a URL. 5.2.0 escaped it as text there, so a value could run as code. In the text of that document, and
  in a quoted value of a plain attribute, an output works as before.
- **What an SVG animation writes is checked like a URL**: `to`, `from`, `by` and each part of `values` in
  `<animate>` and `<set>`. These elements can write the `href` of the link around them, and 5.2.0 printed
  `javascript:` there. Numbers, colors, lengths and times such as `2s` stay as they are.
- **A value completes no character reference that could change the scheme of a URL, or write a quote or a tag where
  a browser reads an attribute again.** In `href="{{ base }}&{{ query }}"` with an empty `base`, a value such as
  `Tab;javascript:…` passed the check of the scheme: a browser reads `&Tab;` as a tab, and leaves a tab out there.
  In a `srcdoc` or a `style` a value could write a quote of the document or of the CSS in this way. **Update soon
  if a template has `&` right before an output in a URL that starts with an output, or in a `srcdoc`.** The page
  has `&amp;` for such a `&` now, also in front of a condition or a loop and at the end of their parts; a browser
  reads the same URL and the same text. An output behind more of such a reference, as in `&#x{{ code }};`, fails to
  compile there and in an event handler (7070), and so does `href="{{ base }}&p{{ n }}"`, because `&p` can become
  `&plus;`: write `&amp;` for the `&`.
- **The place of an output is found as a browser finds it.** Where 5.2.0 misread the markup, it escaped
  the outputs after it for another place or left a URL unchecked. **Update soon if a condition writes the
  name of an element whose tag prints a URL or a value in an event handler.** The other cases are a
  template comment inside a mark of HTML, the comments `<!-->` and `<!--->`, comments that end with
  `--!>`, declarations, an HTML comment around a `<script>` tag inside a script, and an open comment or
  quote in the text of a `<textarea>`, a `<title>` or an `<iframe>`. After such markup an output inside a
  JavaScript string, and an include, a component or a slot outside text, now fail to compile (7070, 7071).
- **A value is escaped for its place also where an output writes the name of the element or of the
  attribute.** In `<{{ tag }} …>` and after `{{ name }}=`, 5.2.0 escaped every value as text: a URL was not
  checked, and in a value without quotes each word counted as an attribute. **Update soon if a template prints
  such names.** The attributes of a tag with a printed name are now read as in any other, so the refusals above
  hold there too. The value of an attribute with a printed name is that of a plain attribute. In a text, write
  `&lt;` for a less-than sign right before an output: an output in a `<script>` that follows before the next `>`
  fails to compile (7070).
- **An output after a condition is safe whichever branch was written.** Where the branches end at different
  places of the markup, 5.2.0 escaped the output for one of them. **Update soon if a condition writes a part of
  a tag, such as the start of an attribute's name, or only one end of a comment, before an output.** The output
  now gets an escaping that is safe at each place: a URL is checked there too, and a value may be written with
  more character references. Where none is safe, as inside a script on one way and in text on the other, and
  where conditions leave more than 64 places, the template fails to compile (7070). A condition that opens
  something and the same condition that closes it later count as one, so such pages keep their output. A
  `{% set %}` block that leaves a script, a quote or a tag open, or closes the one around it, is read like a
  condition: an output, an include, a component or a slot after it can fail to compile (7070, 7071). Where an
  output still compiles, the text after a block that closes a script, a style sheet or a URL can show the value as
  a JSON literal or with CSS escapes, or leave it out. Open and close the markup in one block.
- **A value without quotes that prints nothing is written as `""`.** Where `class={{ c }}` printed nothing, a
  browser took the next attribute for the value, and the words in it for attributes. **Update soon if a template
  leaves out the quotes of a value that can be empty and another attribute follows.** The same holds for a
  value that a condition, a loop, a block or a partial leaves out.
- Compiled templates run from PHP files that the engine writes, checks and
  includes, no longer through `eval()` (ADR-013). **Rendering now needs a
  directory that the user of the PHP process owns and can write**:
  `EngineOptions::$compiledDirectory`, new and optional, or else
  `kariricode-template-<user id>` under the system temporary directory. A
  directory that is a link, belongs to another user, is writable by group or
  others, or cannot be written stops the render with the new
  `CompiledFileException` (7061).
- Arithmetic on constants, such as `{{ 2 * 3 }}`, is calculated by a small
  evaluator during compilation, no longer with `eval()`. Results are the same.
  A number with spaces around its point, as in `(1 . 5) * 2`, is no longer
  read as two texts to join: it now gives what it gives without `optimize`.
- Nesting is limited to 256 levels, in an expression and in the blocks, `t:*`
  elements and components around content. Deeper templates, such as an
  expression with 20,000 signs, could end the PHP process; they now fail to
  compile with `SyntaxException` (7014). A chain of more than 256 operators or
  filters in one expression is refused too; split it with `{% set %}`.
- `is number` reads its value once. It used to write it twice into the compiled
  PHP, so about 20 of these tests in one chain exhausted the memory.
- The key that validates a source from `CachedLoader` covers its format too.
  Whoever could write to the PSR-16 pool could turn `html` into `text`, and the
  template lost its escaping. Entries of 5.2.0 are read again from the inner
  loader.
- The sandbox policy sees `import` and `from` wherever they stand. Inside a block,
  a condition, a loop or another tag they were resolved, but
  `CompilationResult::$usedTags` did not name them, so a template in the sandbox
  could call the macros of every template that the loader reaches.
- A URL value inside or after a condition or a loop is checked where it starts the
  URL. The text of the first branch counted as written for the others, so the scheme of
  a value that starts the URL in an `elseif`, in an `else`, or after a branch or loop
  that wrote nothing was not checked. **Update soon if a template prints a URL this
  way.** Each branch is now read from the place where the condition stands, and a
  value after a branch that did write text keeps a colon, as in `/item:5`. Where a
  condition chooses the attribute, as in
  `<img {% if lazy %}data-src{% else %}src{% endif %}="{{ url }}">`, the value is
  checked as a URL, so a `data:` image is left out there too.
- An output that a branch leaves inside a JavaScript string fails to compile
  (`TM_7070`) also when an earlier branch closed the string, and so does one in a
  script whose `type` depends on a condition.
- A value that starts with `:` is left out at the start of a URL attribute, and so is one
  that starts with a digit, `+`, `-` or `.` and has only these, letters and spaces before its
  first `:`, such as `-word:x`. The second of two outputs side by side could complete a scheme
  that the check of the first did not see. **Look for URLs that two outputs write**: in
  `href="{{ host }}{{ port }}"` a port of `:8080` is left out, and in
  `href="{{ base }}{{ id }}"` an id of `1:23`. Print one value, as in `{{ base ~ id }}`. A
  relative URL such as `10:30` needs `./` in front.
- **Letters, digits, `+`, `-` and `.` of the template do not end the start of a URL.** In
  `href="{{ a }}-{{ b }}"` and `src="data{{ n }}"` the value behind them could complete a
  scheme, and 5.2.0 did not check it. **Update soon if a URL in your templates starts in one
  of these two ways.** A value with a colon is left out there now, such as `a:b` in
  `href="page-{{ id }}"`, which a browser reads as a URL of the scheme `page-a`, or `1:2` in
  `href="{{ base }}page{{ n }}"`. Print one value there, as in `{{ base ~ "page" ~ n }}`.
- A hash with an array as computed key, such as `{([1]): 2}`, fails the render with
  `RenderException` (7020). It ended the PHP process with an error that no `catch`
  receives.
- `t:*` directives work in a template that has a tag with thousands of attributes.
  Every directive was ignored, so `t:if` showed what it should hide.
- `composer.lock` moves to league/commonmark 2.12.0, which fixes
  GHSA-5gh6-chcf-gvwv. The `markdown` filter does not load the Embed extension
  that the advisory names; an application that does should update the package.

### Fixed

- **A name made of digits works like any other.** Each of these ended in a `TypeError`: a component prop
  such as `1`, a second render under `CacheStrategy::Smart` of a template that uses one named `404`,
  `CompileCommand` over a `ChainLoader` with such a template, and a method with such a name in the
  sandbox, which now refuses it (7034). `TemplateContext::of()` with a schema, `with()` and `merge()` keep
  a variable whose name is a number under its name; they gave it another number.
- A number such as `08` or `0129` fails to compile (7014). It failed at the first render (7020), and
  `CompileCommand` did not report it. A number that starts with 0 is octal, as in PHP: `010` prints `8`.
- A loop, and a filter such as `join`, gets every item of a generator that gives a key twice, as
  `yield from` often does; the earlier items with that key were lost. In a loop a key may also be an
  object. `first` and `last` work on a generator; they failed the render (7020).
- `DpoContextAdapter::merge()` exports an object that contains itself, as a child that knows its parent
  does; it ran until the memory was used up. Where the object comes back, the template sees `null`.
- `cycle()` counts a negative position from the end, so `-1` is the last value. It printed nothing and
  raised a PHP warning.
- `{% include %}` takes its options in any order. In `only with vars` and `with vars ignore missing` the
  variables were cut off or the tag was refused.
- A member or a filter may have the name of a word of the tag, as in `{% include page.only %}` and
  `t:foreach="page.as as item"`. The tag was refused (7014).
- A literal include works with a partial that imports macros inside a block, a condition or a loop. With
  `optimize`, which is on by default, it failed to compile (7019). Such a partial is now compiled by
  itself, like one whose name is known only at run time.
- A macro that a partial defines inside a block stays in the partial. With `optimize`, a call of it failed
  to compile (7018), or the macro replaced the one of the page with the same name.
- In a JSON template, in a script or an event handler, and in the `json` filter, a value that JSON has no
  form for is `null`: `NAN`, `INF`, a resource, an enum without values. Inside an array or an object only
  that part is `null`. The output was empty, or `INF` for a constant such as `10 ** 400`, so the document or the
  script had a syntax error.
- In an RSS or Atom template, a character that XML does not allow, such as most control characters, becomes
  U+FFFD. One of them in a value made the whole feed unreadable.
- A closing tag may hold what a browser ignores there, as in `</div class="a">` or `</div {# box #}>`. For an
  element with a `t:*` directive it was not found (7013).
- An array where a text is needed is empty: in an output, in a value joined with `~`, on the left of `in`
  and inside the list of `t:class`. The page showed the word `Array`, and PHP reported a warning. Print the
  items with `join` or `json`.
- An error in a parent, a partial or a macro library names that template and its line, in the message and in
  `$position`. Most such errors named the rendered template with the line of the other one. The nodes that
  the compiler merges have a new optional property for it, `$origin`.
- An element with a `t:*` directive keeps the spelling of its name. `<pubDate t:if="…">` was written as
  `<pubdate>`, which no feed reader knows. `DirectiveNode::$tag` has the name as written too.
- `t:class` merges with a `class` attribute that has no quotes or no value. The tag had two of them, and a
  browser reads only the first.
- In a feed, a directive on `<link>`, `<source>` or another element that is void in HTML covers its content
  and its closing tag. Both stayed when `t:if` was false, and `t:foreach` repeated only the opening tag.
  `DirectiveNode` has a new optional property for it, `$void`.
- An error in the attributes of an element with a `t:*` directive names its line in the template. The line was
  counted from the start of the tag, without the lines of the directives.
- `Token::$line` and `$offset` of a text after a `-` mark are those of its first character. They were those of
  the whitespace that the mark removes.
- `m.0.1` reads the item 1 of the item 0. The two numbers were one key, `"0.1"`, so it printed nothing. An
  array that has such a key, as in `prices.1.5`, still gives that value.
- The `-` marks of `{% verbatim -%}`, `{%- endverbatim %}` and `{% endverbatim -%}` remove the whitespace
  next to them, as in every other tag. They had no effect.
- `{% spaceless %}` that starts or ends in a tag keeps the whitespace there. An attribute in it was joined to
  the name, or to the value without quotes, that stands next to it, so its own value was escaped for quotes that
  a browser did not see.
- `SourcePosition::fromOffset()` cuts the excerpt of a long line around the column also when the line has
  accented letters or other multibyte text. The excerpt was cut in the wrong place, or was only `…`.
- `SyntaxException::$found` tells the caller of `render()` or `compile()` which kind of token was found. It
  was always `null` there: only the previous exception had it.

### Added

- `withCompiledDirectory()` on `SyncRenderer`, `StreamRenderer`,
  `SandboxRenderer` and `TemplateRuntime`, for code that builds them itself.
- Nine protected methods of `AbstractCodeGenerator`, by which the generators for HTML and XML follow branches and
  captures: `enterCapture()`, `leaveCapture()`, `enterBuffer()`, `leaveBuffer()`, `allowNothing()`,
  `openAlternatives()`, `enterAlternative()`, `leaveAlternative()` and `closeAlternatives()`. In another generator
  they do nothing. One of your own that already has a method with such a name has to rename it.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- `kariricode/contract` 3.0 is accepted beside 2.x (`^2.11 || ^3.0`). This package uses nothing that 3.0 removed.
- The named constructors that 5.1.0 deprecated stay until 7.0.0. The notes of 5.1.0 named 6.0.0 (ADR-012).
- `TemplateSource::$cacheKey`, and `cacheKey()` of the loaders in this package,
  hash the format and the content, no longer the content alone. **In a loader of
  your own, `cacheKey()` must return `TemplateSource::$cacheKey` of the source
  that `load()` returns.** With the old hash the output stays right, but
  `CachedLoader` never serves an entry and `CacheStrategy::Smart` compiles
  templates with parents or partials on every render.
- The first render of a template in an engine takes up to about twice as long as in 5.2.0, because the
  compiler reads the markup for every branch. Later renders are not slower. Where each request builds its engine, as
  under PHP-FPM, this adds some milliseconds for 15 KB of templates.
- Tests that expect a refusal form the group `fail-closed`, which
  `composer security` runs.
- The package declares KaririCode Specification 4.12.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4120-COMPLIANCE](docs/quality/QD-V4120-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.12.0 §17.2), and says before the first
  production render who must own the directory of the compiled templates.
- SECURITY.md and the README say that a sandboxed template can crash PHP below
  `memory_limit`, so untrusted templates need a process of their own, and name the
  positions in a URL that the engine does not check: a literal colon after an output,
  and an output inside a literal `javascript:` URL.

## [5.2.0] — 2026-12-22

Check the container entries of `Psr\SimpleCache\CacheInterface`,
`Psr\EventDispatcher\EventDispatcherInterface` and `Psr\Log\LoggerInterface`
before you update: one that does not implement its interface was ignored and
now stops the engine from being built.

### Fixed

- `TemplateServiceProvider` refuses a container entry under PSR-3's, PSR-14's or
  PSR-16's interface that does not implement it, with
  `ExtensionException::integrationOfAnotherType()` (7044). It used to build the
  engine without the integration, so a cache, a logger or a dispatcher the
  application had bound was silently unused. An absent entry stays optional, and
  one that the given `EngineOptions` replace is not read.

### Changed

- `composer.lock` moves to league/commonmark 2.11.1, which fixes
  GHSA-3jp3-hwvj-8g9p. The `markdown` filter loads neither of the extensions
  the advisory names (Table and Table of Contents), so it was not exposed;
  an application that loads them should update the package.

## [5.1.1] — 2026-12-19

### Changed

- SECURITY.md says how to report a vulnerability and which versions are
  supported. The code is that of 5.1.0.

## [5.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-012). Nothing a 5.0
caller uses is removed; codes, families and messages stay.

### Added

- One named constructor per rule (§8.4, E-073). `SyntaxException`:
  `tagUnexpected()`, `extendsNotFirst()`, `tagUnknown()`,
  `expressionInvalid()`, one for each rule of the grammar from
  `expressionEmpty()` to `parenthesesUnbalanced()` (26),
  `tokenUnexpected()`, `openingParenthesisMissing()`,
  `closingParenthesisMissing()`, `closingBracketMissing()`,
  `closingBraceMissing()` and `colonMissing()`. `CompilationException`:
  `importNeedsCompiler()`, `importNeedsLoader()`, `importedMacroMissing()`,
  `outputInJavaScriptString()`, `outputInTemplateLiteral()`,
  `outputInRegularExpression()`, `includeOutsideText()`,
  `componentOutsideText()` and `slotOutsideText()`. `ComponentException`:
  `requiredPropMissing()` and `propOfAnotherType()`. `RenderException`:
  `requiredVariableMissing()` and `variableOfAnotherType()`.
  `SecurityException`: `customRuleBroken()`, for the rules of a custom
  policy.
- Typed failure data, `public private(set)`: `SyntaxException::$found`
  (the kind of token found), `ComponentException::$prop`, `$expectedType`,
  `$givenType`, `RenderException::$variable`, `$expectedType`, `$givenType`,
  `$maxDepth`, `SecurityException::$ruleName`.
- The lane `template-render` and `composer perf-cachegrind` (§13.4, E-078,
  E-094): an order list that extends a layout, loops, escapes in text and
  attributes and calls a filter and a macro, 100 renders per pass, every
  page read; 118,765,900 instructions with OPcache and 107,473,187 with JIT
  per pass on PHP 8.4.28.
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite;
  `RuleConstructorsTest` checks each rule's code, message, line and data.

### Changed

- Every call site throws the constructor of its rule. The generator
  chooses the output and markup rules with a `match` over the closed sets
  `JavaScriptScanner::enclosure()`, `EscapeContextDetector::javaScriptEnclosure()`
  and `placeMarkup()` now declare in their docblocks.
- Each named constructor builds its exception (E-074); the shared parts are
  the queries `at()` and `position()`.
- Prop, variable and rule names are quoted through `kariricode/exception`'s
  `quote()`.
- Two inline overrides that changed nothing go; the fourteen others name
  the analyser limitation beside them (E-077).
- `AbstractCodeGenerator::collectMacros()` appends the macros of nested
  blocks instead of copying the list for each block (KC-PERF-007).
- The test with a `test` prefix takes the name of the behaviour it checks
  (§19.8, E-091).
- The PER-CS rule set takes its canonical name, `@PER-CS3x0`.
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by
  SHA-256; `composer.json` declares Specification 4.8.1.

### Deprecated

- The named constructors that take a text, removed in 6.0.0:
  `SyntaxException::unexpectedTag()` and `invalidExpression()`;
  `CompilationException::importFailed()`, `unsafeOutputPosition()` and
  `markupOutsideText()`; `ComponentException::invalidProps()`;
  `RenderException::contextValidationFailed()`;
  `SecurityException::policyViolation()` (custom policies use
  `customRuleBroken()`).
- `CompilationException::located()`, which built the exception for every
  rule, removed in 6.0.0, and the constructor of `CompilationException`,
  private in 6.0.0, when `SyntaxException` and `TokenizationException` stop
  extending it.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Template\AST\` | `KaririCode\Template\Core\AST\` |
  | `KaririCode\Template\Compiler\` | `KaririCode\Template\Core\Compiler\` |
  | `KaririCode\Template\Component\` | `KaririCode\Template\Core\Component\` |
  | `KaririCode\Template\Console\` | `KaririCode\Template\Core\Console\` |
  | `KaririCode\Template\Context\` | `KaririCode\Template\Core\Context\` |
  | `KaririCode\Template\Expression\` | `KaririCode\Template\Core\Expression\` |
  | `KaririCode\Template\Extension\` | `KaririCode\Template\Core\Extension\` |
  | `KaririCode\Template\Lexer\` | `KaririCode\Template\Core\Lexer\` |
  | `KaririCode\Template\Loader\` | `KaririCode\Template\Core\Loader\` |
  | `KaririCode\Template\Parser\` | `KaririCode\Template\Core\Parser\` |
  | `KaririCode\Template\Renderer\` | `KaririCode\Template\Core\Renderer\` |
  | `KaririCode\Template\Security\` | `KaririCode\Template\Core\Security\` |

- The tests mirror the new folders.
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 206 calls.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.11.
- **Breaking for implementations:** a class that implements an interface
  of the package keeps the parameter names the interface declares. The
  package calls `Component::render()` and `Renderer::stream()` with named
  arguments (§30), and PHP binds a named argument by the name the
  implementation gives.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.0.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.

## [4.0.0] — 2026-11-27

Deep Review Round 2: first execution on a real runtime (PHP 8.4.23). The previous
V4.0 snapshot could not compile or render any template; see
`docs/quality/DEEP-REVIEW-R2.md` for the full finding list.

### Escaping review (2026-12-07)

Writing the ASVS 5.0 map in `SECURITY.md` showed eight ways a value could run as script.
Each payload ran in Chromium against the previous engine and does not run against this
one (ADR-005, amended).

**Security**

- `on*` attributes: the JavaScript literal is also escaped for the attribute, quoted or unquoted. The parser decodes the attribute before the script engine reads it, so a value with a space could add attributes, such as a second event handler.
- An output inside a JavaScript or JSON string, template literal or regular expression fails compilation with `TM_7070`. The JSON literal's quotes closed the author's string, and `${` ran inside template literals. `<script>` bodies whose `type` names a data block are not checked.
- `srcdoc` values are escaped as text and then for the attribute; the iframe parsed the decoded value as a document.
- URL attributes: literal whitespace (plain or as references) and earlier outputs no longer end the value start, so `href=" {{ u }}"` and `href="{{ a }}{{ u }}"` keep the scheme check.
- Runtime includes, components and `{% slot %}` inside a script, style or attribute value fail compilation with `TM_7071`, because their markup is escaped for text. Static includes are inlined and follow the context; a macro or slot body no longer resets the context of the markup around it.
- `EscaperService::escapeForContext()` applies the compiled rules: the URL scheme check, the JavaScript literal plus attribute escaping for `on*`, `SafeString` in text.

**Breaking**

- Templates with `"{{ v }}"` in a script or event handler, or with a runtime include, component or slot in a script, style or attribute value, no longer compile.
- `HtmlContext` has `EventHandlerUnquoted` and `SrcDoc`; `TmCode` has `UnsafeOutputPosition` (7070) and `MarkupOutsideText` (7071), range 7070–7079.
- `AbstractCodeGenerator::emitOutput()` takes the output's line; `isolateMarkup()` is split into `enterIsolatedMarkup()` and `leaveIsolatedMarkup()`, and `placeMarkup()` is new.

**Added**

- `Security\JavaScriptScanner`, which tells strings, template literals, comments and regular expressions apart (the `/` heuristic of Go's `html/template`), and tests for it, the new contexts and both compile errors.

### Exceptions on kariricode/exception and the ecosystem toolchain (2026-11-27)

**Breaking**

- Each exception extends the kariricode/exception base of its family; `TemplateException` is an interface, so `catch` and `instanceof` work as before, and `$subject` is readonly (ADR-011).
- `$e->errorCode` is a `TmCode` case (`getCode()` keeps the integer); messages keep the `[TM_70xx]` prefix.
- The SPL parent follows the family: Configuration and Validation exceptions are `\LogicException`s, no longer `\RuntimeException`s.
- `CompilationResult::create()` is removed; build the result with the constructor.
- The AST node classes are `readonly` classes.

**Added**

- `Exception\TmCode`, checked against CODE-BLOCKS.md of kariricode/exception; `kariricode/exception` ^2.0.2 is a runtime dependency.
- Complexity gate (`tools/complexity.php`, one accepted breach), cognitive-complexity rule, mutation testing (Infection), secret scan with self-test, audit of the toolchain lock (ADR-010).
- Tests for every built-in filter and function on its edges, the compiler (dependencies, cycles, imports, formats), the lexer and parser errors, the expression language, the escaping contexts and strategies, and the engine's cache and streaming.

**Fixed**

- `CacheStrategy::Smart` serves a fresh render when a partial that was inlined at compile time changes. The partial's content hash was recorded on a copy and lost, so the stale compiled template stayed in the cache.

**Changed**

- KaririCode Devkit installs PHPUnit, PHPStan, Psalm, PHP-CS-Fixer and Infection from `devkit.php`; `require-dev` keeps `league/commonmark` only. `kariricode/contract` resolves from Packagist and `composer.lock` is committed; the `dev/` fixture is gone.
- The lexer, parser, expression compiler, code generator, context adapter, compile command and core extension keep every method within the §13 budgets; behaviour is unchanged.
- CI runs the gates on PHP 8.4 and the suites on PHP 8.5 with the lowest dependencies.

### Migration to Spec V4.3.3 and kariricode/contract 2.11.0 (2026-10-04)

**Breaking**

- `TemplateEngine` takes `EngineOptions` (mode, cache, optimize, security policy, PSR-14 dispatcher, PSR-3 logger, contract `Processor`).
- Formats are `FormatType` cases in `render()`, loaders, `TemplateSource`, `CompilationResult` and `RenderResult`.
- Properties replace zero-argument getters: `Extension::$name/$filters/$functions/$globals`, `Component::$definition`, `$engine->compiler/loader/extensions/components`, `CachedLoader::$inner`, `CompilationException::$position`.
- Exceptions implement one `KaririCode\Contract\Exception` family; `TemplateException` is abstract; new `UnsupportedFormatException` (7003); new codes 7023 (`includeUnavailable`) and 7043 (`invalidAstProcessor`).
- Messages no longer contain rejected values (E-047); read `$subject`.
- Typed PSR-14 events replace `TemplateLifecycleEvent`.
- Removed: the duck-typed bridges (events, logging, pipeline, validator, i18n, class discovery, property inspector), the built-in `trans` and `pluralize` filters, `#[TemplateComponent]`, `#[TemplateExtension]`, `ClearCacheCommand`, `CachedLoader::flush()` and `forgetGlob()` (ADR-009).

**Added**

- Requires `kariricode/contract` ^2.11 and the PSR-3/14/16 interfaces; `TemplateServiceProvider` implements `DI\ServiceProvider`; `TemplateCatalog` contract; `MemberAccess`.
- Conformance suite (27 rules), PHPStan max, Psalm level 1, PER-CS, CI with SHA-pinned actions, CycloneDX SBOM, `SECURITY.md`, `QD-V433-COMPLIANCE.md`, ADR-009.
- C1–C5 docblocks on every type, with compiling examples.

**Withdrawn**

- The ERRATUM-E002 proposal: Spec V4.3.3 E-040 already resolves hooks on readonly properties.

### Breaking (front-end rewrite)

- `kariricode/parser` is no longer required; the template front-end is self-contained (ADR-008).
- Expressions are a closed language: raw PHP inside `{{ }}` is a syntax error (`TM_7014`).
- `~` binds looser than `+`/`-` (`"n=" ~ 1 + 1` is `n=2`).
- Exception codes are integers (`getCode()` returns 7001–7060); messages keep the `[TM_70xx]` prefix.
- Unknown tags, filters, functions and formats are errors (`TM_7012`, `TM_7017`, `TM_7018`, `TM_7003`).
- Coded exceptions raised while rendering (components, includes) propagate unwrapped; only foreign throwables become `TM_7020`.
- `EmailCodeGenerator` removed (`email` uses the HTML generator); RSS/Atom use the new `XmlCodeGenerator`.
- The `dd()` template function was removed.
- `NodeKind` is a pure enum (its backed values were never an external contract, Spec §5 / E-003).

### Added

- Template lexer and recursive-descent parser; expression compiler with tests, ranges, hashes, named arguments.
- `loop` variable, `{% set %}` captures, `{% spaceless %}`, `{% verbatim %}`, `{{- -}}` whitespace control.
- Macros with defaults and named arguments; `import`, `from … import`, `_self` imports.
- Template-backed components (`addComponentTemplate`), slots with defaults, dynamic `:props`.
- `t:if`, `t:foreach` (with keys), `t:class` merged with the static `class` attribute.
- `SafeString`, the `UrlUnquoted` escaping context, `FormatType` validation (`TM_7003`).
- `CacheStrategy::Smart` validates dependency hashes of parents, imports and inlined partials.
- PHPUnit suite, PHPStan level 8 config, `tools/qd-audit.php`, CONTRIBUTING, LICENSE.
- `tools/arfa-e002-scan.php` and a proposed erratum for Spec V4.0 E-002 (hooks on readonly types).

### Changed

- Docblock citations point only to verified Spec V4.0 sections; ARFA principles limited to Level 1 (P1, P4, P5).
- LICENSE copyright holder: GrowthCode.

### Fixed

- 17 runtime defects (R2-01 … R2-17) and 21 further findings (R2-18 … R2-38) listed in the review report.
