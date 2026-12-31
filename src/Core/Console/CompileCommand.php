<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Console;

use KaririCode\Template\Contract\Compiler;
use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Contract\TemplateCatalog;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Loader\CachedLoader;
use KaririCode\Template\Core\Parser\TemplateParser;
use KaririCode\Template\Core\Renderer\CompiledDirectory;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\TemplateException;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * CLI command `template:compile` — compiles every discoverable template and
 * reports each failure with its TM_70xx code.
 *
 * Intended as a CI / deploy gate: a syntax error, an unknown filter or a
 * missing parent layout fails the build instead of the first request.
 * Each process keeps its compiled templates in memory, so this command
 * validates templates and warms nothing for the web workers.
 *
 * Options: --format=<fmt> overrides each template's own format; --verbose
 * lists every compiled template. --sandbox enforces the configured security policy;
 * --check-compiled-directory checks (and creates when missing) the directory used
 * for compiled files. --diagnostics reports ignored legacy tag-header syntax. Exit code 0 when all checks pass, 1 otherwise.
 *
 * Preconditions: the loader must implement TemplateCatalog so that templates can be
 * enumerated.
 *
 * Thread-safety: no state of its own; the compiler and loader set the limit.
 *
 * Side effects: reads every template through the loader and writes one line per template
 * to the output closure (STDOUT/STDERR by default); optionally creates the compiled directory.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\Core\Console\CompileCommand;
 * use KaririCode\Template\Core\Extension\ExtensionRegistry;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 *
 * $loader = new ArrayLoader(['invoice' => 'Total: {{ total }}', 'receipt' => '{{ total|money }}']);
 * $lines = [];
 * $command = new CompileCommand(
 *     new TemplateCompiler(loader: $loader, extensions: new ExtensionRegistry()),
 *     $loader,
 *     static function (string $line, bool $isError) use (&$lines): void {
 *         $lines[] = $line;
 *     },
 * );
 *
 * assert($command->run() === 1);   // `money` is not a registered filter
 * assert(end($lines) === 'Compiled: 1  Errors: 1');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — CLI adapter over the Compiler port.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): exit code 1 when any template fails, each failure with its TM code.
 *
 * References: ADR-007; SPEC-001 §3.
 *
 * @see \KaririCode\Template\Core\Compiler\TemplateCompiler
 *
 * @api
 */
final class CompileCommand
{
    /** @var \Closure(string, bool): void */
    private readonly \Closure $output;

    /** @param (\Closure(string, bool): void)|null $output receives (line, isError); defaults to STDOUT/STDERR */
    public function __construct(
        private readonly Compiler $compiler,
        private readonly Loader $loader,
        ?\Closure $output = null,
        private readonly EngineOptions $engineOptions = new EngineOptions(),
    ) {
        $this->output = $output ?? static function (string $line, bool $isError): void {
            fwrite($isError ? STDERR : STDOUT, $line . PHP_EOL);
        };
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return int exit code (0 = success, 1 = errors)
     */
    public function run(array $options = []): int
    {
        /** @var mixed $option Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $option   = $options['--format'] ?? null;
        $format   = is_string($option) ? FormatType::tryFrom($option) : null;

        if ($option !== null && $format === null) {
            $this->writeln('  ✗ unsupported --format (expected html, email, json, text, markdown, rss or atom)', isError: true);

            return 1;
        }

        $this->writeln('KaririCode\\Template — compile check');
        $this->writeln(str_repeat('─', 50));

        [$compiled, $errors] = $this->compileAll($options, $format);

        $this->writeln(str_repeat('─', 50));
        $this->writeln("Compiled: {$compiled}  Errors: {$errors}");

        return $errors > 0 ? 1 : 0;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{int, int} successful templates and errors
     */
    private function compileAll(array $options, ?FormatType $format): array
    {
        $errors = 0;
        $compiled = 0;

        if ((bool) ($options['--check-compiled-directory'] ?? false) && !$this->checkCompiledDirectory()) {
            ++$errors;
        }

        foreach ($this->discoverTemplates() as $name) {
            if ($this->compileOne(name: $name, format: $format, options: $options)) {
                ++$compiled;
            } else {
                ++$errors;
            }
        }

        return [$compiled, $errors];
    }

    /**
     * Compiles one template, reporting a failure instead of throwing it; true when it compiled.
     * @param array<string, mixed> $options
     */
    private function compileOne(string $name, ?FormatType $format, array $options): bool
    {
        try {
            $source = $this->loader->load(TemplateName::of($name));

            if ($format !== null && $format !== $source->format) {
                $source = new TemplateSource(name: $source->name, content: $source->content, format: $format, path: $source->path);
            }

            if ((bool) ($options['--diagnostics'] ?? false)) {
                $this->reportDiagnostics($source);
            }

            $compiled = $this->compiler->compile($source);

            if ((bool) ($options['--sandbox'] ?? false)) {
                $this->engineOptions->securityPolicy->enforce($compiled);
            }

            if ((bool) ($options['--verbose'] ?? false)) {
                $this->writeln("  ✓ {$name}");
            }
        } catch (\Throwable $exception) {
            $this->writeln("  ✗ {$name}: {$exception->getMessage()}", isError: true);

            return false;
        }

        return true;
    }

    /** Reports independent compatibility warnings without changing the exit status. */
    private function reportDiagnostics(TemplateSource $source): void
    {
        foreach ((new SyntaxDiagnostics())->inspect($source->content) as [$line, $message]) {
            $this->writeln("  ! {$source->name->value}: line {$line}: {$message}");
        }

        if (!in_array($source->format, [FormatType::Html, FormatType::Email], true)) {
            return;
        }

        try {
            $visitor = new MarkupDiagnostics();
            $visitor->visit((new TemplateParser())->parse($source->content));
            foreach ($visitor->warnings() as [$line, $message]) {
                $this->writeln("  ! {$source->name->value}: line {$line}: {$message}");
            }
        } catch (TemplateException) {
            // The compiler reports the original coded error.
        }
    }

    /** Check the same directory the renderer uses, without executing a template. */
    private function checkCompiledDirectory(): bool
    {
        try {
            (new CompiledDirectory($this->engineOptions->compiledDirectory))->path();
        } catch (\Throwable $exception) {
            $this->writeln("  ✗ compiled directory: {$exception->getMessage()}", isError: true);

            return false;
        }

        return true;
    }

    /** @return iterable<string> */
    private function discoverTemplates(): iterable
    {
        $loader = $this->loader instanceof CachedLoader ? $this->loader->inner : $this->loader;

        if ($loader instanceof TemplateCatalog) {
            yield from $loader->names();
        }
    }

    private function writeln(string $message, bool $isError = false): void
    {
        ($this->output)($message, $isError);
    }
}
