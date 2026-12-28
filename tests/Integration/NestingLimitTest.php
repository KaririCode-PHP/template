<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\Compiler\CodeGenerator\AbstractCodeGenerator;
use KaririCode\Template\Core\Component\ComponentDefinition;
use KaririCode\Template\Core\Component\TemplateBackedComponent;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Expression\ExpressionCompiler;
use KaririCode\Template\Core\Expression\NestingLimit;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Parser\TemplateParser;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\RenderMode;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TmCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/** Hostile nesting ends in a coded refusal, never in a stack that runs out; what the limit accepts also runs. */
#[CoversClass(NestingLimit::class)]
#[CoversClass(ExpressionCompiler::class)]
#[CoversClass(TemplateParser::class)]
#[CoversClass(AbstractAstTransformer::class)]
#[CoversClass(AbstractCodeGenerator::class)]
final class NestingLimitTest extends EngineTestCase
{
    private const int LIMIT = 256;

    /** Far beyond the depth at which PHP itself gives up. */
    private const int HOSTILE = 6_000;

    private const array CONTEXT = ['n' => 1, 'zero' => 0, 'ones' => [0, 1], 'one' => [1]];

    /**
     * PHP compiles a call of a class that is already loaded to other opcodes. A page rendered first gives the parser and the
     * compiler the same form in every test, also when a test runs alone, and a branch report counts each of their branches once.
     */
    public static function setUpBeforeClass(): void
    {
        (new TemplateEngine(new ArrayLoader(['page' => '{{ n }}'])))->render('page', self::CONTEXT);
    }

    /** @return iterable<string, array{string, string, string, string}> what opens one level, the innermost part, what closes it, the output at the limit */
    public static function expressionForms(): iterable
    {
        yield 'signs'              => ['- ', 'n', '', '1'];
        yield 'plus signs'         => ['+ ', 'n', '', '1'];
        yield 'constant signs'     => ['- ', '1', '', '1'];
        yield 'not'                => ['not ', 'n', '', '1'];
        yield 'not, upper case'    => ['NOT ', 'n', '', '1'];
        yield 'exclamation marks'  => ['! ', 'n', '', '1'];
        yield 'parentheses'        => ['(', 'n', ')', '1'];
        yield 'conditionals'       => ['zero ? 2 : ', 'n', '', '1'];
        yield 'nested conditions'  => ['n ? ', 'n', ' : 2', '1'];
        yield 'short conditionals' => ['zero ?: ', 'n', '', '1'];
        yield 'function arguments' => ['max(0, ', 'n', ')', '1'];
        yield 'indexes'            => ['ones[', '0', ']', '0'];
        yield 'filters'            => ['', 'n', '|trim', '1'];
        yield 'sums'               => ['', 'n', ' + 0', '1'];
        yield 'constant sums'      => ['', '1', ' + 0', '1'];
        yield 'texts joined'       => ['', 'n', ' ~ ""', '1'];
        yield 'powers'             => ['', 'n', ' ** 1', '1'];
        yield 'defaults'           => ['', 'missing', ' ?? n', '1'];
        yield 'floor divisions'    => ['', 'n', ' // 1', '1'];
        yield 'and'                => ['', 'n', ' and n', '1'];
        yield 'or'                 => ['', 'n', ' or n', '1'];
        yield 'in'                 => ['', 'n', ' in ones', '1'];
        yield 'tests'              => ['', 'n', ' is empty', '1'];
        yield 'negated tests'      => ['', 'n', ' is not empty', '1'];
        yield 'not in'             => ['', 'n', ' not in ones', ''];
        yield 'numeric tests'      => ['', 'n', ' is number', ''];
    }

    #[Test]
    #[DataProvider('expressionForms')]
    public function anExpressionAtTheLimitRendersWithAndWithoutTheOptimizer(string $open, string $core, string $close, string $output): void
    {
        $source = self::expression($open, $core, $close, self::LIMIT);

        foreach ([true, false] as $optimize) {
            self::assertSame($output, $this->engine(['main' => $source], options: new EngineOptions(optimize: $optimize))->render('main', self::CONTEXT)->output);
        }
    }

    /** @return iterable<string, array{string, string, string, int}> */
    public static function expressionsBeyondTheLimit(): iterable
    {
        foreach (self::expressionForms() as $name => [$open, $core, $close]) {
            yield "{$name}, one level too many" => [$open, $core, $close, self::LIMIT + 1];
        }

        yield 'the signs that ended PHP'        => ['- ', '1', '', 20_000];
        yield 'conditionals, hostile'           => ['zero ? 2 : ', 'n', '', self::HOSTILE];
        yield 'sums, hostile'                   => ['', 'n', ' + 0', self::HOSTILE];
        yield 'filters, hostile'                => ['', 'n', '|trim', self::HOSTILE];
        yield 'lists, hostile'                  => ['[', '1', ']', self::HOSTILE];
        yield 'hashes, hostile'                 => ['{a: ', '1', '}', self::HOSTILE];
        yield 'hash keys, hostile'              => ['{(', '1', '): 1}', self::HOSTILE];
        yield 'filter arguments, hostile'       => ['n|default(', '1', ')', self::HOSTILE];
        yield 'method arguments, hostile'       => ['n.of(', '1', ')', self::HOSTILE];
        yield 'filters with arguments, hostile' => ['', 'n', '|default: 1, 2', self::HOSTILE];
        yield 'nullsafe filters'                => ['', 'n ?|trim', '|trim', self::LIMIT];
        yield 'never closed, hostile'           => ['(', '1', '', self::HOSTILE];
        yield 'signs in groups, hostile'        => ['-(', '1', ')', self::HOSTILE];
        yield 'long chains in groups'           => ['(', '1', str_repeat(' + 1', 20) . ')', 20];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('expressionsBeyondTheLimit')]
    public function aDeeperExpressionIsRefusedWithAndWithoutTheOptimizer(string $open, string $core, string $close, int $levels): void
    {
        $source = self::expression($open, $core, $close, $levels);

        foreach ([true, false] as $optimize) {
            $exception = $this->refusal(['main' => "\n" . $source], new EngineOptions(optimize: $optimize, mode: RenderMode::Sandbox));

            self::assertSame(TmCode::InvalidExpression, $exception->errorCode);
            self::assertSame('[TM_7014] Invalid expression (more than 256 levels of operators, brackets and filters) at line 2 in "main"', $exception->getMessage());
            self::assertSame(2, $exception->position?->line);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function placesOfAnExpression(): iterable
    {
        yield 'output'            => ['{{ DEEP }}'];
        yield 'raw output'        => ['{!! DEEP !!}'];
        yield 'filter argument'   => ['{{ n|default(DEEP) }}'];
        yield 'nullsafe argument' => ['{{ n ?| default(DEEP) }}'];
        yield 'if'                => ['{% if DEEP %}{% endif %}'];
        yield 'elseif'            => ['{% if zero %}{% elseif DEEP %}{% endif %}'];
        yield 'for'               => ['{% for i in DEEP %}{% endfor %}'];
        yield 'set'               => ['{% set a = DEEP %}'];
        yield 'block shorthand'   => ['{% block a DEEP %}'];
        yield 'include'           => ['{% include DEEP %}'];
        yield 'include with'      => ['{% include "a" with DEEP %}'];
        yield 'macro default'     => ['{% macro m(a = DEEP) %}{% endmacro %}'];
        yield 't:if'              => ['<p t:if="DEEP"></p>'];
        yield 't:foreach'         => ['<p t:foreach="DEEP as i"></p>'];
        yield 't:class'           => ['<p t:class="DEEP"></p>'];
        yield 'component prop'    => ['<x-box :a="DEEP"/>'];
        yield 'attribute'         => ['<p t:if="n" title="{{ DEEP }}"></p>'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('placesOfAnExpression')]
    public function theLimitHoldsWhereverAnExpressionStands(string $source): void
    {
        $deep = str_repeat('(', self::LIMIT + 1) . '1' . str_repeat(')', self::LIMIT + 1);

        self::assertSame(TmCode::InvalidExpression, $this->refusal(['main' => str_replace('DEEP', $deep, $source)])->errorCode);
    }

    #[Test]
    public function aLongExpressionThatDoesNotNestIsAccepted(): void
    {
        $list   = implode(', ', array_fill(0, 2_000, 'n ~ (n + 1)'));
        $access = 'deep' . str_repeat('.a["b"]', 500);

        self::assertSame('2000', $this->render('{{ [' . $list . ']|length }}', self::CONTEXT));
        self::assertSame('2000', $this->render('{% set all = [' . $list . '] %}{{ all|length }}', self::CONTEXT));
        self::assertSame('', $this->render("{{ {$access} }}", self::CONTEXT));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aChainAfterADeepGroupAddsToItsLevels(): void
    {
        $group = str_repeat('(', 200) . 'n' . str_repeat(')', 200);

        self::assertSame('1', $this->render('{{ ' . $group . str_repeat(' + 0', 56) . ' }}', self::CONTEXT));
        self::assertStringContainsString('more than 256 levels', $this->refusal(['main' => '{{ ' . $group . str_repeat(' + 0', 57) . ' }}'])->getMessage());
        self::assertStringContainsString('more than 256 levels', $this->refusal(['main' => '{{ [' . $group . str_repeat(' + 0', 57) . ', 1]|length }}'])->getMessage());
    }

    #[Test]
    #[Group('fail-closed')]
    public function bracketsThatNeverEndCountAsLevels(): void
    {
        self::assertStringContainsString('more than 256 levels', $this->refusal(['main' => '{{ ' . str_repeat('(', self::LIMIT + 1) . '1 }}'])->getMessage());
    }

    #[Test]
    public function itemsAndArgumentsAreMeasuredOneByOne(): void
    {
        $deep = str_repeat('(', 200) . 'n' . str_repeat(')', 200);

        self::assertSame('2', $this->render("{{ [{$deep}, {$deep}]|length }}", self::CONTEXT));
        self::assertSame('1', $this->render("{{ max({$deep}, n" . str_repeat(' + 0', 200) . ') }}', self::CONTEXT));
        self::assertSame('1', $this->render("{{ {$deep} == ({$deep}) }}", self::CONTEXT));
        self::assertSame('2', $this->render("{{ {a: {$deep}, b: {$deep}}|length }}", self::CONTEXT));
        self::assertSame('1', $this->render('{{ ' . str_repeat('n|default(default=', 128) . 'n' . str_repeat(')', 128) . ' }}', self::CONTEXT));
        self::assertSame('1', $this->render('{{ [' . str_repeat('{a: 1}, ', 300) . ' n]|last }}', self::CONTEXT));
    }

    /** @return iterable<string, array{string, string}> what opens and closes one level around a text */
    public static function statementForms(): iterable
    {
        yield 'if'            => ['{% if n %}', '{% endif %}'];
        yield 'else'          => ['{% if zero %}{% else %}', '{% endif %}'];
        yield 'constant if'   => ['{% if true %}', '{% endif %}'];
        yield 'for'           => ['{% for i in one %}', '{% endfor %}'];
        yield 'for else'      => ['{% for i in [] %}{% else %}', '{% endfor %}'];
        yield 'block'         => ['{% block b %}', '{% endblock %}'];
        yield 'slot'          => ['{% slot s %}', '{% endslot %}'];
        yield 'spaceless'     => ['{% spaceless %}', '{% endspaceless %}'];
        yield 't:if'          => ['<b t:if="n">', '</b>'];
        yield 't:foreach'     => ['<b t:if="n" t:foreach="one as i">', '</b>'];
        yield 'component'     => ['<x-box>', '</x-box>'];
        yield 'filled x-slot' => ['<x-box><x-slot name="default">', '</x-slot></x-box>'];
    }

    #[Test]
    #[DataProvider('statementForms')]
    public function contentInsideTheLastLevelRendersWithAndWithoutTheOptimizer(string $open, string $close): void
    {
        $source = str_repeat($open, self::LIMIT) . 'x' . str_repeat($close, self::LIMIT);

        foreach ([true, false] as $optimize) {
            $output = $this->withBox(['main' => $source], new EngineOptions(optimize: $optimize))->render('main', self::CONTEXT)->output;

            self::assertSame('x', strip_tags($output));
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function statementsBeyondTheLimit(): iterable
    {
        foreach (self::statementForms() as $name => [$open, $close]) {
            yield "{$name}, one level too many" => [$open, $close, self::LIMIT + 1];
        }

        yield 'set, one level too many'   => ['{% set s %}', '{% endset %}', self::LIMIT + 1];
        yield 'macro, one level too many' => ['{% macro m() %}', '{% endmacro %}', self::LIMIT + 1];
        yield 'if, hostile'               => ['{% if n %}', '{% endif %}', self::HOSTILE];
        yield 't:if, hostile'             => ['<b t:if="n">', '</b>', self::HOSTILE];
        yield 'component, hostile'        => ['<x-box>', '</x-box>', self::HOSTILE];
        yield 'never closed, hostile'     => ['{% if n %}', '', self::HOSTILE];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('statementsBeyondTheLimit')]
    public function contentInsideMoreLevelsIsRefusedWithAndWithoutTheOptimizer(string $open, string $close, int $levels): void
    {
        $source = "\n" . str_repeat($open, $levels) . 'x' . str_repeat($close, $levels);

        foreach ([true, false] as $optimize) {
            $exception = $this->refusal(['main' => $source], new EngineOptions(optimize: $optimize));

            self::assertSame(TmCode::InvalidExpression, $exception->errorCode);
            self::assertStringStartsWith('[TM_7014] Nesting too deep (content inside more than 256 blocks, elements and components) at line 2', $exception->getMessage());
        }
    }

    #[Test]
    public function blocksSideBySideDoNotNest(): void
    {
        foreach ([true, false] as $optimize) {
            $engine = $this->engine(['main' => str_repeat('{% if n %}x{% endif %}', 300)], options: new EngineOptions(optimize: $optimize));

            self::assertSame(str_repeat('x', 300), $engine->render('main', self::CONTEXT)->output);
        }
    }

    #[Test]
    public function elementsWithoutADirectiveAreTextAndHaveNoLimit(): void
    {
        $source = str_repeat('<div>', self::HOSTILE) . '{{ n }}' . str_repeat('</div>', self::HOSTILE);

        self::assertSame(str_replace('{{ n }}', '1', $source), $this->render($source, self::CONTEXT));
    }

    #[Test]
    public function aTemplateAtBothLimitsRuns(): void
    {
        $source = str_repeat('<b t:if="n" t:foreach="one as i">', self::LIMIT)
            . self::expression('max(0, ', 'n', ')', self::LIMIT)
            . str_repeat('</b>', self::LIMIT);

        self::assertSame('1', strip_tags($this->render($source, self::CONTEXT)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function blocksMergedFromAParentCountTogether(): void
    {
        $templates = [
            'base' => '{% block b %}' . self::nested(150, 'x') . '{% endblock %}',
            'main' => '{% extends "base" %}{% block b %}' . self::nested(150, '{{ parent() }}') . '{% endblock %}',
        ];

        foreach ([true, false] as $optimize) {
            self::assertSame(
                '[TM_7014] Nesting too deep (content inside more than 256 blocks, elements and components) in "main"',
                $this->refusal($templates, new EngineOptions(optimize: $optimize))->getMessage(),
            );
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anInlinedPartialCountsWithThePageAroundIt(): void
    {
        $templates = ['part' => self::nested(150, 'x'), 'main' => self::nested(150, '{% include "part" %}')];

        self::assertStringContainsString('Nesting too deep', $this->refusal($templates)->getMessage());
        self::assertSame('x', $this->engine($templates, options: new EngineOptions(optimize: false))->render('main', self::CONTEXT)->output);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTreeThatAnAstProcessorDeepensIsRefused(): void
    {
        $processor = new class implements Processor {
            #[\Override]
            public function process(mixed $input): mixed
            {
                $node = new TextNode('x');

                for ($level = 0; $level < 257; ++$level) {
                    $node = new IfNode([['condition' => 'n', 'body' => [$node]]], null);
                }

                return new TemplateNode([$node]);
            }
        };

        self::assertSame(
            '[TM_7014] Nesting too deep (content inside more than 256 blocks, elements and components) in "main"',
            $this->refusal(['main' => 'x'], new EngineOptions(astProcessor: $processor))->getMessage(),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEngineThatRefusedATemplateRendersTheNextOne(): void
    {
        $engine = $this->engine(['deep' => self::nested(self::HOSTILE, 'x'), 'main' => self::nested(self::LIMIT, 'x')]);

        try {
            $engine->render('deep', self::CONTEXT);
            self::fail('Expected SyntaxException');
        } catch (SyntaxException) {
            self::assertSame('x', $engine->render('main', self::CONTEXT)->output);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTransformerThatRefusedATreeVisitsTheNextOne(): void
    {
        $transformer = new class extends AbstractAstTransformer {};
        $tree        = static function (int $levels): TemplateNode {
            $node = new TextNode('x');

            for ($level = 0; $level < $levels; ++$level) {
                $node = new IfNode([['condition' => 'n', 'body' => [$node]]], null);
            }

            return new TemplateNode([$node]);
        };

        try {
            $transformer->visit($tree(self::LIMIT + 1));
            self::fail('Expected SyntaxException');
        } catch (SyntaxException $exception) {
            self::assertSame('Text', $exception->subject);
            self::assertEquals($tree(self::LIMIT), $transformer->visit($tree(self::LIMIT)));
        }
    }

    private static function expression(string $open, string $core, string $close, int $levels): string
    {
        return '{{ ' . str_repeat($open, $levels) . $core . str_repeat($close, $levels) . ' }}';
    }

    private static function nested(int $levels, string $content): string
    {
        return str_repeat('{% if n %}', $levels) . $content . str_repeat('{% endif %}', $levels);
    }

    /** @param array<string, string> $templates */
    private function withBox(array $templates, EngineOptions $options): TemplateEngine
    {
        return $this->engine($templates, options: $options)->addComponent(new TemplateBackedComponent(
            ComponentDefinition::named('box'),
            static fn($context, array $props, array $slots): string => $slots['default'] ?? '',
        ));
    }

    /** @param array<string, string> $templates */
    private function refusal(array $templates, EngineOptions $options = new EngineOptions()): SyntaxException
    {
        try {
            $this->withBox($templates, $options)->render('main', self::CONTEXT);
        } catch (SyntaxException $exception) {
            return $exception;
        }

        self::fail('Expected SyntaxException');
    }
}
