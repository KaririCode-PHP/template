<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\Compiler\TemplateCompiler;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\TemplateNotFoundException;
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
        yield 'deeper partial'        => ['{% include "inner" %}', 'page lib page'];
    }

    #[Test]
    #[DataProvider('partialsWithMacros')]
    public function theMacrosOfAPartialStayInIt(string $partial, string $output): void
    {
        $templates = [
            'page'  => '{% macro m() %}page{% endmacro %}{{ m() }} {% include "part" %} {{ m() }}',
            'part'  => $partial,
            'inner' => '{% block b %}{% import "lib" as l %}{{ l.m() }}{% endblock %}',
            'lib'   => '{% macro m() %}lib{% endmacro %}',
        ];

        foreach ([true, false] as $optimize) {
            self::assertSame($output, $this->engine($templates, options: new EngineOptions(optimize: $optimize))->render('page')->output);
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
