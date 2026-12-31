<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Core\Console\CompileCommand;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Security\DefaultSecurityPolicy;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Loader\CachedLoader;
use KaririCode\Template\Core\Loader\FileLoader;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConsoleCommandsTest extends TestCase
{
    private string $dir = '';

    /** @var list<string> */
    private array $lines = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kc-cli-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/layout.json', '{"page": {% block body %}null{% endblock %}}');
        file_put_contents($this->dir . '/page.json', '{% extends "layout" %}{% block body %}{{ title }}{% endblock %}');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    private function command(?Loader $loader = null, ?EngineOptions $options = null): CompileCommand
    {
        $engine = new TemplateEngine($loader ?? new FileLoader([$this->dir], '.json', FormatType::Json), $options ?? new EngineOptions());

        return new CompileCommand($engine->compiler, $engine->loader, function (string $line, bool $isError): void {
            $this->lines[] = ($isError ? 'ERR ' : '') . $line;
        }, $engine->options);
    }

    #[Test]
    public function compatibilityDiagnosticsReportAllIgnoredHeadersWithoutChangingExitStatus(): void
    {
        $loader = new ArrayLoader([
            'plain' => 'ok',
            'legacy' => "{% if visible %}yes{% else if other %}no{% endif extra %}\n"
                . '{% for k v in items %}{{ v }}{% endfor %}'
                . '{% include "plain" with {} with {} only extra %}'
                . '{% macro x(a, a) extra %}{{ a }}{% endmacro %}'
                . '{% block example %}text{% endblock unrelated %}',
        ]);

        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        $warnings = array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! ')));
        self::assertCount(8, $warnings);
        self::assertContains('  ! legacy: line 1: Ignored text after else', $warnings);
        self::assertContains('  ! legacy: line 2: Missing comma between for variables', $warnings);
        self::assertContains('Compiled: 2  Errors: 0', $this->lines);
    }

    #[Test]
    public function compatibilityDiagnosticsIgnoreCommentsAndValidNestedHeaders(): void
    {
        $loader = new ArrayLoader([
            'plain' => 'ok',
            'valid' => '{# {% else extra %} #}{% verbatim %}{% endif extra %}{% endverbatim %}'
                . '{% for k, v in items %}{{ v }}{% endfor %}'
                . '{% include "plain" with {only: true} only %}'
                . '{% macro x(a, b = [1, 2]) %}{{ a }}{% endmacro %}'
                . '{% block example %}text{% endblock example %}',
        ]);
        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        self::assertSame([], array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! '))));
    }

    #[Test]
    public function compatibilityDiagnosticsDistinguishLiteralHashScopes(): void
    {
        $loader = new ArrayLoader(['hashes' => '{{ {a: 1, a: 2, child: {a: 3}} }} {{ [x: 1, x: 2] }} {{ {a: 1, nested: {a: 2}} }}']);
        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        $warnings = array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! ')));
        self::assertSame(array_fill(0, 2, '  ! hashes: line 1: Repeated literal hash key'), $warnings);
    }

    #[Test]
    public function independentOutputErrorsAreReportedTogetherWithoutRecoveryInTheCompiler(): void
    {
        $loader = new ArrayLoader(['broken' => "{{ 1 + }}\n{{ }}\n{{ 2 * }}"]);
        self::assertSame(1, $this->command($loader)->run(['--diagnostics' => true]));
        $warnings = array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! broken:')));
        self::assertCount(3, $warnings);
        foreach ($warnings as $index => $warning) {
            self::assertStringContainsString('line ' . ($index + 1) . ': [TM_', $warning);
        }
        self::assertContains('Compiled: 0  Errors: 1', $this->lines);
    }

    #[Test]
    public function diagnosticsPreserveEarlierErrorsWhenTheLexerCannotFinish(): void
    {
        $loader = new ArrayLoader(['broken' => "{{ 1 + }}\n{{ }}\n{{ unfinished", 'plain' => 'ok']);
        self::assertSame(1, $this->command($loader)->run(['--diagnostics' => true]));
        $warnings = array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! broken:')));
        self::assertCount(2, $warnings);
        self::assertStringContainsString('line 1: [TM_', $warnings[0]);
        self::assertStringContainsString('line 2: [TM_', $warnings[1]);
        self::assertCount(1, array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, 'ERR   ✗ broken: [TM_7010]')));
        self::assertContains('Compiled: 1  Errors: 1', $this->lines);
    }

    #[Test]
    public function independentOutputDiagnosticsDeferInheritanceAndMacroResolution(): void
    {
        $loader = new ArrayLoader([
            'layout' => '{% block main %}original{% endblock %}',
            'child' => '{% extends "layout" %}{% block main %}{{ parent() }}{% endblock %}',
            'macro' => '{% macro m() %}ok{% endmacro %}{{ _self.m() }}',
            'plain' => '{{ "parent()" }} {{ value|upper }}',
        ]);
        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        self::assertSame([], array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! '))));
    }

    #[Test]
    public function markupDiagnosticsWarnAboutIndependentLiteralFragments(): void
    {
        $loader = new ArrayLoader([
            'partial' => '<div>',
            'attribute' => 't:class="active"',
            'macro' => '{% macro m() %}<section>{% endmacro %}',
            'capture' => '{% set part %}<span>{% endset %}',
            'valid' => '<div title="t:if=none"><br><!-- <div> --><script>const x = "<b>";</script></div>',
        ]);
        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        $warnings = array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! ')));
        self::assertCount(4, $warnings);
        self::assertContains('  ! partial: line 1: Fragment opens an element without closing it', $warnings);
        self::assertContains('  ! attribute: line 1: Fragment contains a directive outside a tag', $warnings);
        self::assertContains('  ! macro: line 1: Fragment opens an element without closing it', $warnings);
        self::assertContains('  ! capture: line 1: Fragment opens an element without closing it', $warnings);
    }

    #[Test]
    public function markupDiagnosticsWarnConservativelyAroundOpaqueOutput(): void
    {
        $loader = new ArrayLoader([
            'macro' => '{% macro m(name) %}<section>{{ name }}{% endmacro %}',
            'capture' => '{% set part %}t:class="active" {{ value }}{% endset %}',
            'valid' => '<section title="{{ title }}">{{ name }}</section>',
        ]);
        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        $warnings = array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! ')));
        self::assertCount(2, $warnings);
        self::assertContains('  ! macro: line 1: Dynamic fragment may open an element without closing it', $warnings);
        self::assertContains('  ! capture: line 1: Dynamic fragment may contain a directive outside a tag', $warnings);
    }

    #[Test]
    public function markupDiagnosticsDoNotClassifyNonHtmlOrUnresolvedControlFlow(): void
    {
        $loader = new ArrayLoader(['plain' => '<div> t:if="active"'], FormatType::Text);
        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        self::assertSame([], array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! '))));

        $this->lines = [];
        $loader = new ArrayLoader(['dynamic' => '{% if active %}<div>{% endif %}{% if active %}</div>{% endif %}']);
        self::assertSame(0, $this->command($loader)->run(['--diagnostics' => true]));
        self::assertSame([], array_values(array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, '  ! '))));
    }

    #[Test]
    public function sandboxCheckUsesTheConfiguredPolicyWithoutRendering(): void
    {
        $loader = new ArrayLoader(['plain' => 'ok', 'conditional' => '{% if visible %}yes{% endif %}']);
        $options = new EngineOptions(securityPolicy: new DefaultSecurityPolicy(allowedTags: []));
        self::assertSame(0, $this->command($loader, $options)->run());

        $this->lines = [];
        self::assertSame(1, $this->command($loader, $options)->run(['--sandbox' => true]));
        self::assertContains('Compiled: 1  Errors: 1', $this->lines);
        self::assertCount(1, array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, 'ERR   ✗ conditional: [TM_7033]')));
    }

    #[Test]
    public function compiledDirectoryCheckUsesTheConfiguredDirectory(): void
    {
        $loader = new ArrayLoader(['plain' => 'ok']);
        $options = new EngineOptions(compiledDirectory: $this->dir . '/layout.json');
        self::assertSame(0, $this->command($loader, $options)->run());

        $this->lines = [];
        self::assertSame(1, $this->command($loader, $options)->run(['--check-compiled-directory' => true]));
        self::assertContains('Compiled: 1  Errors: 1', $this->lines);
        self::assertCount(1, array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, 'ERR   ✗ compiled directory: [TM_7061]')));
    }

    #[Test]
    public function compiledDirectoryCheckCreatesThePrivateDirectoryWhenMissing(): void
    {
        $path = $this->dir . '/compiled';
        $options = new EngineOptions(compiledDirectory: $path);

        try {
            self::assertSame(0, $this->command(new ArrayLoader(['plain' => 'ok']), $options)->run(['--check-compiled-directory' => true]));
            self::assertDirectoryExists($path);
        } finally {
            if (is_dir($path)) {
                rmdir($path);
            }
        }
    }

    #[Test]
    public function compileSucceedsUsingEachTemplatesOwnFormat(): void
    {
        self::assertSame(0, $this->command()->run(['--verbose' => true]));
        self::assertContains('Compiled: 2  Errors: 0', $this->lines);
    }

    #[Test]
    public function theReportNamesEachCompiledTemplateOnlyWhenAsked(): void
    {
        $loader = new ArrayLoader(['layout' => 'A', 'page' => '{{ title }}']);
        $rule   = str_repeat('─', 50);

        self::assertSame(0, $this->command($loader)->run());
        self::assertSame(['KaririCode\Template — compile check', $rule, $rule, 'Compiled: 2  Errors: 0'], $this->lines);

        $this->lines = [];

        self::assertSame(0, $this->command($loader)->run(['--verbose' => true]));
        self::assertSame(['KaririCode\Template — compile check', $rule, '  ✓ layout', '  ✓ page', $rule, 'Compiled: 2  Errors: 0'], $this->lines);
    }

    #[Test]
    public function theFormatOptionReplacesTheFormatOfEveryTemplate(): void
    {
        $loader = new ArrayLoader(['plain' => '{{ title }}', 'quoted' => '<script>let s = "{{ title }}";</script>'], FormatType::Text);

        self::assertSame(0, $this->command($loader)->run(['--format' => 'text']));
        self::assertSame(0, $this->command($loader)->run(['--format' => 'markdown']));

        $this->lines = [];

        self::assertSame(1, $this->command($loader)->run(['--format' => 'html', '--verbose' => true]));
        self::assertContains('  ✓ plain', $this->lines);
        self::assertContains('Compiled: 1  Errors: 1', $this->lines);
        self::assertCount(1, array_filter($this->lines, static fn(string $line): bool => str_starts_with($line, 'ERR   ✗ quoted: [TM_7070] ')));
    }

    #[Test]
    public function theTemplatesOfACachedLoaderAreThoseOfTheLoaderInsideIt(): void
    {
        self::assertSame(0, $this->command(new CachedLoader(new ArrayLoader(['a' => 'A', 'b' => 'B'])))->run());
        self::assertContains('Compiled: 2  Errors: 0', $this->lines);
    }

    #[Test]
    public function aLoaderWithoutACatalogHasNothingToCheck(): void
    {
        $loader = new class implements Loader {
            public function load(TemplateName $name): TemplateSource
            {
                return TemplateSource::fromString($name->value, '{{ broken');
            }

            public function exists(TemplateName $name): bool
            {
                return true;
            }

            public function cacheKey(TemplateName $name): string
            {
                return $this->load($name)->cacheKey;
            }
        };

        self::assertSame(0, $this->command($loader)->run());
        self::assertContains('Compiled: 0  Errors: 0', $this->lines);
    }

    #[Test]
    public function withoutAWriterFailuresGoToTheErrorStream(): void
    {
        $code = 'require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
            . '$engine = new ' . TemplateEngine::class . '(new ' . ArrayLoader::class . '(["good" => "{{ a }}", "bad" => "{{ a|nope }}"]));'
            . 'exit((new ' . CompileCommand::class . '($engine->compiler, $engine->loader))->run(["--verbose" => true]));';
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>' . escapeshellarg($this->dir . '/errors.log'), $output, $status);

        self::assertSame(1, $status);
        self::assertContains('  ✓ good', $output);
        self::assertContains('Compiled: 1  Errors: 1', $output);
        self::assertStringNotContainsString('bad', implode("\n", $output));
        self::assertStringContainsString('  ✗ bad: [TM_7017] Unknown filter at line 1 in "bad"', (string) file_get_contents($this->dir . '/errors.log'));
    }

    #[Test]
    public function compileFailsTheBuildWithCodedErrors(): void
    {
        file_put_contents($this->dir . '/broken.json', '{{ title|nosuchfilter }}');

        self::assertSame(1, $this->command()->run());
        self::assertNotEmpty(array_filter($this->lines, static fn(string $l): bool => str_starts_with($l, 'ERR') && str_contains($l, 'TM_7017')));
    }

    #[Test]
    public function anUnsupportedFormatOptionFailsWithoutEchoingIt(): void
    {
        self::assertSame(1, $this->command()->run(['--format' => 'yaml<script>']));
        self::assertNotEmpty(array_filter($this->lines, static fn(string $l): bool => str_contains($l, 'unsupported --format')));
        self::assertEmpty(array_filter($this->lines, static fn(string $l): bool => str_contains($l, 'yaml')));
    }
}
