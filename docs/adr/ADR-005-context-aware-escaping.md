# ADR-005: Context-Aware HTML Escaping

**Status:** Accepted  
**Date:** 2026-03-07  
**Revised:** 2026-09-29 (Deep Review R2 — URL rules, SafeString, UTF-8, tokenizer states)  
**Amended:** 2026-12-07 (event handlers, JavaScript literals, srcdoc, URL start, markup compiled elsewhere)  
**Amended:** 2026-12-28 (a value that starts with `:`; three limits of the URL check; comments, scripts and cut marks read by the HTML standard; values without a JSON form; arrays; every way through the conditions; values without quotes that print nothing; names that an output writes)  
**Amended:** 2026-12-29 (what a `{% set %}` block leaves open; conditions that a loop changes; where a later round of a loop starts a URL)  
**Amended:** 2026-12-30 (what the text after a capture that closes the markup shows; outputs in the document of a `srcdoc`; URLs that an SVG animation writes)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V4.0

---

## Context

`htmlspecialchars()` is correct only in HTML text and quoted attributes. Inside
`<script>`, event handlers, `style` or unquoted attributes it does not prevent XSS
(OWASP XSS Prevention Cheat Sheet, rules #1–#5). Round 2 also found defects in the
original implementation:

- R2-11 — URL context applied `rawurlencode()` to whole URLs, breaking every dynamic link.
- R2-12 — CSS and unquoted-attribute escaping worked on bytes, corrupting UTF-8.
- R2-17 — `nl2br`, `markdown` and `dump` output was escaped twice.
- Unquoted URL attributes (`href={{ u }}`) could be broken out of with a space, and an
  attribute name split across fragments (`href{# c #}="…"`) disabled the URL check.

## Decision

At compile time `EscapeContextDetector` follows the literal template text through a
reduced WHATWG tokenizer; each `{{ }}` is wrapped with the escaper for its position.

```
text ─"<name"─► tag ─name─► attr-name ─"="─► before-value ─"/'─► value ─quote─► tag
  ▲                  └──">"── (script|style? raw-text : text)       └─other─► unquoted
  └──────────── "-->", "--!>" ◄─ comment ◄─ "<!--"
```

| Context | Escaping |
|---|---|
| Text, comment | `htmlspecialchars(ENT_QUOTES)`; `SafeString` passes through |
| Quoted attribute | `htmlspecialchars(ENT_QUOTES \| ENT_HTML5)` |
| Unquoted attribute | `&#x..;` for every code point outside `[A-Za-z0-9,.-_]` |
| `<script>` | `json_encode` with `JSON_HEX_*` flags (a JavaScript literal); a part without a JSON form, such as `NAN`, is `null` (ADR-004) |
| `on*=` | the JavaScript literal, then quoted- or unquoted-attribute escaping |
| `<style>`, `style=` | CSS `\XXXXXX` escape per code point |
| URL at value start (`href`, `src`, `action`, …) | scheme allow-list (`http`, `https`, `mailto`, `tel`, `ftp`, `sms`, relative), then attribute escaping; quoted and unquoted variants |
| `srcdoc=` | text escaping, then unquoted-attribute escaping |

`EscaperService::escapeForContext()` applies the same rules at run time.

Rules:
- **The markup is read as the HTML standard reads it**, because the browser does so too.
  `HtmlTokenizer` follows its states where they decide the place of an output. `<!-->` and
  `<!--->` are whole comments, and `--!>` ends one. `<!`, `<?` and an end tag without a name
  start a comment up to the next `>`. In a script, `<!--` hides one level of `<script>` and
  `</script>` up to `-->`. A vertical tab is no whitespace. The text of `<textarea>`,
  `<title>`, `<iframe>`, `<noscript>` and the like ends at the end tag, whatever comment or
  quote is open before it; until there an output is escaped as in markup, so a script in a
  code sample still gets JavaScript literals. `EscapeContextDetectorTest` checks its table
  against the HTML parser of PHP.
- **A mark may be cut in two.** Template comments, conditions and other statements print
  nothing themselves, so `<{# c #}p` is a tag. The end of a text that may start a mark
  (`<`, `</scr`, `--`, `&#3`, `*`) is read again together with the next text. An output
  between the two ends the mark: what stands before it stays text. In an HTML comment the
  dashes before a `>` may come from the output, so both ways are followed from there: the
  comment ended, and it goes on.
- **An output may write a name.** Right after `<` it writes the name of an element, or the
  start of one: a tag begins there, and its attributes are read as in any other. When the
  output prints a number instead, as in `a <{{ b }}`, no tag begins. The escaping of each
  place in a tag is safe in text too, so that matters only from the next `<` on, which may
  open an element there; from it on both ways are followed. Right after the name of an element
  an output writes attributes, as in `<script{{ attributes }}>`, so the element stays the one
  that the template shows. Between two attributes it writes the name of one, so a `=` after it
  starts a value. When the output prints nothing, the `=` starts a name and the quotes hold no
  value. An escaping for that case would write a reference for every space in the common
  `{{ name }}="{{ value }}"`, so the README asks for a condition around it instead.
- **An array has no text.** It prints nothing, except in a script or an event handler, where it
  is a literal; `escapeForContext()` always did so. PHP prints the word `Array` and reports a
  warning. Joining the items instead could show fields that no template asked for.
- **URL checks apply at the start of the value**, where a scheme can be injected; later
  segments (`/users/{{ id }}`) are plain attribute text (Latte's rule). Literal text the
  URL parser strips (spaces and C0 controls, written plainly or as references) does not
  end the start. Nor do letters, digits, `+`, `-` and `.`, because a value behind them can
  complete a scheme, as in `{{ a }}-{{ b }}` and `data{{ n }}`; a browser reads `page-a:b`
  as a URL of the scheme `page-a`. Nor does an output, which may print nothing: in
  `href="{{ a }}{{ b }}"` both values are checked. What stands before the first `:` of a
  value counts as a scheme when it has only the characters of one (spaces do not count), also
  when it is empty or starts with a digit, `+`, `-` or `.`: the output before it may have
  written `javascript`, or the `ms` of `ms-word:`. So when outputs side by side split a scheme,
  the one with the colon is left out, unless it starts with a scheme of the list: `s` and
  `ftp:` give `sftp:`.
- **Text of a branch counts only when it is written.** Each branch of a condition, the
  body of a loop and its `else`, the default content of a `{% slot %}` and an element with
  `t:if` or `t:foreach` are read from the place where the construct stands, not one after
  the other. Where only the render can tell whether a branch wrote the start of the URL,
  the compiled code remembers it, and the next value is checked while the start is missing.
  It is missing again when the text has left the URL, and after a raw output with a
  character that ends a value or starts one: the next round of a loop may write another URL.
- **An output is safe on every way through the conditions.** Branches that end at different
  places of the markup leave a way from each of them, and `EscapeContextDetector` follows
  them all until they meet again. An output where they are at different places gets an
  escaping that is safe at each: with the scheme check where one place is a URL, for a value
  without quotes where one has none. Of two that are safe, it takes the one for the place
  that the template shows when it is read from top to bottom, as 5.2.0 did. Where none is
  safe, as between a script and an attribute, compilation fails with `TM_7070`; so it does
  when there are more than 64 places, which bounds the time to compile. An include, a
  component or a slot needs text or a comment on every way (`TM_7071`). `EscaperServiceTest`
  compares the table behind this, `EscaperService::isSafeAt()`, with the HTML parser of PHP.
- **A condition that is written twice is one condition.** What `{% if a %}` opens, a later
  `{% if a %}` may close, and `{% if not a %}` stands for the other ways. Two conditions are
  the same when they compile to the same PHP, no variable in them gets a value in between,
  and they call no function, macro or method, because such a call may answer differently the
  next time. A filter has to give the same result for the same value, and a property, a getter and
  the count of an object have to give the same answer during one render. The body of a loop is
  compiled once for all rounds, so a variable that it sets counts as changed from its start.
- **What a capture leaves open counts as open.** The content of a `{% set %}` block is read from
  the place where the block stands. When it leaves the markup at another place, as `<script>` or
  an open quote does, the outputs after the block get an escaping that is safe with the content
  written there and without it. Of two that are safe, they take the one without it. So when the
  block closes a script, a style sheet or a URL and is printed at once, a value in the text after
  it can still get the escaping of the place that the block closed: it reads as a JSON literal or
  as CSS escapes, or is left out when a scheme outside the list seems to start it. Where none is
  safe, compilation fails with `TM_7070`, and an include, a component or a slot fails with
  `TM_7071`. A place where the markup may be anyway, under the same conditions, adds nothing.
  A later block is read with the content of an earlier one before it and without it; that an
  output writes only the earlier one after both is not followed.
- **A value without quotes is never left empty before a space.** After `class=` a browser skips
  the space and takes what follows for the value: the next attribute, whose words then count as
  attributes. An output, a condition, a loop, a block or a partial may write nothing there. So
  the compiled code notes how much was written where such a value starts, and writes `""` when
  nothing was added before the space, or before the end of a loop's body, of a block or of a
  `{% spaceless %}`. Where only some branches expect a value, or a `{% set %}` block may have
  left the markup open, it cannot tell. There, and right after such an end, an output gets an
  escaping that is safe with the value and without it. What the author wrote, as in
  `class= title="x"`, stays as it is.
- **An attribute value is decoded before it is read again.** The HTML parser decodes
  `on*` values before the script engine runs them and `srcdoc` values before they are
  parsed as a document, so a JavaScript literal or escaped text alone would come back
  out: both get attribute escaping on top (the Latte order for `on*`).
- **The document of a `srcdoc` has places of its own.** What the template writes into the value is
  read as a document. The escaping of text is right in its text and in a quoted value of a plain
  attribute, and an output stands there or compilation fails with `TM_7070`. Elsewhere, as in a
  script or a link of that document, the value would need two escapings, one for each reader. A
  template of its own, which the page loads with `src`, gives such a document the right ones.
- **An SVG animation writes attributes.** `<animate>` and `<set>` can write the `href` of the link
  around them, so their `to`, `from` and `by` are checked like a URL, and so is each part of
  `values`, which is a list with `;` between its parts. Numbers, colors, lengths and times
  such as `2s` pass the check: none of them has a colon.
- **A `&` of the template can take the value with it.** A browser decodes an attribute before it
  reads the URL, the document or the code in it. So `&` and a value such as `Tab;javascript:…` are a
  tab, which a URL loses at its start, and then the scheme; in a `srcdoc` or a `style`, `&` and
  `quot` are a quote. There the page gets `&amp;` for a `&` in front of an output, as in
  `href="{{ base }}&{{ query }}"`: a browser reads the same text, and the reference has ended. A `&`
  in front of a condition, a loop, a `{% set %}` or a `{% spaceless %}` block gets it too, and so
  does one at the end of a branch or of the body of a loop, because an output may follow there.
  Behind more of a reference, as in `&#x{{ code }}`, compilation fails with `TM_7070`. Where a URL
  may start only a number and six names count: `&colon;`, `&period;`, `&plus;` and `&fjlig;` give
  characters of a scheme, and a browser leaves out those of `&Tab;` and `&NewLine;`. So
  `{{ base }}&page{{ number }}` compiles, but `{{ base }}&p{{ number }}` and `&f{{ number }}` do
  not: `&p` can become `&plus;`, and `&f` can become `&fjlig;`. In an event handler only a number
  counts, because a value is JSON there. At all other places the character is a part of the value.
- **Values in JavaScript are JSON literals, so they belong in code position.** A
  `JavaScriptScanner` follows `<script>` bodies (unless their `type` names a data block)
  and decoded `on*` values; an escaped output inside a string, template literal or
  regular expression fails compilation with `TM_7070`. Write `let name = {{ name }};`
  or `` `Hi ${ {{ name }} }` ``, never `"{{ name }}"`. Latte documents the same rule
  ("do not put variables in quotes"); this engine enforces it. Whether `/` starts a
  regular expression follows Go's `html/template` heuristic, and a line end closes a
  quoted string or regular expression, so a misread token cannot reach past its line.
- **Markup compiled elsewhere lands in text only.** Runtime includes, components and
  `{% slot %}` write markup that was escaped for HTML text; inside a script, style or
  attribute value that escaping protects nothing, so there they fail compilation with
  `TM_7071`. Static includes are inlined and follow the context. Macro bodies and slot
  bodies are compiled from text and the surrounding markup continues where it was.
- **`MarkupPlace` stays internal.** `AbstractCodeGenerator`, which is `@api`, takes it as an
  optional second argument, because the generators for HTML and XML share it. A generator of
  another package leaves it out (Specification §32.3, *Signatures*).
- **`SafeString`** (returned by `raw`, `e`, `nl2br`, `markdown`, macros, `{% set %}`
  captures) bypasses escaping **only** in text context; attribute, script, style and URL
  contexts still escape it.
- All per-character escaping is **code-point based** (`/u` + `mb_ord`), never byte based.

## Alternatives Considered

| Option | Why rejected |
|---|---|
| Uniform `htmlspecialchars()` (Blade, Twig default strategy) | Unsafe in script, style, event-handler and unquoted contexts. |
| Runtime HTML parsing of output | Costs a parse per render; context is knowable at compile time for literal markup. |
| Refuse branches that end at different places (Go `html/template`) | Refuses templates that 5.2.0 rendered right, such as a quote or an element that the same condition opens and closes. |
| Quotes around every value without them | Changes the output of every such page; `""` appears only where the page was broken. |
| One branch wins, by a fixed order | Whatever the order, the value is escaped for one place and printed at another whenever a different branch was written. |
| `rawurlencode()` for URLs | Breaks valid URLs (R2-11); scheme filtering is what prevents `javascript:`. |

## Consequences

**Positive**
- XSS payloads are neutralised per context; covered by `EscapingTest`, `IncludeAndComponentTest`
  and unit tests for the detector, the scanner and the escaper. The eight payloads the
  2026-12-07 amendment closed ran in Chromium against the previous engine and do not run
  against this one (handler attribute, unquoted handler, script string, template literal,
  `srcdoc`, URL after whitespace, URL after an empty output, runtime include in a script).
- Multilingual text survives every context intact.

**Limits (by design, documented)**
- The detector sees only literal template text; markup emitted by `{!! !!}` is not
  analysed. An output that stands in a tag but in no value gets the escaping of text, so
  each word of it counts as an attribute. Where it writes the name of an attribute, or its
  end, as in `<div {{ attr }}="…">`, the value is escaped as that of a plain attribute: the
  detector cannot know that the name is `href` or `onclick`. The content of an element that
  an output names is escaped as text, which protects nothing in a `<script>` or a `<style>`.
- A CDATA section ends at the first `>`, as HTML reads it. In `<svg>` and `<math>` a browser
  reads one up to `]]>`: write no tags in it there.
- The body of a loop is read once, from the place where the loop starts. When it ends at
  another place, the outputs in it and after it are escaped as if the loop had one round at
  most. Close in the body of a loop what it opens.
- A `{% set %}` block is read where it stands, and an output in it is escaped for that place,
  also when the block is written elsewhere. Where one block opens a tag, a quote or a script
  and another one closes it, the outputs between the two are escaped for the place where the
  blocks stand. Open and close the markup in one block.
- Where a condition chooses between a URL attribute and another one, as in
  `<img {% if lazy %}data-src{% else %}src{% endif %}="{{ url }}">`, both values get the
  scheme check, so a `data:` image is left out of `data-src` too.
- Literal text can complete a scheme that an output wrote: in
  `href="{{ scheme }}:{{ rest }}"` no value holds the colon, so `javascript` passes.
  Refusing the position would break templates that work today, `{{ scheme }}://{{ host }}`
  among them, so that needs a major version.
- An output inside a literal `javascript:` URL gets attribute escaping only. The browser
  decodes character references and percent-encoding before it runs the script, so the value
  can leave a string and run as code. Refusing it needs a major version for the same reason.
- Inside CSS, values are escaped but `url(...)` schemes are not validated.
- Each output in the `values` of an SVG animation counts as the start of a URL, also after literal
  text, so in `values="/a/{{ b }}"` a value such as `c:d` is left out.
- `srcset` is checked only at the start of the value.
- The JavaScript scanner is a lexer, not a parser: a regular expression it reads as a
  division (or the reverse) is misread up to the end of that line. Template literals and
  block comments span lines, and `-->` and `<!--` follow ECMA-262 Annex B only as far as
  the scanner tracks line starts.
- Values in `href="{{ a }}{{ b }}"` are both scheme-checked, so a later value with a
  scheme-like prefix (`item:5`) is dropped even when the first one is not empty.

## ARFA 1.3

| Principle | Application |
|---|---|
| P4 Protocol Agnosticism | Encoding happens at the HTML output edge; the expression language never knows about HTML. |
| P2, P3 | Not claimed — this is a Level 1 (structural) component; the Spec reserves P2/P3 for Level 2 runtimes (E-009). |
| P1 Immutable State | `SafeString` is an immutable marker of already-safe markup. |
| P5 Continuous Observability | Escaping decisions are made at compile time and are visible in the generated PHP. |

## References

- OWASP XSS Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
- Latte — tips ("In JavaScript, do not put variables in quotes"): https://latte.nette.org/en/recipes
- Go `html/template`, `nextJSCtx` (regular expression or division): https://go.googlesource.com/go/+/HEAD/src/html/template/js.go
- WHATWG HTML — `srcdoc`: https://html.spec.whatwg.org/multipage/iframe-embed-object.html#attr-iframe-srcdoc
- WHATWG HTML — tokenization: https://html.spec.whatwg.org/multipage/parsing.html#tokenization
- WHATWG HTML — restrictions of script contents (the escaped states): https://html.spec.whatwg.org/multipage/scripting.html#restrictions-for-contents-of-script-elements
- Latte — context-aware escaping: https://latte.nette.org/en/safety-first#toc-context-aware-escaping
- Twig — escaping strategies: https://twig.symfony.com/doc/3.x/filters/escape.html
