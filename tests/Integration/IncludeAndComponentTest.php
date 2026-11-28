<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Component\ComponentDefinition;
use KaririCode\Template\Component\ComponentRegistry;
use KaririCode\Template\Context\TemplateContext;
use KaririCode\Template\Contract\Component;
use KaririCode\Template\Exception\ComponentException;
use KaririCode\Template\Exception\RenderException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(ComponentRegistry::class)]
final class IncludeAndComponentTest extends EngineTestCase
{
    #[Test]
    public function staticIncludeIsInlinedAndScoped(): void
    {
        self::assertSame(
            'A[x=20]B[1]',
            $this->render('A[{% include "part" with {x: 2} %}]B[{{ x }}]', ['x' => 1], ['part' => '{% set x = x * 10 %}x={{ x }}']),
        );
    }

    #[Test]
    public function dynamicIncludeIsResolvedAtRuntime(): void
    {
        self::assertSame(
            '<b>card</b>',
            $this->render('{% include "cards/" ~ kind %}', ['kind' => 'basic'], ['cards/basic' => '<b>card</b>']),
        );
    }

    #[Test]
    public function onlyIsolatesTheContext(): void
    {
        self::assertSame('a=1 b=', $this->render('{% include "p" with {a: 1} only %}', ['b' => 2], ['p' => 'a={{ a }} b={{ b }}']));
    }

    #[Test]
    public function ignoreMissing(): void
    {
        self::assertSame(
            '[][]',
            $this->render('[{% include "nope" ignore missing %}][{% include name ignore missing %}]', ['name' => 'nope2']),
        );
    }

    #[Test]
    public function recursiveIncludesAreStopped(): void
    {
        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7022);

        $this->engine(['loop' => '{% include "loop" %}'])->render('loop');
    }

    #[Test]
    public function templateComponentsReceivePropsAndSlots(): void
    {
        $engine = $this->engine([
            'page' => '<x-card title="Hi" :count="n + 1">Body {{ n }}<x-slot name="footer">Foot</x-slot></x-card>|<x-card title="Empty"/>',
            'ui/card' => '<div><h2>{{ title }} ({{ count }})</h2>{{ slot("default") }}<footer>{% slot footer %}none{% endslot %}</footer></div>',
        ]);
        $engine->addComponentTemplate('card', 'ui/card', new ComponentDefinition('card', ['count' => ['type' => 'int', 'default' => 0]]));

        self::assertSame(
            '<div><h2>Hi (3)</h2>Body 2<footer>Foot</footer></div>|<div><h2>Empty (0)</h2><footer>none</footer></div>',
            $engine->render('page', ['n' => 2])->output,
        );
    }

    #[Test]
    public function classComponentsRender(): void
    {
        $engine = $this->engine(['t' => '<x-badge :label="user" tone="info"/>']);
        $engine->addComponent(new class implements Component {
            public ComponentDefinition $definition {
                get => new ComponentDefinition('badge', ['label' => ['type' => 'string', 'required' => true]]);
            }

            public function render(TemplateContext $context, array $props, array $slots): string
            {
                return '<span class="' . $props['tone'] . '">' . htmlspecialchars($props['label']) . '</span>';
            }
        });

        self::assertSame('<span class="info">&lt;Ana&gt;</span>', $engine->render('t', ['user' => '<Ana>'])->output);
    }

    #[Test]
    public function componentPropsAreValidated(): void
    {
        $engine = $this->engine(['t' => '<x-c :count="\'many\'"/>', 'c' => '{{ count }}']);
        $engine->addComponentTemplate('c', 'c', new ComponentDefinition('c', ['count' => ['type' => 'int']]));

        $this->expectException(ComponentException::class);
        $this->expectExceptionCode(7051);

        $engine->render('t');
    }

    #[Test]
    public function unknownComponentsFailWith7050(): void
    {
        $this->expectException(ComponentException::class);
        $this->expectExceptionCode(7050);

        $this->render('<x-nope/>');
    }

    #[Test]
    public function directivesComposeLoopsConditionsAndClasses(): void
    {
        self::assertSame(
            '<ul><li class="row on">1</li><li class="row">2</li></ul><img src="/a.png" />',
            $this->render(
                '<ul><li t:foreach="items as i" t:if="i < 3" t:class="{on: i == 1}" class="row">{{ i }}</li></ul><img t:if="show" src="/a.png" />',
                ['items' => [1, 2, 3], 'show' => true],
            ),
        );
    }

    #[Test]
    public function directiveElementsNestSameNameTags(): void
    {
        self::assertSame(
            '<div><div>in</div></div><div>out</div>',
            $this->render('<div t:if="true"><div>in</div></div><div>out</div>'),
        );
    }

    #[Test]
    public function directiveForeachWithKeys(): void
    {
        self::assertSame(
            '<dt>a</dt><dt>b</dt>',
            $this->render('<dt t:foreach="$map as $k => $v">{{ k }}</dt>', ['map' => ['a' => 1, 'b' => 2]]),
        );
    }
}
