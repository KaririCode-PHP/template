<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Compiler;

use KaririCode\Template\Core\Compiler\TemplateCompiler;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Core\Extension\CoreExtension;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What a compilation records (dependencies, tags) and when inheritance and
 * imports stop: cycles, the depth limit, a missing loader, misplaced parent().
 */
#[CoversClass(TemplateCompiler::class)]
final class TemplateCompilerTest extends TestCase
{
    /** @param array<string, string> $templates */
    private static function compile(array $templates, string $name = 'main', bool $withLoader = true, ?bool $optimize = null, FormatType $format = FormatType::Html): CompilationResult
    {
        $loader     = new ArrayLoader($templates, $format);
        $extensions = new ExtensionRegistry();
        $extensions->register(new CoreExtension());
        $compiler = $optimize === null
            ? new TemplateCompiler(loader: $withLoader ? $loader : null, extensions: $extensions)
            : new TemplateCompiler($optimize, $withLoader ? $loader : null, $extensions);

        return $compiler->compile($loader->load(TemplateName::of($name)));
    }

    /**
     * Dependencies: everything the result depends on; hashes: what was merged at compile time.
     *
     * @return iterable<string, array{0: array<string, string>, 1: list<string>, 2: list<string>, 3: list<string>}>
     */
    public static function results(): iterable
    {
        yield 'inheritance'     => [['main' => '{% extends "base" %}{% block b %}c{% endblock %}', 'base' => '<{% block b %}p{% endblock %}>'], ['base'], ['base'], ['block', 'extends']];
        yield 'import'          => [['main' => '{% import "lib" as l %}{{ l.m() }}', 'lib' => '{% macro m() %}M{% endmacro %}'], ['lib'], ['lib'], ['macro', 'import']];
        yield 'import in a block' => [['main' => '{% block b %}{% import "lib" as l %}{% endblock %}{{ l.m() }}', 'lib' => '{% macro m() %}M{% endmacro %}'], ['lib'], ['lib'], ['macro', 'block', 'import']];
        yield 'library that imports' => [['main' => '{% if a %}{% from "lib" import m %}{% endif %}', 'lib' => '{% import "sub" as s %}{% macro m() %}M{% endmacro %}', 'sub' => ''], ['lib', 'sub'], ['lib', 'sub'], ['macro', 'if', 'import']];
        yield 'repeated tag'    => [['main' => '{% if a %}1{% endif %}{% if b %}2{% endif %}'], [], [], ['if']];
        yield 'other tags'      => [
            ['main' => '{% set a %}{% spaceless %}{% block b %}{% endblock %}{% endspaceless %}{% endset %}<x-c></x-c>{% slot s %}{% endslot %}<p t:foreach="l as i" t:if="a" t:class="{b: a}"></p>{% macro m() %}{% endmacro %}'],
            [],
            [],
            ['macro', 'set', 'spaceless', 'block', 'component', 'slot', 't:foreach', 't:if', 't:class'],
        ];
        yield 'inlined partial' => [['main' => '{% include "p" %}{% include "p" %}', 'p' => 'P'], ['p'], ['p'], ['include']];
        yield 'missing partial' => [['main' => 'a{% include "nope" %}'], ['nope'], [], ['include']];
        yield 'layout partial'  => [['main' => '{% include "p" %}', 'p' => '{% extends "base" %}', 'base' => 'B'], ['p'], [], ['include']];
        yield 'library partial' => [['main' => '{% include "lib" %}', 'lib' => 'LIBRARY-TEXT{% macro m() %}{% endmacro %}'], ['lib'], [], ['include']];
        yield 'importing partial' => [['main' => '{% include "p" %}', 'p' => '{% import "lib" as l %}', 'lib' => ''], ['p'], [], ['include']];
        yield 'library also included' => [
            [
                'main' => '{% import "p" as a %}{% import "q" as b %}{% include "p" %}{% include "r" %}',
                'p'    => '{% macro m() %}{% endmacro %}',
                'q'    => '{% macro n() %}{% endmacro %}',
            ],
            ['p', 'q', 'r'],
            ['p', 'q'],
            ['macro', 'include', 'import'],
        ];
    }

    /**
     * @param array<string, string> $templates
     * @param list<string>          $dependencies
     * @param list<string>          $merged
     * @param list<string>          $tags
     */
    #[Test]
    #[DataProvider('results')]
    public function resultsRecordDependenciesAndTags(array $templates, array $dependencies, array $merged, array $tags): void
    {
        $result = self::compile($templates);

        self::assertSame($dependencies, $result->dependencies);
        self::assertSame($merged, array_keys($result->dependencyHashes));
        self::assertSame($tags, $result->usedTags);
    }

    #[Test]
    public function onlyAPartialOfTheSameFormatIsInlined(): void
    {
        $loader   = new ArrayLoader(['p' => 'PARTIAL-TEXT'], FormatType::Html);
        $compiler = new TemplateCompiler(loader: $loader);
        $html     = $compiler->compile(TemplateSource::fromString('main', '{% include "p" %}', FormatType::Html));
        $text     = $compiler->compile(TemplateSource::fromString('main', '{% include "p" %}', FormatType::Text));

        self::assertStringContainsString('PARTIAL-TEXT', $html->compiledCode);
        self::assertStringNotContainsString('PARTIAL-TEXT', $text->compiledCode);
        self::assertSame([], $text->dependencyHashes);
    }

    /** @return iterable<string, array{0: array<string, string>, 1: string}> */
    public static function cycles(): iterable
    {
        yield 'extends itself'  => [['main' => '{% extends "main" %}'], 'main → main'];
        yield 'extends a cycle' => [['main' => '{% extends "a" %}', 'a' => '{% extends "b" %}', 'b' => '{% extends "a" %}'], 'main → a → b → a'];
        yield 'imports itself'  => [['main' => '{% import "main" as m %}x'], 'main → main'];
        yield 'library cycle'   => [['main' => '{% import "lib" as l %}', 'lib' => '{% import "lib" as again %}{% macro m() %}{% endmacro %}'], 'main → lib → lib'];
        yield 'deeper library cycle' => [['main' => '{% import "lib" as l %}', 'lib' => '{% import "lib2" as m %}', 'lib2' => '{% import "lib" as n %}'], 'main → lib → lib2 → lib'];
    }

    /** @param array<string, string> $templates */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('cycles')]
    public function cyclesAreReportedWithTheirChain(array $templates, string $chain): void
    {
        try {
            self::compile($templates);
            self::fail('no compilation error');
        } catch (CompilationException $e) {
            self::assertSame(7016, $e->getCode());
            self::assertSame($chain, $e->subject);
            self::assertSame('[TM_7016] Circular template reference detected in "main"', $e->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function inheritanceStopsAtSixteenLevels(): void
    {
        $templates = ['t15' => 'end'];

        for ($i = 0; $i < 15; ++$i) {
            $templates["t{$i}"] = '{% extends "t' . ($i + 1) . '" %}';
        }

        self::assertSame('t0', self::compile($templates, 't0')->templateName);

        $templates['t15'] = '{% extends "t16" %}';
        $templates['t16'] = 'end';

        try {
            self::compile($templates, 't0');
            self::fail('no compilation error');
        } catch (CompilationException $e) {
            self::assertSame(7016, $e->getCode());
            self::assertStringEndsWith('t14 → t15 → t16', (string) $e->subject);
        }
    }

    /** @return iterable<string, array{0: string}> */
    public static function parents(): iterable
    {
        yield 'another template' => ['base'];
        yield 'itself'           => ['main'];
    }

    #[Test]
    #[DataProvider('parents')]
    public function inheritanceNeedsALoaderBeforeAnythingElse(string $parent): void
    {
        try {
            self::compile(['main' => '{% extends "' . $parent . '" %}'], withLoader: false);
            self::fail('no compilation error');
        } catch (CompilationException $e) {
            self::assertSame(7015, $e->getCode());
            self::assertSame($parent, $e->subject);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function importsOfALibrary(): iterable
    {
        yield 'import' => ['{% import "lib" as l %}'];
        yield 'from' => ['{% from "lib" import m %}'];
        yield 'import in a block' => ['{% block b %}{% import "lib" as l %}{% endblock %}'];
    }

    #[Test]
    #[DataProvider('importsOfALibrary')]
    public function anImportNeedsALoader(string $template): void
    {
        try {
            self::compile(['main' => $template], withLoader: false);
            self::fail('no compilation error');
        } catch (CompilationException $e) {
            self::assertSame(7019, $e->getCode());
            self::assertSame('lib', $e->subject);
            self::assertSame('[TM_7019] Cannot import macros (imports require a Loader) in "main"', $e->getMessage());
        }
    }

    #[Test]
    public function macrosOfTheTemplateItselfNeedNoLoader(): void
    {
        $result = self::compile(['main' => '{% import _self as own %}{% macro m() %}M{% endmacro %}{{ own.m() }}'], withLoader: false);

        self::assertSame([], $result->dependencies);
        self::assertSame(['macro', 'import'], $result->usedTags);
    }

    /** @return iterable<string, array{string}> what merges the template `part` */
    public static function merges(): iterable
    {
        yield 'parent' => ['{% extends "part" %}'];
        yield 'library' => ['{% import "part" as l %}'];
        yield 'partial' => ['{% include "part" %}'];
    }

    #[Test]
    #[DataProvider('merges')]
    public function aSyntaxErrorInAMergedTemplateNamesThatTemplateAndItsLine(string $merge): void
    {
        try {
            self::compile(['main' => $merge, 'part' => "first line\n\n{% nope %}"]);
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame(7012, $e->getCode());
            self::assertSame('nope', $e->subject);
            self::assertStringEndsWith(' at line 3 in "part" in "main"', $e->getMessage());
        }
    }

    #[Test]
    public function aMissingImportedMacroIsReported(): void
    {
        try {
            self::compile(['main' => '{% from "lib" import nope %}', 'lib' => '{% macro m() %}{% endmacro %}']);
            self::fail('no compilation error');
        } catch (CompilationException $e) {
            self::assertSame(7019, $e->getCode());
            self::assertSame('lib', $e->subject);
        }
    }

    /** What a branch knows of the conditions before it does not grow with their number: with all of them, these 4,000 branches took 400 MB. */
    #[Test]
    #[Group('fail-closed')]
    public function theMemoryForTheBranchesOfAConditionGrowsWithTheirNumber(): void
    {
        $used = [];

        foreach ([1_000, 4_000] as $branches) {
            $source = '{% if a %}x' . implode('', array_map(static fn(int $i): string => "{% elseif b == {$i} %}x", range(1, $branches))) . '{% endif %}';
            $before = memory_get_usage();
            memory_reset_peak_usage();
            self::compile(['main' => $source]);

            $used[] = memory_get_peak_usage() - $before;
        }

        self::assertLessThan(6.0, $used[1] / $used[0]);
    }

    /** @return iterable<string, array{0: string}> */
    public static function misplacedParent(): iterable
    {
        yield 'after text'  => ['"a" ~ parent()'];
        yield 'before text' => ['parent() ~ "a"'];
    }

    #[Test]
    #[DataProvider('misplacedParent')]
    public function parentMustStandAlone(string $expression): void
    {
        try {
            self::compile([
                'main' => '{% extends "base" %}{% block b %}{{ ' . $expression . ' }}{% endblock %}',
                'base' => '{% block b %}p{% endblock %}',
            ]);
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame(7014, $e->getCode());
            self::assertSame($expression, $e->subject);
        }
    }

    #[Test]
    public function optimisationIsOnByDefault(): void
    {
        self::assertStringNotContainsString('1 + 2', self::compile(['main' => '{{ 1 + 2 }}'])->compiledCode);
        self::assertStringContainsString('1 + 2', self::compile(['main' => '{{ 1 + 2 }}'], optimize: false)->compiledCode);
    }

    /** @param array<string, string> $templates */
    private static function render(array $templates): string
    {
        return (new TemplateEngine(new ArrayLoader($templates)))->render('main')->output;
    }

    /** @return iterable<string, array{0: array<string, string>, 1: string}> */
    public static function imports(): iterable
    {
        yield 'two aliases' => [[
            'main' => '{% import "a" as x %}{% import "b" as y %}{{ x.m() }}{{ y.m() }}',
            'a'    => '{% macro m() %}A{% endmacro %}',
            'b'    => '{% macro m() %}B{% endmacro %}',
        ], 'AB'];
        yield 'two from imports with same-named helpers' => [[
            'main' => '{% from "lib1" import a %}{% from "lib2" import b %}{{ a() }}{{ b() }}',
            'lib1' => '{% macro a() %}{{ h() }}{% endmacro %}{% macro h() %}H1{% endmacro %}',
            'lib2' => '{% macro b() %}{{ h() }}{% endmacro %}{% macro h() %}H2{% endmacro %}',
        ], 'H1H2'];
        yield 'a library re-exporting an import' => [[
            'main' => '{% import "lib1" as l %}{% macro c() %}MAIN{% endmacro %}{{ l.a() }}',
            'lib1' => '{% import "lib2" as h %}{% macro a() %}{{ h.b() }}{% endmacro %}',
            'lib2' => '{% macro b() %}[{{ c() }}]{% endmacro %}{% macro c() %}C2{% endmacro %}',
        ], '[C2]'];
    }

    /** @param array<string, string> $templates */
    #[Test]
    #[DataProvider('imports')]
    public function importedMacrosResolveTheirSiblingsInTheirOwnLibrary(array $templates, string $output): void
    {
        self::assertSame($output, self::render($templates));
    }

    /** @return iterable<string, array{0: FormatType, 1: bool}> */
    public static function formats(): iterable
    {
        yield 'html'     => [FormatType::Html, true];
        yield 'email'    => [FormatType::Email, true];
        yield 'json'     => [FormatType::Json, false];
        yield 'text'     => [FormatType::Text, false];
        yield 'markdown' => [FormatType::Markdown, false];
        yield 'rss'      => [FormatType::Rss, false];
        yield 'atom'     => [FormatType::Atom, false];
    }

    #[Test]
    #[DataProvider('formats')]
    public function everyFormatCompilesAndOnlyMarkupCollapsesBlankLines(FormatType $format, bool $collapsed): void
    {
        self::assertTrue((new TemplateCompiler())->supportsFormat($format));

        $result = self::compile(['main' => "{{ a }}\n\t\t\n{{ b }}"], format: $format);

        self::assertSame($format, $result->format);
        self::assertSame(!$collapsed, str_contains($result->compiledCode, "'\n\t\t\n'"));
        self::assertSame($collapsed, str_contains($result->compiledCode, "echo '\n';"));
    }
}
