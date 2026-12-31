# ADR-014: Templates That 6.0.0 Refuses

**Status:** Accepted  
**Date:** 2026-12-28  
**Revised:** 2026-12-29 (the version is 6.0.0); 2026-12-30 (a value after a block that closes the markup; the end of an element as a browser finds it; blocks inside a condition; outputs in the document of a `srcdoc`)  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\Template V6  
**Amends:** ADR-006 (which `t:*` attributes are directives, and how one is written)

---

## Context

A template says who sees what. `t:if` hides a part of the page, and the place
of an output decides how its value is escaped. When the engine misreads a
template, the page still looks right to its author, and a visitor receives
what the author wanted to hide, or a value that was escaped for another place.

5.2.0 had such misreadings. An element whose tag it could not read lost its
directives: the attribute went to the page as text, together with the content
that it should hide. Other templates could end the PHP process.

§32.3 of the KaririCode Specification says that within a major version a
release does not narrow what a method accepts. It has no exception for
security. The engine cannot repair these templates, because it cannot know
which of two readings the author meant; it can only go on, or stop.

## Decision

1. **6.0.0 refuses the templates of the table below, although 5.2.0 rendered
   them.** That is an incompatible change, so it comes in a major version, as
   §32.3 asks. The maintainer decided so on 2026-12-29. The changelog and the
   README (section *Compatibility*) name it too.
2. **Nothing else is narrowed.** Syntax that is accepted although it is
   malformed, but hides nothing and escapes nothing wrongly, stays accepted.
   To refuse it needs a decision of its own and the next major version.
3. **A refusal comes at compile time**, with a code, the template and the
   line, so `CompileCommand` finds it before a deployment. Two come when the
   template is rendered: 7033 depends on the sandbox policy, and 7061 on the
   machine.

| Refused | Code | What 5.2.0 did | What to write |
|---|---|---|---|
| `t:if`, `t:foreach` or `t:class` without a value in quotes | 7011 | printed the attribute and showed the element | `t:if="expr"` |
| A directive in a tag that cannot be read: a stray quote or equals sign, a value that never closes, no space before the directive, another tag inside it, an output, a condition or a comment in the name of the element or right behind it, as in `<p{% if a %} class="b"{% endif %} t:if="c">` | 7011 | the same | correct the tag, put a space before the `{`, or put the element inside `{% if %}` |
| Inside an element with a directive, a tag whose name goes on behind template syntax, where it could be a tag of that element or of one that holds only text, as in `<d{# a #}iv>` or `<div{% if a %}class="b"{% endif %}>` | 7011 | did not count the tag | the whole name, and a space before the `{` |
| A directive given twice in one tag | 7012 | used the last one | one directive with both conditions |
| A directive on a closing tag, on a component or on a slot; in a tag whose name stands in another template or block | 7012 | printed the attribute, or gave it to the component as a prop | `{% if %}` around it |
| Any other attribute whose name starts with `t:`, in HTML, e-mail, RSS and Atom, also right after an output that stands behind the name of the element | 7012 | printed it, so `t:fi` hid nothing | the right name; `{% verbatim %}` around an attribute that belongs to another tool or to an XML namespace |
| In a template that extends another one, a block inside a condition, a loop or an element with `t:if` or `t:foreach`, when no other block stands around them | 7012 | put the block into the parent, whatever the condition said | the condition inside the block |
| An element with a directive that is never closed, where a tag of the same name inside it has a quote inside an output, a stray one, or template syntax right behind its name | 7013 | did not count the inner tag and took its closing tag for that of the element | the missing closing tag |
| An element with a directive that is never closed, where 5.2.0 did not read the directive: `T:IF`, an element with a prefix or an unusual name, a tag with quotes inside an output | 7013 | printed the attribute and showed the element | the missing closing tag |
| An element with a directive whose closing tag stands only where a browser reads none: in a comment, a CDATA section, a quoted value, or the text of a `<script>`, a `<style>` or an element like `<textarea>` | 7013 | ended the element there and showed the rest of it | the missing closing tag |
| An element with `t:if` or `t:foreach` that a browser would end at another place than its closing tag, because what stands in it leaves open a tag, a comment, a script, a quoted value or an element of the same name, or closes one that it has not opened; blocks, inlined partials and `{% verbatim %}` parts count too | 7013 | hid or repeated what stood up to the closing tag that it found: a part of the element stayed on the page, or a part of the page went with it | close in the element what it opens, and nothing else; `&lt;` for a `<` in a text |
| Inside an element with a directive, a condition of which one branch opens an element of the same name and another one closes one | 7013, or 7012 when it closes the element itself | counted the tags of all branches | the same tags in each branch, or none |
| Nesting above 256 levels, in an expression or in blocks; in one expression, each operator, bracket and filter counts, so a longer chain is refused too | 7014 | could end the PHP process; a chain of some hundred operators worked | a `{% set %}` for a part of the expression, a macro, a partial, or a value prepared in PHP |
| An output that a branch leaves inside a JavaScript string, or one between quotes in a script whose `type` depends on a condition | 7070 | escaped the value for another place | the output in code position (ADR-005) |
| An output after branches that leave the markup at different places, or after a `<` in a text right before another output, when no escaping is safe at all of them: a script, a style sheet, an event handler or a `srcdoc` on one way through the conditions, and another place on the other (ADR-005) | 7070 | escaped the value for one of the places | the output in each branch, or branches that end at the same place; `&lt;` in the text |
| An output in the document of a `srcdoc` attribute that stands neither in its text nor in a quoted value of a plain attribute: in a script, a style, an event handler, a comment, a value without quotes, or where a URL starts (ADR-005) | 7070 | escaped the value as text | the output in the text of that document; or load the document with `src` |
| An output, or the end of a loop's body, behind more of a character reference than its `&`, as in `&#x{{ code }};`: in a `srcdoc` or a `style` behind any, in an event handler behind `&#`, and where a URL may start behind `&#` or the start of `&Tab;`, `&NewLine;`, `&colon;`, `&period;`, `&plus;` or `&fjlig;`, as in `{{ base }}&p{{ n }}`; an output right behind a `{% set %}` block that stands in such a value and ends in `&` (ADR-005) | 7070 | wrote both as they stood, so the value could choose the character | `&amp;` for the `&` |
| Conditions, or outputs that may name an element, that leave the markup at more than 64 places | 7070 | the same | branches that end at the same place |
| A runtime include, a component or a slot where one way through the conditions is not in text | 7071 | escaped its markup for text | the same |
| An output, a runtime include, a component or a slot after a `{% set %}` block that leaves a script, a quote or a tag open, or closes the one around it, when no escaping is safe both with the content of the block and without it (ADR-005) | 7070, 7071 | read the content where the block stands, although only an output writes it | the opening and the closing mark in one block |
| An output inside a JavaScript string, or an include, a component or a slot outside text, after markup that 5.2.0 misread: an unusual comment or declaration, an escaped script, a mark that a template comment, a condition or an output cuts in two, a tag or an attribute that an output names (ADR-005) | 7070, 7071 | escaped the value for another place | the output in code position; the include in text |
| In the sandbox, `import` and `from` inside a block, a loop or another tag, when the policy does not allow them | 7033 | ran the macros of the imported template | allow the tag, or leave it out |
| Any template, on a machine without a directory that only the user of the process can write | 7061 | needed no directory | configure one (ADR-013) |

One change shows on the page instead of stopping the compilation. When a
`{% set %}` block closes a script, a style sheet or a URL and an output after it
still compiles, the value can read as a JSON literal or as CSS escapes, or be
left out (ADR-005). The remedy is the same: the opening and the closing mark in
one block.

### How a directive is read

- The prefix and the three names are read in any letter case, on any element,
  also on one with a prefix, a dash or a dot in its name.
- The tag is read as an HTML parser reads it. A template delimiter counts as a
  whole, so a quote or `>` inside it ends nothing. No length of a tag is too
  long.
- A directive inside a condition, a loop or a block of its tag applies whatever
  that says. 5.2.0 read it so where spaces stood around it, and printed it
  elsewhere. Write the condition into the directive.
- A directive in template syntax of its tag, that is in a comment, a
  `{% verbatim %}` block or a string of a statement, is off. 5.2.0 applied it
  when spaces stood around it, so an element with such a comment can be shown
  now that was hidden before.
- A tag inside a comment, a script or the value of an attribute is read too,
  as before: the engine often writes markup there.
- The text of a directive outside a tag stays text, and so does the one in a
  quoted value, such as `title="use t:if='a'"`.
- The element ends at its own closing tag. A tag counts only where a browser
  reads one, so a tag with the same name in a comment, a script or a quoted
  value neither ends the element nor opens another. The name of a tag ends
  where template syntax stands behind it, as in
  `<li{% if a %} class="b"{% endif %}>`, and a closing tag may hold attributes,
  as a browser accepts them.
- A render writes one branch of a condition, so the tags in each branch count
  from the depth where the condition starts. After it the element is as deep as
  the branch left it that changed the depth most. When one of two branches opens
  an element and the other does nothing, a closing tag that follows is taken for
  that of the inner element.
- The lexer sees the source of one template. So the code generator checks the
  end again on the merged page, with the tags of blocks, inlined partials and
  `{% verbatim %}` parts. At the closing tag a browser has to read tags as it
  does behind the opening tag, and each element of the same name that started in
  between has to be closed. The same goes for the names of the elements with
  directives around it. What only some branches opened or closed counts as right
  when it can be right. The check runs in HTML, e-mail, RSS and Atom. It does not
  look at elements of other names: in `<span t:if="a"><div></span>` a browser goes
  on in the `<span>`, and no error says so. A tag that ends in `/>` opens nothing
  here, although a browser ignores that `/` in HTML. An element that holds
  `<![CDATA[` in HTML, or a tag such as `<title/>`, is not compared: these mean one
  thing in a drawing and another one in the page around it.
- A tag that ends in `/>` has no content, also right after an output in a value
  without quotes, as in `cx={{ x }}/>`. There a browser takes the `/` for a part
  of the value. The lexer does so too when more closing tags with the name of
  the element follow than the elements around it need, because then it has
  content: `<a t:if="user" href=/u/{{ id }}/>name</a>`. Closing tags cannot tell
  which tag is meant where a template uses one name in both ways; quotes around
  the value can.
- What the lexer does not read as a directive, the code generator refuses when
  it stands where an attribute name starts. It follows the page through
  blocks, inlined partials, parents and every way through the conditions, so it
  finds what no single template shows.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Publish as a 5.x minor | Incompatible with Specification §32.3; rejected |
| Print the page and write a warning to the log | a log entry does not take back what a visitor has seen, and the logger is optional |
| Leave out the attribute that cannot be applied | the content that it should hide is still shown |
| Hide the element instead | a page loses a part without an error; the author looks for the reason in the data |
| Accept `t:if=user`, without quotes | the value would end at the first space, so `t:if=a and b` would mean `a` |
| Refuse the text `t:if="…"` everywhere | pages that explain templates show it as text |

## Consequences

### Positive

- What an author writes as a directive in a tag works or stops the
  compilation. A typing error in its name is found the first time that the
  template is compiled.
- `T:IF`, elements of SVG and XML with a prefix, custom elements, unquoted
  values with `=` and tags with outputs between quotes, which 5.2.0 did not
  read, now take directives.

### Negative

- An upgrade from 5.x to 6.0.0 can stop a page. Compile the templates with 6.0.0
  before it goes to production.
- An attribute `t:…` of another tool or XML namespace needs `{% verbatim %}`.
- A macro, a `{% set %}` block or a partial that is included at runtime is
  compiled without the tag that it is printed into. When it writes only
  attributes, the engine does not see that a directive among them stands in a
  tag, and prints it. When it opens an element that the page closes, the engine
  does not see that either, and an element of the same name around it ends too
  early.

## ARFA 1.3

P1: the lexer turns the source into tokens and changes neither. P5: each
refusal has a code and a position, and `$subject` names the directive.

## References

- KaririCode Specification §32.3 (compatibility promise), §28 #13 (Fail Fast).
- HTML Standard, tag and attribute tokenization:
  https://html.spec.whatwg.org/multipage/parsing.html#tag-open-state
- Semantic Versioning 2.0.0: https://semver.org/spec/v2.0.0.html
- ADR-005 (context-aware escaping), ADR-006 (directives), ADR-013 (compiled
  files); SPEC-001 §4.1 and §6.
