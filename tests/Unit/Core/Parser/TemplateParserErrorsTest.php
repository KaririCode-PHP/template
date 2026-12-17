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
