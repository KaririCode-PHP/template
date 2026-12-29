<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Parser;

use KaririCode\Template\Core\AST\Node\BlockNode;
use KaririCode\Template\Core\AST\Node\ComponentNode;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\ImportNode;
use KaririCode\Template\Core\AST\Node\IncludeNode;
use KaririCode\Template\Core\AST\Node\MacroNode;
use KaririCode\Template\Core\AST\Node\NullsafeFilterNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Node\SlotNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Core\Parser\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TemplateParser::class)]
final class TemplateParserTest extends TestCase
{
    private function first(string $source): object
    {
        return (new TemplateParser())->parse($source)->body[0];
    }

    #[Test]
    public function extendsIsRecordedAsParent(): void
    {
        self::assertSame('layouts/base', (new TemplateParser())->parse('{% extends "layouts/base" %}')->parent);
    }

    #[Test]
    public function outputWithBothFilterArgumentSyntaxes(): void
    {
        $node = $this->first('{{ title|truncate(20, "…")|upper|replace:"a","b" }}');

        self::assertInstanceOf(VariableNode::class, $node);
        self::assertSame('title', $node->expression);
        self::assertSame(['truncate', 'upper', 'replace'], array_map(static fn($f) => $f->name, $node->filters));
        self::assertSame(['20', '"…"'], $node->filters[0]->arguments);
        self::assertSame(['"a"', '"b"'], $node->filters[2]->arguments);
    }

    #[Test]
    public function pipesInsideParenthesesBelongToTheExpression(): void
    {
        $node = $this->first('{{ (a|upper) ~ b }}');

        self::assertInstanceOf(VariableNode::class, $node);
        self::assertSame([], $node->filters);
    }

    #[Test]
    public function rawOutputDisablesEscaping(): void
    {
        $node = $this->first('{!! html !!}');

        self::assertInstanceOf(VariableNode::class, $node);
        self::assertSame(EscapeStrategy::None, $node->escape);
    }

    #[Test]
    public function nullsafeFilterChain(): void
    {
        self::assertInstanceOf(NullsafeFilterNode::class, $this->first('{{ user.bio?|markdown }}'));
    }

    #[Test]
    public function ifElseifElse(): void
    {
        $node = $this->first('{% if a %}1{% elseif b %}2{% else %}3{% endif %}');

        self::assertInstanceOf(IfNode::class, $node);
        self::assertCount(2, $node->branches);
        self::assertSame('b', $node->branches[1]['condition']);
        self::assertNotNull($node->elseBranch);
    }

    #[Test]
    public function forWithKeyAndElse(): void
    {
        $node = $this->first('{% for k, v in items|keys %}x{% else %}empty{% endfor %}');

        self::assertInstanceOf(ForNode::class, $node);
        self::assertSame(['k', 'v', 'items|keys'], [$node->keyVar, $node->valueVar, $node->collection]);
        self::assertNotNull($node->elseBody);
    }

    #[Test]
    public function setAssignmentAndCapture(): void
    {
        $assign  = $this->first('{% set total = a + b %}');
        $capture = $this->first('{% set html %}<b>x</b>{% endset %}');

        self::assertInstanceOf(SetNode::class, $assign);
        self::assertSame('a + b', $assign->expression);
        self::assertInstanceOf(SetNode::class, $capture);
        self::assertNull($capture->expression);
        self::assertNotNull($capture->body);
    }

    #[Test]
    public function blockLongAndShorthandForms(): void
    {
        self::assertInstanceOf(BlockNode::class, $this->first('{% block title %}T{% endblock %}'));
        $short = $this->first('{% block title page.title|upper %}');
        self::assertInstanceOf(BlockNode::class, $short);
        self::assertInstanceOf(VariableNode::class, $short->body[0]);
    }

    #[Test]
    public function includeOptions(): void
    {
        $node = $this->first('{% include "card" ~ type ignore missing with {a: 1} only %}');

        self::assertInstanceOf(IncludeNode::class, $node);
        self::assertSame('"card" ~ type', $node->template);
        self::assertSame('{a: 1}', $node->with);
        self::assertTrue($node->only);
        self::assertTrue($node->ignoreMissing);
    }

    #[Test]
    public function macroWithDefaults(): void
    {
        $node = $this->first('{% macro input(name, type = "text", attrs = {}) %}x{% endmacro %}');

        self::assertInstanceOf(MacroNode::class, $node);
        self::assertSame(['name' => null, 'type' => '"text"', 'attrs' => '{}'], $node->parameters);
    }

    #[Test]
    public function importForms(): void
    {
        $import = $this->first('{% import "forms" as f %}');
        $from   = $this->first('{% from "forms" import input, label as lbl %}');

        self::assertInstanceOf(ImportNode::class, $import);
        self::assertSame(['forms', 'f'], [$import->template, $import->alias]);
        self::assertInstanceOf(ImportNode::class, $from);
        self::assertSame(['input' => 'input', 'label' => 'lbl'], $from->names);
    }

    /** @return iterable<string, array{0: string}> */
    public static function mergedNodes(): iterable
    {
        yield 'assignment'       => ['{% set a = 1 %}'];
        yield 'capture'          => ['{% set a %}1{% endset %}'];
        yield 'block'            => ['{% block a %}1{% endblock %}'];
        yield 'block in one tag' => ['{% block a 1 %}'];
        yield 'macro'            => ['{% macro a() %}1{% endmacro %}'];
        yield 'import'           => ['{% import "lib" as a %}'];
        yield 'from'             => ['{% from "lib" import a %}'];
    }

    #[Test]
    #[DataProvider('mergedNodes')]
    public function aNodeThatIsMergedIntoOtherTemplatesKnowsItsOwn(string $source): void
    {
        $parser = new TemplateParser();
        $named  = $parser->parse($source, 'shop/page');

        self::assertSame('shop/page', $named->origin);
        self::assertSame('shop/page', $named->body[0]->origin ?? null);
        self::assertNull($parser->parse($source)->body[0]->origin ?? null);
    }

    #[Test]
    public function componentPropsAndSlots(): void
    {
        $node = $this->first('<x-card title="T" :count="n + 1" open>Body<x-slot name="footer">F</x-slot></x-card>');

        self::assertInstanceOf(ComponentNode::class, $node);
        self::assertSame(['title' => 'T', ':count' => 'n + 1', ':open' => 'true'], $node->props);
        self::assertSame(['default', 'footer'], array_keys($node->slots));
    }

    #[Test]
    public function slotPlaceholders(): void
    {
        self::assertInstanceOf(SlotNode::class, $this->first('{{ slot("footer") }}'));
        self::assertInstanceOf(SlotNode::class, $this->first('{% slot footer %}default{% endslot %}'));
    }

    #[Test]
    public function directiveForeachIsNormalised(): void
    {
        $node = $this->first('<li t:foreach="$items as $key => $item" t:class="{on: item.active}" class="row">x</li>');

        self::assertInstanceOf(DirectiveNode::class, $node);
        self::assertSame('$items', $node->directives['foreach']);
        self::assertSame('key', $node->directives['foreach.key']);
        self::assertSame('item', $node->directives['foreach.value']);
        self::assertNotSame([], $node->classAttribute);
    }

    /** @return iterable<string, array{0: string, 1: int}> */
    public static function invalidTemplates(): iterable
    {
        yield 'unknown tag'            => ['{% frobnicate %}', 7012];
        yield 'extends not first'      => ['x{% extends "a" %}', 7012];
        yield 'dynamic extends'        => ['{% extends name %}', 7014];
        yield 'unclosed if'            => ['{% if a %}x', 7013];
        yield 'stray endif'            => ['{% endif %}', 7012];
        yield 'empty output'           => ['{{ }}', 7014];
        yield 'mustache in static prop' => ['<x-a b="{{ c }}"/>', 7014];
        yield 'mismatched component'   => ['<x-a>x</x-b>', 7012];
        yield 'malformed for'          => ['{% for in items %}{% endfor %}', 7014];
        yield 'slot without name'      => ['<x-a><x-slot>x</x-slot></x-a>', 7014];
    }

    #[Test]
    #[DataProvider('invalidTemplates')]
    public function syntaxErrorsCarryTheirCode(string $source, int $code): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionCode($code);

        (new TemplateParser())->parse($source);
    }
}
