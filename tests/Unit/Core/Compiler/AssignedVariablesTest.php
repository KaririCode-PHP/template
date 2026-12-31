<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Compiler;

use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\Compiler\CodeGenerator\AssignedVariables;
use KaririCode\Template\Core\Parser\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssignedVariables::class)]
final class AssignedVariablesTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: list<string>}> a loop, the variables that it sets */
    public static function loops(): iterable
    {
        yield 'none'                 => ['{% for i in list %}{{ a }}{% endfor %}', []];
        yield 'value'                => ['{% for i in list %}{% set a = 1 %}{% endfor %}', ['a']];
        yield 'content'              => ['{% for i in list %}{% set a %}x{% set b = 1 %}{% endset %}{% endfor %}', ['b', 'a']];
        yield 'twice'                => ['{% for i in list %}{% set a = 1 %}{% set a = 2 %}{% set b = 1 %}{% endfor %}', ['a', 'b']];
        yield 'in the branches'      => ['{% for i in list %}{% if x %}{% set a = 1 %}{% else %}{% set b = 1 %}{% endif %}{% endfor %}', ['a', 'b']];
        yield 'in an element'        => ['{% for i in list %}<p t:if="x">{% set a = 1 %}</p>{% endfor %}', ['a']];
        yield 'in a loop in it'      => ['{% for i in list %}{% for j in i %}{% set a = 1 %}{% endfor %}{% set b = 1 %}{% endfor %}', ['a', 'b']];
        yield 'element that repeats' => ['<p t:foreach="list as i">{% set a = 1 %}</p>', ['a']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('loops')]
    public function itNamesTheVariablesThatALoopSets(string $template, array $expected): void
    {
        self::assertSame($expected, (new AssignedVariables())->in(self::loop($template)));
    }

    #[Test]
    public function aLoopInALoopHasOnlyItsOwnNames(): void
    {
        $outer = self::loop('{% for i in list %}{% set a = 1 %}{% for j in i %}{% set b = 1 %}{% endfor %}{% set c = 1 %}{% endfor %}');
        $inner = $outer instanceof ForNode ? $outer->body[1] : null;

        self::assertInstanceOf(ForNode::class, $inner);

        $variables = new AssignedVariables();

        self::assertSame(['b'], $variables->in($inner));
        self::assertSame(['a', 'b', 'c'], $variables->in($outer));
        self::assertSame(['b'], $variables->in($inner));
    }

    private static function loop(string $template): ForNode|DirectiveNode
    {
        $node = (new TemplateParser())->parse($template)->body[0];

        return $node instanceof ForNode || $node instanceof DirectiveNode ? $node : self::fail('Not a loop.');
    }
}
