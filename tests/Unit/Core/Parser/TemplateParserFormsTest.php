<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Parser;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\BlockNode;
use KaririCode\Template\Core\AST\Node\CommentNode;
use KaririCode\Template\Core\AST\Node\ComponentNode;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\FilterNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\ImportNode;
use KaririCode\Template\Core\AST\Node\IncludeNode;
use KaririCode\Template\Core\AST\Node\MacroNode;
use KaririCode\Template\Core\AST\Node\NullsafeFilterNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Node\SlotNode;
use KaririCode\Template\Core\AST\Node\SpacelessNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Core\Parser\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The tag and output forms the parser accepts, with every option it reads,
 * checked against the nodes it builds.
 */
#[CoversClass(TemplateParser::class)]
final class TemplateParserFormsTest extends TestCase
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function only(string $source, string $class): object
    {
        $body = (new TemplateParser())->parse($source)->body;

        self::assertCount(1, $body, $source);
        self::assertInstanceOf($class, $body[0], $source);

        return $body[0];
    }

    /** @param list<FilterNode> $filters @return list<string> */
    private static function names(array $filters): array
    {
        return array_map(static fn(FilterNode $filter): string => $filter->name, $filters);
    }

    /** @param list<Node> $nodes */
    private static function text(array $nodes): string
    {
        return implode('', array_map(static fn(Node $node): string => $node instanceof TextNode ? $node->content : '?', $nodes));
    }

    #[Test]
    public function includeReadsEveryOptionInAnyOrder(): void
    {
        $all = self::only("{% include 'a' with {x: 1} only ignore missing %}", IncludeNode::class);
        self::assertSame(["'a'", '{x: 1}', true, true], [$all->template, $all->with, $all->only, $all->ignoreMissing]);

        $reordered = self::only("{% include 'a' ignore missing with vars %}", IncludeNode::class);
        self::assertSame(["'a'", 'vars', false, true], [$reordered->template, $reordered->with, $reordered->only, $reordered->ignoreMissing]);

        $only = self::only("{% include 'a' only %}", IncludeNode::class);
        self::assertSame([null, true, false], [$only->with, $only->only, $only->ignoreMissing]);

        foreach (['only with pageVariables ignore missing', 'ignore missing only with pageVariables', 'with pageVariables ignore missing only'] as $options) {
            $any = self::only("{% include 'a' {$options} %}", IncludeNode::class);
            self::assertSame(['pageVariables', true, true], [$any->with, $any->only, $any->ignoreMissing], $options);
        }

        $dynamic = self::only('{% include name %}', IncludeNode::class);
        self::assertSame(['name', null, false, false], [$dynamic->template, $dynamic->with, $dynamic->only, $dynamic->ignoreMissing]);
    }

    #[Test]
    public function setCapturesItsBody(): void
    {
        $set = self::only('{% set a %}x{% endset %}', SetNode::class);

        self::assertSame(['a', null, 'x'], [$set->name, $set->expression, self::text($set->body ?? [])]);
    }

    #[Test]
    public function blockShorthandIsAnEscapedOutput(): void
    {
        $block  = self::only('{% block title page.title|upper %}', BlockNode::class);
        $output = $block->body[0];

        self::assertSame('title', $block->name);
        self::assertInstanceOf(VariableNode::class, $output);
        self::assertSame(['page.title', ['upper'], EscapeStrategy::Html], [$output->expression, self::names($output->filters), $output->escape]);
    }

    #[Test]
    public function macroParametersKeepTheirDefaults(): void
    {
        $macro = self::only('{% macro m(a, b = 2, c="x") %}{% endmacro %}', MacroNode::class);

        self::assertSame(['m', ['a' => null, 'b' => '2', 'c' => '"x"'], []], [$macro->name, $macro->parameters, $macro->body]);
    }

    #[Test]
    public function importAndFromForms(): void
    {
        $import = self::only('{% import "lib" as l %}', ImportNode::class);
        self::assertSame(['lib', 'l', []], [$import->template, $import->alias, $import->names]);

        $from = self::only('{% from "lib" import a, b as c %}', ImportNode::class);
        self::assertSame(['lib', '', ['a' => 'a', 'b' => 'c']], [$from->template, $from->alias, $from->names]);
    }

    #[Test]
    public function spacelessAndSlotTags(): void
    {
        self::assertSame('<p> x </p>', self::text(self::only('{% spaceless %}<p> x </p>{% endspaceless %}', SpacelessNode::class)->body));

        $quoted = self::only('{% slot "header" %}x{% endslot %}', SlotNode::class);
        self::assertSame(['header', 'x'], [$quoted->name, self::text($quoted->defaultBody ?? [])]);

        $bare = self::only('{% slot main.title %}{% endslot %}', SlotNode::class);
        self::assertSame(['main.title', []], [$bare->name, $bare->defaultBody]);

        $placeholder = self::only('{{ slot("a.b:c-d") }}', SlotNode::class);
        self::assertSame(['a.b:c-d', null], [$placeholder->name, $placeholder->defaultBody]);
    }

    #[Test]
    public function filterChainsInBothArgumentSyntaxes(): void
    {
        $colon = self::only('{{ a|replace:"x","y"|upper }}', VariableNode::class);
        self::assertSame(['replace', 'upper'], self::names($colon->filters));
        self::assertSame(['"x"', '"y"'], $colon->filters[0]->arguments);
        self::assertSame([], $colon->filters[1]->arguments);

        $comma = self::only('{{ a|join(", ")|upper }}', VariableNode::class);
        self::assertSame(['", "'], $comma->filters[0]->arguments);

        $grouped = self::only('{{ (a|upper) ~ b|lower }}', VariableNode::class);
        self::assertSame(['(a|upper) ~ b', ['lower']], [$grouped->expression, self::names($grouped->filters)]);

        $nullsafe = self::only('{{ a?|upper|lower }}', NullsafeFilterNode::class);
        self::assertSame(['a', ['upper', 'lower']], [$nullsafe->expression, self::names($nullsafe->filters)]);
    }

    #[Test]
    public function rawOutputAndComments(): void
    {
        $raw = self::only('{!! html !!}', VariableNode::class);
        self::assertSame(['html', [], EscapeStrategy::None], [$raw->expression, $raw->filters, $raw->escape]);

        self::assertSame('c', self::only('{# c #}', CommentNode::class)->content);
    }

    #[Test]
    public function loopsWithAndWithoutKeyAndElse(): void
    {
        $keyed = self::only('{% for k, v in items %}x{% else %}e{% endfor %}', ForNode::class);
        self::assertSame(['v', 'k', 'items', 'x', 'e'], [$keyed->valueVar, $keyed->keyVar, $keyed->collection, self::text($keyed->body), self::text($keyed->elseBody ?? [])]);

        $plain = self::only('{% for v in items %}x{% endfor %}', ForNode::class);
        self::assertSame(['v', null, 'items', null], [$plain->valueVar, $plain->keyVar, $plain->collection, $plain->elseBody]);
    }

    #[Test]
    public function ifChainsKeepEveryBranch(): void
    {
        $if = self::only('{% if a %}1{% elseif b %}2{% elseif c %}3{% else %}4{% endif %}', IfNode::class);

        self::assertSame(['a', 'b', 'c'], array_column($if->branches, 'condition'));
        self::assertSame(['1', '2', '3'], array_map(static fn(array $branch): string => self::text($branch['body']), $if->branches));
        self::assertSame('4', self::text($if->elseBranch ?? []));
    }

    #[Test]
    public function directiveElementsInEveryShape(): void
    {
        $item = self::only('<div t:foreach="items as item">x</div>', DirectiveNode::class);
        self::assertSame(['foreach' => 'items', 'foreach.key' => '', 'foreach.value' => 'item'], $item->directives);

        $keyed = self::only('<div t:foreach="$items as $k => $v">x</div>', DirectiveNode::class);
        self::assertSame(['foreach' => '$items', 'foreach.key' => 'k', 'foreach.value' => 'v'], $keyed->directives);

        $void = self::only('<img t:if="a" src="x">', DirectiveNode::class);
        self::assertSame(['img', [], false, ' src="x"'], [$void->tag, $void->body, $void->selfClosing, self::text($void->attributes)]);

        $selfClosing = self::only('<br t:if="a"/>', DirectiveNode::class);
        self::assertSame([true, []], [$selfClosing->selfClosing, $selfClosing->attributes]);

        $double = self::only('<p t:class="{on: a}" class="base">x</p>', DirectiveNode::class);
        self::assertSame(['base', [], 'x'], [self::text($double->classAttribute), $double->attributes, self::text($double->body)]);

        $single = self::only("<p t:class=\"{on: a}\" class='base two'>x</p>", DirectiveNode::class);
        self::assertSame('base two', self::text($single->classAttribute));
    }

    #[Test]
    public function aCommentAndBlankTextMayComeBeforeExtends(): void
    {
        $template = (new TemplateParser())->parse("{# the page #}\n \n{% extends 'base' %}\n{% block a %}x{% endblock %}");

        self::assertSame('base', $template->parent);
        self::assertSame([CommentNode::class, TextNode::class, BlockNode::class], array_map(static fn(Node $node): string => $node::class, $template->body));
    }

    #[Test]
    public function tagWordsAreReadInAnyCase(): void
    {
        $if = self::only('{% IF a %}1{% ElseIf b %}2{% ELSE %}3{% EndIf %}', IfNode::class);

        self::assertSame(['a', 'b'], array_column($if->branches, 'condition'));
        self::assertSame('3', self::text($if->elseBranch ?? []));
    }

    #[Test]
    public function keywordsInsideBracketsBelongToTheExpression(): void
    {
        $include = self::only('{% include (only ~ "a") with {only: with, ignore: 1} %}', IncludeNode::class);
        self::assertSame(['(only ~ "a")', '{only: with, ignore: 1}', false, false], [$include->template, $include->with, $include->only, $include->ignoreMissing]);

        $loop = self::only('<p t:foreach="rows(as) as k => row">x</p>', DirectiveNode::class);
        self::assertSame(['foreach' => 'rows(as)', 'foreach.key' => 'k', 'foreach.value' => 'row'], $loop->directives);
    }

    #[Test]
    public function aMemberOrAFilterNamedLikeAKeywordBelongsToTheExpression(): void
    {
        $include = self::only('{% include page.only ignore missing with page.with|only only %}', IncludeNode::class);
        self::assertSame(['page.only', 'page.with|only', true, true], [$include->template, $include->with, $include->only, $include->ignoreMissing]);

        $quoted = self::only('{% include "." with "|" only %}', IncludeNode::class);
        self::assertSame(['"."', '"|"', true], [$quoted->template, $quoted->with, $quoted->only]);

        $loop = self::only('<p t:foreach="page.as as item">x</p>', DirectiveNode::class);
        self::assertSame(['foreach' => 'page.as', 'foreach.key' => '', 'foreach.value' => 'item'], $loop->directives);
    }

    #[Test]
    public function aTemplateCanImportItsOwnMacros(): void
    {
        $import = self::only('{% import _self as ui %}', ImportNode::class);

        self::assertSame(['_self', 'ui', []], [$import->template, $import->alias, $import->names]);
    }

    #[Test]
    public function commasAndPipesInsideBracketsStayInOneArgument(): void
    {
        $colon = self::only('{{ a|replace:{"x": "1", "y": (b|upper)}|lower }}', VariableNode::class);
        self::assertSame(['replace', 'lower'], self::names($colon->filters));
        self::assertSame(['{"x": "1", "y": (b|upper)}'], $colon->filters[0]->arguments);

        $parentheses = self::only('{{ a|default([1, 2]|length, "x,y") }}', VariableNode::class);
        self::assertSame(['[1, 2]|length', '"x,y"'], $parentheses->filters[0]->arguments);

        $nothing = self::only('{{ a|upper() }}', VariableNode::class);
        self::assertSame([], $nothing->filters[0]->arguments);
    }

    #[Test]
    public function aBlockShorthandCanSkipItsFiltersOnNull(): void
    {
        $output = self::only('{% block title page.title?|upper %}', BlockNode::class)->body[0];

        self::assertInstanceOf(NullsafeFilterNode::class, $output);
        self::assertSame(['page.title', ['upper']], [$output->expression, self::names($output->filters)]);
    }

    #[Test]
    public function blankContentIsNotTheDefaultSlotOfAComponent(): void
    {
        $card = self::only("<x-card>\n  {# the footer #}\n  <x-slot name=\"footer\">f{{ a }}</x-slot>\n</x-card>", ComponentNode::class);
        self::assertSame(['footer' => 'f?'], array_map(self::text(...), $card->slots));

        $empty = self::only('<x-card></x-card>', ComponentNode::class);
        self::assertSame([], $empty->slots);
    }

    #[Test]
    public function anElementOfADirectiveCanHoldComponentsAndTags(): void
    {
        $item = self::only('<p t:if="a"><x-b>{% if c %}x{% endif %}</x-b></p>', DirectiveNode::class);

        self::assertCount(1, $item->body);
        self::assertInstanceOf(ComponentNode::class, $item->body[0]);
        self::assertInstanceOf(IfNode::class, $item->body[0]->slots['default'][0]);
    }

    #[Test]
    public function componentsWithPropsAndNamedSlots(): void
    {
        $card = self::only('<x-card title="T" :count="n + 1">body<x-slot name="footer">f</x-slot></x-card>', ComponentNode::class);
        self::assertSame(['card', ['title' => 'T', ':count' => 'n + 1']], [$card->componentName, $card->props]);
        self::assertSame(['default' => 'body', 'footer' => 'f'], array_map(self::text(...), $card->slots));

        $alert = self::only('<x-alert/>', ComponentNode::class);
        self::assertSame(['alert', [], []], [$alert->componentName, $alert->props, $alert->slots]);
    }
}
