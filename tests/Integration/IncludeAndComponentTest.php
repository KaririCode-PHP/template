<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\Component\ComponentDefinition;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Contract\Component;
use KaririCode\Template\Contract\Extension;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\ComponentException;
use KaririCode\Template\Exception\InvalidTemplateNameException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\Exception\RenderException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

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

    /** @return iterable<string, array{string, string}> the include, output of `[{{ a }}{{ b }}{{ site }}]` */
    public static function variablesOfAnInclude(): iterable
    {
        foreach (['inlined' => '"p"', 'at run time' => 'name'] as $when => $template) {
            yield "all, {$when}" => ["{% include {$template} %}", '[1-Kariri]'];
            yield "all and more, {$when}" => ["{% include {$template} with {b: 2} %}", '[12Kariri]'];
            yield "replaced, {$when}" => ["{% include {$template} with {a: 3} %}", '[3-Kariri]'];
            yield "only the given, {$when}" => ["{% include {$template} with {b: 2} only %}", '[2Kariri]'];
            yield "none, {$when}" => ["{% include {$template} only %}", '[Kariri]'];
        }
    }

    #[Test]
    #[DataProvider('variablesOfAnInclude')]
    public function anIncludeSeesTheVariablesItIsGivenAndTheGlobals(string $include, string $output): void
    {
        $engine = $this->engine(['main' => $include, 'p' => '[{{ a }}{{ b }}{{ site }}]']);
        $engine->addExtension(new class implements Extension {
            public string $name = 'site';
            public array $filters = [];
            public array $functions = [];
            public array $globals = ['site' => 'Kariri'];
        });

        self::assertSame($output, $engine->render('main', ['name' => 'p', 'a' => 1, 'b' => '-'])->output);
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
    #[Group('fail-closed')]
    public function recursiveIncludesAreStopped(): void
    {
        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7022);

        $this->engine(['loop' => '{% include "loop" %}'])->render('loop');
    }

    #[Test]
    #[Group('fail-closed')]
    public function includesStopBelowTheSixtyFourthOne(): void
    {
        $engine = $this->engine(['part' => '{{ n }}{% if n > 0 %} {% include name with {n: n - 1} %}{% endif %}']);

        self::assertSame(implode(' ', range(64, 0)), $engine->render('part', ['name' => 'part', 'n' => 64])->output);

        try {
            $engine->render('part', ['name' => 'part', 'n' => 65]);
            self::fail('Rendered.');
        } catch (RenderException $exception) {
            self::assertSame(TmCode::IncludeDepthExceeded, $exception->errorCode);
            self::assertSame(['part', 64], [$exception->subject, $exception->maxDepth]);
        }

        // The count starts again with the next render.
        self::assertSame(implode(' ', range(64, 0)), $engine->render('part', ['name' => 'part', 'n' => 64])->output);
    }

    /** @return iterable<string, array{string}> */
    public static function includesOfAnyName(): iterable
    {
        yield 'include' => ['{% include name %}'];
        yield 'include that may be missing' => ['{% include name ignore missing %}'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('includesOfAnyName')]
    public function anIncludedNameFromAValueCannotLeaveTheLoader(string $template): void
    {
        $engine = $this->engine(['page' => $template]);

        foreach (['../../etc/passwd', '/etc/passwd', 'a/../../b', '..\\secret', "page\0.txt"] as $name) {
            try {
                $engine->render('page', ['name' => $name]);
                self::fail("Included: {$name}");
            } catch (InvalidTemplateNameException $exception) {
                self::assertSame([7002, $name], [$exception->getCode(), $exception->subject]);
            }
        }
    }

    /** @return iterable<string, array{0: array<string, string>, 1: string}> templates, the construct named */
    public static function markupOutsideText(): iterable
    {
        yield 'runtime include in a script'  => [['page' => '<script>let x = {% include name %};</script>', 'part' => '{{ v }}'], 'Runtime include'];
        yield 'runtime include in an attribute' => [['page' => '<p title="{% include name %}">', 'part' => '{{ v }}'], 'Runtime include'];
        yield 'runtime include where a branch leaves an attribute open' => [['page' => '{% if v %}{% else %}<p title="{% endif %}{% include name %}', 'part' => '{{ v }}'], 'Runtime include'];
        yield 'runtime include in an attribute that an output names' => [['page' => '<p {{ v }}="{% include name %}">', 'part' => '{{ v }}'], 'Runtime include'];
        yield 'component in a script'        => [['page' => '<script><x-card/></script>', 'ui/card' => '<b>x</b>'], 'Component'];
        yield 'component with a slot in a script' => [['page' => '<script><x-card>body</x-card></script>', 'ui/card' => '<b>{{ slot("default") }}</b>'], 'Component'];
        yield 'slot in a script'             => [['page' => '<x-card/>', 'ui/card' => '<script>let s = {% slot footer %}x{% endslot %};</script>'], 'Slot'];
    }

    /** @param array<string, string> $templates */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('markupOutsideText')]
    public function markupCompiledElsewhereMustLandInText(array $templates, string $construct): void
    {
        $engine = $this->engine($templates);
        $engine->addComponentTemplate('card', 'ui/card', new ComponentDefinition('card', []));

        try {
            $engine->render('page', ['name' => 'part', 'v' => 'x']);
            self::fail('Compiled');
        } catch (CompilationException $exception) {
            self::assertSame(TmCode::MarkupOutsideText, $exception->errorCode);
            self::assertStringStartsWith("[TM_7071] {$construct} outside HTML text", $exception->getMessage());
        }
    }

    #[Test]
    public function aSlotBodyStartsInTextWhereverTheComponentIs(): void
    {
        $engine = $this->engine([
            'page'    => '<!-- <x-card><a href="{{ v }}">x</a></x-card> -->',
            'ui/card' => '{{ slot("default") }}',
        ]);
        $engine->addComponentTemplate('card', 'ui/card', new ComponentDefinition('card', []));

        self::assertSame('<!-- <a href="">x</a> -->', $engine->render('page', ['v' => 'javascript:x'])->output);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theDefaultContentOfASlotCountsOnlyWhereTheSlotIsNotGiven(): void
    {
        $engine = $this->engine([
            'page'    => '<x-card :v="v"/>|<x-card :v="v"><x-slot name="s">given</x-slot></x-card>',
            'ui/card' => '{% slot s %}<!-- {% endslot %}<a href="{{ v }}">',
        ]);
        $engine->addComponentTemplate('card', 'ui/card', new ComponentDefinition('card', ['v' => ['type' => 'string']]));

        self::assertSame('<!-- <a href="">|given<a href="">', $engine->render('page', ['v' => 'javascript:x'])->output);
    }

    #[Test]
    public function runtimeIncludesMayLandInTextOrAComment(): void
    {
        $engine = $this->engine(['page' => '<p>{% include name %}</p><!-- {% include name %} -->', 'part' => '{{ v }}']);

        self::assertSame('<p>&lt;b&gt;</p><!-- &lt;b&gt; -->', $engine->render('page', ['name' => 'part', 'v' => '<b>'])->output);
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

    /** @return iterable<string, array{string, string}> template, output */
    public static function elementsWithDirectives(): iterable
    {
        yield 'element without a closing tag' => ['<br t:if="show">a', '<br>a'];
        yield 'its attributes stay' => ['<img t:if="show" src="{{ url }}">b', '<img src="/x">b'];
        yield 'it is repeated' => ['<input t:foreach="items as i" name="{{ i }}">', '<input name="a"><input name="b">'];
        yield 'it is left out' => ['a<br t:if="hide">b', 'ab'];
        yield 'it takes classes' => ['<hr t:class="{wide: show}">', '<hr class="wide">'];
        yield 'classes that apply' => ['<p t:class="{on: show, off: hide, new: show}">x</p>', '<p class="on new">x</p>'];
        yield 'classes from a list' => ['<p t:class="names">x</p>', '<p class="m n&quot;">x</p>'];
        yield 'classes after a written value' => ['<p t:class="{on: show}" class="card {{ url }}">x</p>', '<p class="card /x on">x</p>'];
    }

    #[Test]
    #[DataProvider('elementsWithDirectives')]
    public function anElementKeepsItsFormUnderDirectives(string $template, string $output): void
    {
        self::assertSame($output, $this->render($template, [
            'show'  => true,
            'hide'  => false,
            'url'   => '/x',
            'items' => ['a', 'b'],
            'names' => ['m', null, '', false, 'n"'],
        ]));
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
