<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\AST;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\IncludeNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\Parser\TemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The transformer that an application extends, to give a processor of its own to the compiler. */
#[CoversClass(AbstractAstTransformer::class)]
final class AbstractAstTransformerTest extends TestCase
{
    /** @return iterable<string, array{Node}> a node that prints `old` wherever it may hold content */
    public static function nodesWithContent(): iterable
    {
        $parsed = static fn(string $template): Node => (new TemplateParser())->parse($template);

        yield 'condition'                => [$parsed('{% if a %}{{ old }}{% elseif b %}{{ old }}{% else %}{{ old }}{% endif %}')];
        yield 'loop'                     => [$parsed('{% for a in b %}{{ old }}{% else %}{{ old }}{% endfor %}')];
        yield 'capture'                  => [$parsed('{% set a %}{{ old }}{% endset %}')];
        yield 'spaceless'                => [$parsed('{% spaceless %}{{ old }}{% endspaceless %}')];
        yield 'block'                    => [$parsed('{% block a %}{{ old }}{% endblock %}')];
        yield 'macro'                    => [$parsed('{% macro a() %}{{ old }}{% endmacro %}')];
        yield 'component'                => [$parsed('<x-a>{{ old }}<x-slot name="b">{{ old }}</x-slot></x-a>')];
        yield 'slot'                     => [$parsed('{% slot a %}{{ old }}{% endslot %}')];
        yield 'element with a directive' => [$parsed('<p id="{{ old }}" class="{{ old }}" t:class="a">{{ old }}</p>')];
        yield 'inlined partial'          => [new IncludeNode(template: '"a"', inlined: [new VariableNode('old')])];
        yield 'one inside the other'     => [$parsed('{% spaceless %}{% slot a %}{% if b %}{{ old }}{% endif %}{% endslot %}{% endspaceless %}')];
    }

    #[Test]
    #[DataProvider('nodesWithContent')]
    public function aTransformerReachesTheContentOfEveryNode(Node $node): void
    {
        $transformer = new class extends AbstractAstTransformer {
            #[\Override]
            public function visitVariable(VariableNode $node): Node
            {
                return new TextNode('new');
            }
        };

        $before = serialize(new TemplateNode([$node]));
        $after  = serialize($transformer->visit(new TemplateNode([$node])));

        self::assertStringContainsString('"old"', $before);
        self::assertStringNotContainsString('"old"', $after);
        self::assertSame(substr_count($before, '"old"'), substr_count($after, '"new"'));
    }
}
