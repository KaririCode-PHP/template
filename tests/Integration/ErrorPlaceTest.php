<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Lexer\TokenType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TmCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** An error names the template and the line that hold the fault, also when that template was merged into another. */
final class ErrorPlaceTest extends EngineTestCase
{
    /** @return iterable<string, array{0: array<string, string>, 1: string, 2: int}> templates, the one with the fault, its line */
    public static function faults(): iterable
    {
        $layout = "<main>\n{% block body %}{% endblock %}\n</main>";
        $page   = '{% extends "layout" %}';

        yield 'page'                         => [['page' => "a\n{{ a|nope }}"], 'page', 2];
        yield 'parent'                       => [['page' => $page, 'layout' => "a\n\n{{ a|nope }}"], 'layout', 3];
        yield 'block of the page'            => [['page' => "{$page}\n\n\n{% block body %}{{ a|nope }}{% endblock %}", 'layout' => $layout], 'page', 4];
        yield 'parent, after a block'        => [['page' => "{$page}{% block body %}b{% endblock %}", 'layout' => "{$layout}\n{{ a|nope }}"], 'layout', 4];
        yield 'block that the page keeps'    => [['page' => $page, 'layout' => "\n{% block body %}{{ a|nope }}{% endblock %}"], 'layout', 2];
        yield 'block that the page extends'  => [['page' => "{$page}\n\n{% block body %}{{ parent() }}{% endblock %}", 'layout' => "\n{% block body %}{{ a|nope }}{% endblock %}"], 'layout', 2];
        yield 'page, after parent()'         => [['page' => "{$page}{% block body %}\n\n{{ parent() }}{{ a|nope }}{% endblock %}", 'layout' => $layout], 'page', 3];
        yield 'condition in a parent'        => [['page' => $page, 'layout' => "\n{% if a %}\n{% if a|nope %}b{% endif %}{% endif %}"], 'layout', 3];
        yield 'template between two'         => [['page' => $page, 'layout' => "{% extends \"base\" %}\n{% block body %}\n{{ a|nope }}{% endblock %}", 'base' => $layout], 'layout', 3];
        yield 'parent of the parent'         => [['page' => $page, 'layout' => '{% extends "base" %}', 'base' => "\n\n{{ a|nope }}"], 'base', 3];
        yield 'variable of a page'           => [['page' => "{$page}\n{% set b = a|nope %}", 'layout' => $layout], 'page', 2];
        yield 'text variable of a page'      => [['page' => "{$page}\n{% set b %}\n{{ a|nope }}{% endset %}", 'layout' => $layout], 'page', 3];
        yield 'partial'                      => [['page' => "a\n\n{% include \"part\" %}", 'part' => "\n{{ a|nope }}"], 'part', 2];
        yield 'page, after a partial'        => [['page' => "\n{% include \"part\" %}\n\n{{ a|nope }}", 'part' => 'b'], 'page', 4];
        yield 'values for a partial'         => [['page' => "\n{% include \"part\" with {b: a|nope} %}", 'part' => 'b'], 'page', 2];
        yield 'partial of a partial'         => [['page' => '{% include "part" %}', 'part' => "\n{% include \"piece\" %}", 'piece' => "\n\n{{ a|nope }}"], 'piece', 3];
        yield 'partial of the parent'        => [['page' => $page, 'layout' => "\n\n{% include \"part\" %}", 'part' => "\n{{ a|nope }}"], 'part', 2];
        yield 'macro of a library'           => [['page' => "a\n\n{% import \"lib\" as l %}", 'lib' => "\n{% macro m() %}{{ a|nope }}{% endmacro %}"], 'lib', 2];
        yield 'macro taken from a library'   => [['page' => "a\n\n{% from \"lib\" import m as n %}", 'lib' => "\n{% macro m() %}{{ a|nope }}{% endmacro %}"], 'lib', 2];
        yield 'library of a library'         => [['page' => '{% import "lib" as l %}', 'lib' => '{% import "base" as b %}', 'base' => "\n{% macro m() %}\n{{ a|nope }}{% endmacro %}"], 'base', 3];
        yield 'macro of a page'              => [['page' => "{$page}\n\n{% macro m() %}{{ a|nope }}{% endmacro %}", 'layout' => $layout], 'page', 3];
        yield 'default of a parameter'       => [['page' => $page, 'layout' => "\n{% macro m(b = a|nope) %}{% endmacro %}"], 'layout', 2];
        yield 'block in the tag of a directive' => [
            ['page' => "{$page}{% block title %}{{ parent() }}{% endblock %}", 'layout' => "\n<p t:if=\"a\" title=\"{% block title %}{{ a|nope }}{% endblock %}\">b</p>"],
            'layout',
            2,
        ];
        yield 'component in a parent'        => [['page' => $page, 'layout' => "\n<x-card>\n\n{{ a|nope }}</x-card>"], 'layout', 4];
    }

    #[Test]
    #[DataProvider('faults')]
    public function anErrorNamesTheTemplateWithTheFault(array $templates, string $file, int $line): void
    {
        foreach ([true, false] as $optimize) {
            $error = $this->refusal($templates, new EngineOptions(optimize: $optimize));

            self::assertSame(TmCode::UnknownFilter->value, $error->getCode());
            self::assertSame("{$file}:{$line}:0", $error->position?->toString());
            self::assertStringStartsWith("[TM_7017] Unknown filter at line {$line} in \"{$file}\"", $error->getMessage());
        }
    }

    #[Test]
    #[DataProvider('faults')]
    public function anAstProcessorThatRebuildsTheTreeKeepsThePlace(array $templates, string $file, int $line): void
    {
        $copier = new class extends AbstractAstTransformer implements Processor {
            #[\Override]
            public function process(mixed $input): mixed
            {
                return $input instanceof TemplateNode ? $this->visit($input) : $input;
            }
        };

        $error = $this->refusal($templates, new EngineOptions(astProcessor: $copier));

        self::assertSame("{$file}:{$line}:0", $error->position?->toString());
    }

    /** @return iterable<string, array{0: string, 1: int}> template, line of the fault */
    public static function faultsInTheTagOfADirective(): iterable
    {
        yield 'line of the tag'            => ["a\n\n<p t:if=\"a\" title=\"{{ a|nope }}\">b</p>", 3];
        yield 'before the directive'       => ["a\n\n<p title=\"{{ a|nope }}\" t:if=\"a\">b</p>", 3];
        yield 'line after the directive'   => ["a\n<p t:if=\"a\"\n   title=\"{{ a|nope }}\">b</p>", 3];
        yield 'directive on its own line'  => ["a\n<p\n   t:if=\"a\"\n   title=\"{{ a|nope }}\">b</p>", 4];
        yield 'two directives before it'   => ["<p\n lang=\"en\"\n t:if=\"a\"\n t:foreach=\"[a] as c\"\n id=\"c\"\n title=\"{{ a|nope }}\">b</p>", 6];
        yield 'between two directives'     => ["<p\n t:if=\"a\"\n title=\"{{ a|nope }}\"\n t:class=\"a\">b</p>", 3];
        yield 'directive over two lines'   => ["<p t:if=\"a\n and a\" title=\"{{ a|nope }}\">b</p>", 2];
        yield 'merged class'               => ["a\n<p\n t:class=\"a\"\n class=\"b\n {{ a|nope }}\">b</p>", 5];
        yield 'after the merged class'     => ["a\n<p\n class=\"b\n c\"\n t:class=\"a\"\n title=\"{{ a|nope }}\">b</p>", 6];
        yield 'after class and directives' => ["<p\n t:if=\"a\"\n class=\"b\"\n t:class=\"a\"\n id=\"c\"\n title=\"{{ a|nope }}\">b</p>", 6];
        yield 'statement in the tag'       => ["a\n<p\n t:if=\"a\"\n {% if a|nope %}id=\"c\"{% endif %}>b</p>", 4];
        yield 'content of the element'     => ["<p\n t:if=\"a\"\n id=\"c\">\n{{ a|nope }}</p>", 4];
    }

    #[Test]
    #[DataProvider('faultsInTheTagOfADirective')]
    public function anErrorInTheTagOfADirectiveNamesItsLine(string $template, int $line): void
    {
        $error = $this->refusal(['page' => $template]);

        self::assertSame(TmCode::UnknownFilter->value, $error->getCode());
        self::assertSame("page:{$line}:0", $error->position?->toString());
    }

    #[Test]
    public function theMessageNamesTheRenderedTemplateToo(): void
    {
        $error = $this->refusal(['page' => '{% extends "layout" %}', 'layout' => '{% extends "base" %}', 'base' => "\n{{ a|nope }}"]);

        self::assertSame('[TM_7017] Unknown filter at line 2 in "base" in "page"', $error->getMessage());
    }

    #[Test]
    public function aSyntaxErrorOfAParentKeepsItsPlace(): void
    {
        $error = $this->refusal(['page' => '{% extends "layout" %}', 'layout' => "\n\n{% if %}{% endif %}"]);

        self::assertSame('layout:3:0', $error->position?->toString());
        self::assertSame('[TM_7014] Invalid expression (an expression is required) at line 3 in "layout" in "page"', $error->getMessage());
    }

    #[Test]
    public function aSyntaxErrorTellsTheCallerWhichTokenWasFound(): void
    {
        $error = $this->refusal(['page' => '{{ (a }}']);

        self::assertInstanceOf(SyntaxException::class, $error);
        self::assertSame(TokenType::End, $error->found);
    }

    #[Test]
    public function anImportOfAMissingMacroNamesTheTemplateThatImports(): void
    {
        $error = $this->refusal(['page' => '{% extends "layout" %}', 'layout' => '{% from "lib" import nope %}', 'lib' => '{% macro m() %}{% endmacro %}']);

        self::assertSame(TmCode::ImportFailed->value, $error->getCode());
        self::assertSame('layout', $error->position?->file);
        self::assertSame('lib', $error->subject);
    }

    #[Test]
    public function anOutputInAScriptNamesTheTemplateOfTheOutput(): void
    {
        $error = $this->refusal([
            'page'   => "{% extends \"layout\" %}\n{% block id %}{{ id }}{% endblock %}",
            'layout' => "\n\n\n<script>var id = '{% block id %}{% endblock %}';</script>",
        ]);

        self::assertSame(TmCode::UnsafeOutputPosition->value, $error->getCode());
        self::assertSame('page:2:0', $error->position?->toString());
    }

    /** @param array<string, string> $templates */
    private function refusal(array $templates, EngineOptions $options = new EngineOptions()): CompilationException
    {
        try {
            $this->engine($templates, options: $options)->render('page', ['a' => 1]);
        } catch (CompilationException $exception) {
            return $exception;
        }

        self::fail('The template was rendered.');
    }
}
