<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\Compiler\TemplateCompiler;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\TemplateSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

final class InheritanceAndMacrosTest extends EngineTestCase
{
    private const array LAYOUTS = [
        'base'    => '<title>{% block title %}Site{% endblock %}</title><main>{% block body %}{% endblock %}</main>',
        'section' => '{% extends "base" %}{% block title %}Docs · {{ parent() }}{% endblock %}{% block body %}<nav/>{% block content %}{% endblock %}{% endblock %}',
        'page'    => '{% extends "section" %}{% block content %}{{ text }}{% endblock %}',
        'forms'   => '{% macro input(name, type = "text") %}<input type="{{ type }}" name="{{ name }}">{{ _self.hint(name) }}{% endmacro %}{% macro hint(name) %}<small>{{ name }}</small>{% endmacro %}',
    ];

    #[Test]
    public function multiLevelInheritanceWithParentCalls(): void
    {
        self::assertSame(
            '<title>Docs · Site</title><main><nav/>Hello</main>',
            $this->engine(self::LAYOUTS)->render('page', ['text' => 'Hello'])->output,
        );
    }

    #[Test]
    public function childMacrosAndSetsSurviveInheritance(): void
    {
        $templates = [...self::LAYOUTS, 'child' => '{% extends "base" %}{% set who = "Ana" %}{% macro hi(n) %}Hi {{ n }}{% endmacro %}{% block body %}{{ hi(who) }}{% endblock %}'];

        self::assertSame('<title>Site</title><main>Hi Ana</main>', $this->engine($templates)->render('child')->output);
    }

    /** @return iterable<string, array{0: string}> what stands around a block of a template that extends another one */
    public static function conditionsAroundABlock(): iterable
    {
        yield 'if'                     => ['{% if show %}%s{% endif %}'];
        yield 'elseif'                 => ['{% if none %}a{% elseif show %}%s{% endif %}'];
        yield 'else'                   => ['{% if none %}a{% else %}%s{% endif %}'];
        yield 'loop'                   => ['{% for i in [] %}%s{% endfor %}'];
        yield 'loop, else'             => ['{% for i in [] %}{% else %}%s{% endfor %}'];
        yield 'element with t:if'      => ['<div t:if="show">%s</div>'];
        yield 'element with t:foreach' => ['<div t:foreach="[] as i">%s</div>'];
        yield 'class in a condition'   => ['{% if show %}<div t:class="{a: show}">%s</div>{% endif %}'];
        yield 'condition in a capture' => ['{% set a %}{% if show %}%s{% endif %}{% endset %}'];
        yield 'two conditions'         => ['{% if show %}{% if show %}%s{% endif %}{% endif %}'];
    }

    /** A block applies at its place in the parent. What stands around it in the child does not apply, so it must not be a condition. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('conditionsAroundABlock')]
    public function aBlockUnderAConditionOutsideTheBlocksOfAChildFailsCompilation(string $around): void
    {
        $child = str_replace('%s', "\n{% block body %}secret{% endblock %}", $around);

        foreach ([
            'child'   => ['child' => "{% extends \"base\" %}{$child}"],
            'between' => ['between' => "{% extends \"base\" %}{$child}", 'child' => '{% extends "between" %}'],
        ] as $name => $templates) {
            try {
                $this->engine([...self::LAYOUTS, ...$templates])->render('child', ['show' => false, 'none' => null]);
                self::fail("Compiled: {$around}");
            } catch (SyntaxException $exception) {
                self::assertSame(TmCode::UnexpectedTag, $exception->errorCode);
                self::assertStringContainsString('a block that overrides one of the parent applies whatever stands around it', $exception->getMessage());
                self::assertSame(['body', "{$name}:2:0"], [$exception->subject, $exception->position?->toString()]);
            }
        }
    }

    /** @return iterable<string, array{0: string, 1: string}> template, output */
    public static function blocksThatNoConditionAffects(): iterable
    {
        yield 'element with a class'      => ['{% extends "base" %}<div t:class="{a: show}">{% block body %}b{% endblock %}</div>', '<title>Site</title><main>b</main>'];
        yield 'condition in a block'      => ['{% extends "base" %}{% block body %}{% if show %}{% block c %}secret{% endblock %}{% endif %}b{% endblock %}', '<title>Site</title><main>b</main>'];
        yield 'element in a block'        => ['{% extends "base" %}{% block body %}<p t:if="show">{% block c %}secret{% endblock %}</p>b{% endblock %}', '<title>Site</title><main>b</main>'];
        yield 'loop in a block'           => ['{% extends "base" %}{% block body %}{% for i in [1, 2] %}{% block c %}{{ i }}{% endblock %}{% endfor %}{% endblock %}', '<title>Site</title><main>12</main>'];
        yield 'block after a condition'   => ['{% extends "base" %}{% if show %}a{% endif %}{% block body %}b{% endblock %}', '<title>Site</title><main>b</main>'];
        yield 'template without a parent' => ['{% if show %}{% block body %}secret{% endblock %}{% endif %}b', 'b'];
    }

    #[Test]
    #[DataProvider('blocksThatNoConditionAffects')]
    public function aConditionAppliesToABlockInsideAnotherOneOrWithoutAParent(string $template, string $output): void
    {
        self::assertSame($output, $this->render($template, ['show' => false], self::LAYOUTS));
    }

    #[Test]
    public function macrosSupportDefaultsAndNamedArguments(): void
    {
        self::assertSame(
            '[a:1][b:2][c:9]',
            $this->render('{% macro m(k, v = 1) %}[{{ k }}:{{ v }}]{% endmacro %}{{ m("a") }}{{ m("b", 2) }}{{ m(v = 9, k = "c") }}'),
        );
    }

    #[Test]
    public function macroOutputIsNotEscapedTwice(): void
    {
        self::assertSame('<b>&lt;i&gt;</b>', $this->render('{% macro b(t) %}<b>{{ t }}</b>{% endmacro %}{{ b(x) }}', ['x' => '<i>']));
    }

    #[Test]
    public function aMacroOfABlockCanBeCalledBeforeAndInsideTheBlock(): void
    {
        self::assertSame(
            '<i>a</i>[<i>b</i>]',
            $this->render('{{ m("a") }}{% block b %}{% macro m(x) %}<i>{{ x }}</i>{% endmacro %}[{{ m("b") }}]{% endblock %}'),
        );
    }

    #[Test]
    public function importAsAliasCallsSiblingMacros(): void
    {
        self::assertSame(
            '<input type="email" name="mail"><small>mail</small>',
            $this->render('{% import "forms" as f %}{{ f.input("mail", "email") }}', [], self::LAYOUTS),
        );
    }

    #[Test]
    public function fromImportWithAlias(): void
    {
        self::assertSame(
            '<input type="text" name="q"><small>q</small>',
            $this->render('{% from "forms" import input as field %}{{ field("q") }}', [], self::LAYOUTS),
        );
    }

    #[Test]
    public function selfImport(): void
    {
        self::assertSame('<b>x</b>', $this->render('{% import _self as ui %}{% macro bold(t) %}<b>{{ t }}</b>{% endmacro %}{{ ui.bold("x") }}'));
    }

    /** @return iterable<string, array{0: string, 1: string}> partial "part" of a page with a macro m() of its own, output */
    public static function partialsWithMacros(): iterable
    {
        yield 'import in a block'     => ['{% block b %}{% import "lib" as l %}{{ l.m() }}{% endblock %}', 'page lib page'];
        yield 'import in a condition' => ['{% if true %}{% from "lib" import m as n %}{% endif %}{{ n() }}', 'page lib page'];
        yield 'macro'                 => ['{% macro m() %}part{% endmacro %}{{ m() }}', 'page part page'];
        yield 'macro in a block'      => ['{% block a %}{% macro m() %}part{% endmacro %}{{ m() }}{% endblock %}', 'page part page'];
        yield 'in a block of a block' => ['{% block a %}{% block b %}{% macro m() %}part{% endmacro %}{% endblock %}{{ m() }}{% endblock %}', 'page part page'];
        yield 'called before it'      => ['{% block a %}{{ m(1) }}{{ m(2) }}{% macro m(i) %}{{ i }}{% endmacro %}{% endblock %}', 'page 12 page'];
        yield 'two with one name'     => ['{% block a %}{% macro m() %}{% endmacro %}{% endblock %}{% block b %}{% macro m() %}part{% endmacro %}{{ m() }}{% endblock %}', 'page part page'];
        yield 'deeper partial'        => ['{% include "inner" %}', 'page lib page'];
        yield 'two, and one between'  => ['{% block a %}{% macro m() %}1{% endmacro %}{% macro n() %}2{% endmacro %}{% include "own" %}{{ m() }}{{ n() }}{% endblock %}', 'page own12 page'];
        yield 'both partials'         => ['{% block a %}{% macro m() %}part{% endmacro %}{% include "own" %}{{ m() }}{% endblock %}', 'page ownpart page'];
    }

    #[Test]
    #[DataProvider('partialsWithMacros')]
    public function theMacrosOfAPartialStayInIt(string $partial, string $output): void
    {
        $templates = [
            'page'  => '{% macro m() %}page{% endmacro %}{{ m() }} {% include "part" %} {{ m() }}',
            'part'  => $partial,
            'inner' => '{% block b %}{% import "lib" as l %}{{ l.m() }}{% endblock %}',
            'own'   => '{% block b %}{% macro m() %}own{% endmacro %}{{ m() }}{% endblock %}',
            'lib'   => '{% macro m() %}lib{% endmacro %}',
        ];

        foreach ([true, false] as $optimize) {
            self::assertSame($output, $this->engine($templates, options: new EngineOptions(optimize: $optimize))->render('page')->output);
        }
    }

    /** @return iterable<string, array{0: string, 1: string}> partial "part", which stands in a value of a page with the macros m() and p(), output */
    public static function partialsWithAMacroInABlock(): iterable
    {
        yield 'not called'        => ['{% block b %}{% macro m() %}part{% endmacro %}{{ p() }}{% endblock %}', '<b title="&lt;p&gt;">page'];
        yield 'called'            => ['{% block b %}{% macro m() %}part{% endmacro %}{{ m() }}{{ p() }}{% endblock %}', '<b title="part&lt;p&gt;">page'];
        yield 'calls another one' => ['{% block b %}{% macro m() %}part{{ n() }}{% endmacro %}{% macro n() %}{{ p() }}{% endmacro %}{{ m() }}{% endblock %}', '<b title="part&lt;p&gt;">page'];
        yield 'with _self'        => ['{% block b %}{% macro m() %}part{% endmacro %}{{ _self.m() }}{{ _self.p() }}{% endblock %}', '<b title="part&lt;p&gt;">page'];
    }

    /** Only a partial that is inlined knows its place and the macros of the page. */
    #[Test]
    #[DataProvider('partialsWithAMacroInABlock')]
    public function aPartialWithAMacroInABlockIsInlined(string $partial, string $output): void
    {
        $page = '{% macro m() %}page{% endmacro %}{% macro p() %}<p>{% endmacro %}<b title="{% include "part" %}">{{ m() }}';

        self::assertSame($output, $this->engine(['page' => $page, 'part' => $partial])->render('page')->output);
    }

    #[Test]
    public function aMacroOfALibraryGoesOnAfterAPartialWithMacros(): void
    {
        $templates = [
            'page' => '{% import "lib" as forms %}{{ forms.field() }}',
            'lib'  => '{% macro field() %}{% include "part" %} {{ hint() }}{% endmacro %}{% macro hint() %}hint{% endmacro %}',
            'part' => '{% block b %}{% macro hint() %}part{% endmacro %}{{ hint() }}{% endblock %}',
        ];

        foreach ([true, false] as $optimize) {
            self::assertSame('part hint', $this->engine($templates, options: new EngineOptions(optimize: $optimize))->render('page')->output);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function circularInheritanceIsDetected(): void
    {
        $this->expectException(CompilationException::class);
        $this->expectExceptionCode(7016);

        $this->engine(['a' => '{% extends "b" %}', 'b' => '{% extends "a" %}'])->render('a');
    }

    #[Test]
    public function missingParentIsReported(): void
    {
        $this->expectException(TemplateNotFoundException::class);
        $this->expectExceptionCode(7001);

        $this->engine(['a' => '{% extends "nope" %}'])->render('a');
    }

    #[Test]
    public function inheritanceWithoutLoaderFailsWith7015(): void
    {
        $this->expectException(CompilationException::class);
        $this->expectExceptionCode(7015);

        (new TemplateCompiler())->compile(TemplateSource::fromString('a', '{% extends "base" %}'));
    }

    #[Test]
    public function importingAnUndefinedMacroFailsWith7019(): void
    {
        $this->expectException(CompilationException::class);
        $this->expectExceptionCode(7019);

        $this->render('{% from "forms" import nope %}', [], self::LAYOUTS);
    }

    #[Test]
    public function compilationRecordsDependencyHashes(): void
    {
        $engine   = $this->engine(self::LAYOUTS);
        $compiled = $engine->compiler->compile($engine->loader->load(\KaririCode\Template\ValueObject\TemplateName::of('page')));

        self::assertSame(['section', 'base'], array_keys($compiled->dependencyHashes));
        self::assertContains('extends', $compiled->usedTags);
        self::assertSame('page', $compiled->templateName);
    }
}
