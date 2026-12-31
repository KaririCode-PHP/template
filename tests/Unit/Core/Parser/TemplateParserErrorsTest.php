<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Parser;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Core\Parser\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every syntax error of the parser: its code, the detail its message gives,
 * the line it points at and the subject it keeps out of the message.
 */
#[CoversClass(TemplateParser::class)]
final class TemplateParserErrorsTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: int, 2: string, 3: int, 4: ?string}> */
    public static function invalidTemplates(): iterable
    {
        yield '{% if %}x{% endif %}' => ['{% if %}x{% endif %}', 7014, 'an expression is required', 1, ''];
        yield '{% if a %}x{% elseif %}y{% endif %}' => ['{% if a %}x{% elseif %}y{% endif %}', 7014, 'an expression is required', 1, ''];
        yield '{% if a %}x{% else %}y{% endfor %}' => ['{% if a %}x{% else %}y{% endfor %}', 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 1, 'endfor'];
        yield '{% for k, v, w in items %}{% endfor %}' => ['{% for k, v, w in items %}{% endfor %}', 7014, 'expected "item in items" or "key, item in items"', 1, 'k, v, w in items'];
        yield '{% for x in %}{% endfor %}' => ['{% for x in %}{% endfor %}', 7014, 'missing loop collection', 1, 'x in'];
        yield '{% for x in items %}{% else %}e{% endif %}' => ['{% for x in items %}{% else %}e{% endif %}', 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 1, 'endif'];
        yield '{% set %}' => ['{% set %}', 7014, 'set expects a variable name', 1, ''];
        yield '{% set 1 = 2 %}' => ['{% set 1 = 2 %}', 7014, 'set expects a variable name', 1, '1 = 2'];
        yield '{% set a = %}' => ['{% set a = %}', 7014, 'an expression is required', 1, ''];
        yield '{% set a b %}' => ['{% set a b %}', 7014, 'expected "=" or end of set tag', 1, 'a b'];
        yield '{% set a %}x{% endif %}' => ['{% set a %}x{% endif %}', 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 1, 'endif'];
        yield '{% block %}' => ['{% block %}', 7014, 'block expects a name', 1, ''];
        yield '{% block 1 %}' => ['{% block 1 %}', 7014, 'block expects a name', 1, '1'];
        yield '{% block a %}x{% endif %}' => ['{% block a %}x{% endif %}', 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 1, 'endif'];
        yield '{% include %}' => ['{% include %}', 7014, 'an expression is required', 1, ''];
        yield '{% include \'a\' ignore %}' => ['{% include \'a\' ignore %}', 7014, 'expected "ignore missing"', 1, '\'a\' ignore'];
        yield '{% include \'a\' with %}' => ['{% include \'a\' with %}', 7014, 'an expression is required', 1, ''];
        yield '{% include \'a\' with only %}' => ['{% include \'a\' with only %}', 7014, 'an expression is required', 1, ''];
        yield '{% macro %}' => ['{% macro %}', 7014, 'macro expects name(parameters)', 1, ''];
        yield '{% macro m %}{% endmacro %}' => ['{% macro m %}{% endmacro %}', 7014, 'macro expects name(parameters)', 1, 'm'];
        yield '{% macro m(1x) %}{% endmacro %}' => ['{% macro m(1x) %}{% endmacro %}', 7014, 'invalid macro parameter', 1, '1x'];
        yield '{% macro m(a) %}x{% endif %}' => ['{% macro m(a) %}x{% endif %}', 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 1, 'endif'];
        yield '{% import \'a\' %}' => ['{% import \'a\' %}', 7014, 'expected import "template" as alias', 1, '\'a\''];
        yield '{% import \'a\' as %}' => ['{% import \'a\' as %}', 7014, 'expected import "template" as alias', 1, '\'a\' as'];
        yield '{% import a as b %}' => ['{% import a as b %}', 7014, 'a string literal is required', 1, 'a'];
        yield '{% from \'a\' %}' => ['{% from \'a\' %}', 7014, 'expected from "template" import names', 1, '\'a\''];
        yield '{% from \'a\' import 1x %}' => ['{% from \'a\' import 1x %}', 7014, 'invalid imported macro name', 1, '1x'];
        yield '{% from a import m %}' => ['{% from a import m %}', 7014, 'a string literal is required', 1, 'a'];
        yield '{% spaceless x %}{% endspaceless %}' => ['{% spaceless x %}{% endspaceless %}', 7014, 'spaceless takes no arguments', 1, 'x'];
        yield '{% spaceless %}x{% endif %}' => ['{% spaceless %}x{% endif %}', 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 1, 'endif'];
        yield '{% slot 1 %}{% endslot %}' => ['{% slot 1 %}{% endslot %}', 7014, 'a string literal is required', 1, '1'];
        yield '{% slot a %}x{% endif %}' => ['{% slot a %}x{% endif %}', 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 1, 'endif'];
        yield '{{ |upper }}' => ['{{ |upper }}', 7014, 'missing expression before filter', 1, '|upper'];
        yield '{{ a|1 }}' => ['{{ a|1 }}', 7014, 'malformed filter chain', 1, 'a|1'];
        yield '{{ a|upper( }}' => ['{{ a|upper( }}', 7014, 'unbalanced parentheses', 1, 'a|upper('];
        yield 'line1⏎{% frobnicate %}' => ["line1\n{% frobnicate %}", 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 2, 'frobnicate'];
        yield 'a⏎⏎{{ }}' => ["a\n\n{{ }}", 7014, 'empty output tag', 3, ''];
        yield '{% if a %}⏎⏎{% endfor %}' => ["{% if a %}\n\n{% endfor %}", 7012, 'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim', 3, 'endfor'];
        yield '{% for x in items %}x' => ['{% for x in items %}x', 7013, '', 1, 'for'];
        yield '<div t:if="">x</div>' => ['<div t:if="">x</div>', 7014, 'an expression is required', 1, ''];
        yield '<div t:foreach="items as">x</div>' => ['<div t:foreach="items as">x</div>', 7014, 'expected "items as item" or "items as key => item"', 1, 'items as'];
        yield '<div t:foreach="items as k =>">x</div>' => ['<div t:foreach="items as k =>">x</div>', 7014, 'expected "items as item" or "items as key => item"', 1, 'items as k =>'];
        yield '<div t:if="a">x' => ['<div t:if="a">x', 7013, '', 1, '<div>'];

        // Tags without a word, or in the wrong place
        yield '{% %}' => ['{% %}', 7012, '', 1, ''];
        yield '{% 1 %}' => ['{% 1 %}', 7012, '', 1, '1'];
        yield '{% if a %}⏎{% = %}' => ["{% if a %}\n{% = %}", 7012, '', 2, '='];
        yield 'a second extends' => ["{% extends 'a' %}\n{% extends 'b' %}", 7012, 'extends must be the first tag, used once', 2, 'extends'];
        yield 'extends after an output' => ["{{ a }}{% extends 'b' %}", 7012, 'extends must be the first tag, used once', 1, 'extends'];
        yield '{% extends %}' => ['{% extends %}', 7014, 'a string literal is required', 1, ''];
        yield '{% extends "a" ~ b %}' => ['{% extends "a" ~ b %}', 7014, 'a string literal is required', 1, '"a" ~ b'];

        // Blocks that never end, named by the tag that opened them
        yield '{% if a %}x{% else %}y' => ["\n{% if a %}x{% else %}y", 7013, '', 2, 'if'];
        yield '{% if a %}x{% elseif b %}y' => ['{% if a %}x{% elseif b %}y', 7013, '', 1, 'if'];
        yield '{% for x in items %}x{% else %}y' => ['{% for x in items %}x{% else %}y', 7013, '', 1, 'for'];
        yield '{% set a %}x' => ["\n\n{% set a %}x", 7013, '', 3, 'set'];
        yield '{% block a %}x' => ['{% block a %}x', 7013, '', 1, 'block'];
        yield '{% macro m() %}x' => ['{% macro m() %}x', 7013, '', 1, 'macro'];
        yield '{% spaceless %}x' => ['{% spaceless %}x', 7013, '', 1, 'spaceless'];
        yield '{% slot a %}x' => ['{% slot a %}x', 7013, '', 1, 'slot'];

        // Headers
        yield '{% slot %}x{% endslot %}' => ['{% slot %}x{% endslot %}', 7014, 'a string literal is required', 1, ''];
        yield '{% for 1 in items %}{% endfor %}' => ['{% for 1 in items %}{% endfor %}', 7014, 'expected "item in items" or "key, item in items"', 1, '1 in items'];
        yield '{% for x items %}{% endfor %}' => ['{% for x items %}{% endfor %}', 7014, 'expected "item in items" or "key, item in items"', 1, 'x items'];
        yield '{% macro m(a %}x{% endmacro %}' => ['{% macro m(a %}x{% endmacro %}', 7014, 'unbalanced parentheses', 1, 'm(a'];
        yield '{% macro m(a,) %}x{% endmacro %}' => ['{% macro m(a,) %}x{% endmacro %}', 7014, 'empty argument', 1, 'a,'];
        yield '{% macro 1(a) %}x{% endmacro %}' => ['{% macro 1(a) %}x{% endmacro %}', 7014, 'macro expects name(parameters)', 1, '1(a)'];
        yield '{% from "a" import b as %}' => ['{% from "a" import b as %}', 7014, 'invalid imported macro name', 1, 'b as'];
        yield '{% from "a" import b as 1 %}' => ['{% from "a" import b as 1 %}', 7014, 'invalid imported macro name', 1, 'b as 1'];
        yield '{% from "a" import b, , c %}' => ['{% from "a" import b, , c %}', 7014, 'empty argument', 1, ' b, , c'];
        yield '{% include "a" ignore missed %}' => ['{% include "a" ignore missed %}', 7014, 'expected "ignore missing"', 1, '"a" ignore missed'];
        yield '{% include "a" ignore "missing" %}' => ['{% include "a" ignore "missing" %}', 7014, 'expected "ignore missing"', 1, '"a" ignore "missing"'];

        // Filter chains
        yield '{{ a| }}' => ['{{ a| }}', 7014, 'malformed filter chain', 1, 'a|'];
        yield '{{ a|upper b }}' => ['{{ a|upper b }}', 7014, 'malformed filter chain', 1, 'a|upper b'];
        yield '{{ a|upper(1)(2) }}' => ['{{ a|upper(1)(2) }}', 7014, 'malformed filter chain', 1, 'a|upper(1)(2)'];
        yield '{{ a?|upper?|lower }}' => ['{{ a?|upper?|lower }}', 7014, 'malformed filter chain', 1, 'a?|upper?|lower'];
        yield '{{ ?|upper }}' => ['{{ ?|upper }}', 7014, 'missing expression before filter', 1, '?|upper'];
        yield '{{ a|join(1,,2) }}' => ['{{ a|join(1,,2) }}', 7014, 'empty argument', 1, '1,,2'];
        yield '{{ a|join:1, }}' => ['{{ a|join:1, }}', 7014, 'empty argument', 1, '1,'];
        yield '{% block a b|1 %}' => ['{% block a b|1 %}', 7014, 'malformed filter chain', 1, 'b|1'];

        // Components and directives
        yield '<x-a>y' => ["\n<x-a>y", 7013, '', 2, '<x-a>'];
        yield '<x-a><x-slot name="s">y' => ["<x-a>\n<x-slot name=\"s\">y", 7013, '', 2, '<x-slot name="s">'];
        yield '<x-a>y</x-b>' => ["<x-a>y\n</x-b>", 7012, '', 2, '</x-b>'];
        yield '</x-a>' => ['</x-a>', 7012, '', 1, '</x-a>'];
        yield '</x-slot>' => ['</x-slot>', 7012, '', 1, '</x-slot>'];
        yield 'a slot outside a component' => ['a<x-slot name="s">y</x-slot>', 7012, '', 1, '<x-slot>'];
        yield 'an element that ends inside a component' => ['<p t:if="a"><x-b></p></x-b>', 7012, '', 1, '</p>'];
        yield '<x-slot name="">' => ['<x-a><x-slot name="">y</x-slot></x-a>', 7014, 'slot requires a name attribute', 1, '<x-slot>'];
        yield '<x-slot name>' => ['<x-a><x-slot name>y</x-slot></x-a>', 7014, 'slot requires a name attribute', 1, '<x-slot>'];
        yield '<x-a b="{% if c %}d{% endif %}"/>' => ['<x-a b="{% if c %}d{% endif %}"/>', 7014, 'use :prop="expression" for dynamic component props', 1, '{% if c %}d{% endif %}'];
        yield '<div t:foreach="as i">' => ['<div t:foreach="as i">x</div>', 7014, 'missing loop collection', 1, 'as i'];
        yield '<div t:foreach="items as 1">' => ['<div t:foreach="items as 1">x</div>', 7014, 'expected "items as item" or "items as key => item"', 1, 'items as 1'];
        yield '<div t:foreach="items as k => v w">' => ['<div t:foreach="items as k => v w">x</div>', 7014, 'expected "items as item" or "items as key => item"', 1, 'items as k => v w'];
        yield '<div t:foreach="items as k => 1">' => ['<div t:foreach="items as k => 1">x</div>', 7014, 'expected "items as item" or "items as key => item"', 1, 'items as k => 1'];
        yield '<div t:foreach="items">' => ['<div t:foreach="items">x</div>', 7014, 'expected "item in items" or "key, item in items"', 1, 'items'];
    }

    #[Test]
    #[DataProvider('invalidTemplates')]
    public function syntaxErrorsNameTheirCauseAndLine(string $source, int $code, string $detail, int $line, ?string $subject): void
    {
        try {
            (new TemplateParser())->parse($source);
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame($code, $e->getCode());
            self::assertStringEndsWith($detail === '' ? "at line {$line}" : "({$detail}) at line {$line}", $e->getMessage());
            self::assertSame($line, $e->position?->line);
            self::assertSame($subject, $e->subject);
        }
    }
}
