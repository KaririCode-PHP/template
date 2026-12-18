<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Console;

use KaririCode\Template\Contract\Compiler;
use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Contract\TemplateCatalog;
use KaririCode\Template\Core\Loader\CachedLoader;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * CLI command `template:compile` — compiles every discoverable template and
 * reports each failure with its TM_70xx code.
 *
 * Intended as a CI / deploy gate: a syntax error, an unknown filter or a
 * missing parent layout fails the build instead of the first request.
 * V4.0 keeps compiled templates in memory per process, so this command
 * validates templates but does not warm a shared cache (a persistent,
 * OPcache-backed compiled cache is a V4.1 roadmap item).
 *
 * Options: --format=<fmt> overrides each template's own format; --verbose
 * lists every compiled template. Exit code 0 when all compile, 1 otherwise.
 *
 * Preconditions: the loader must implement TemplateCatalog so that templates can be
 * enumerated.
 *
 * Side effects: reads every template through the loader and writes one line per template
 * to the output closure (STDOUT/STDERR by default).
 *
 * Example:
 *
 *     $command = new CompileCommand($engine->compiler, $engine->loader);
 *     exit($command->run(['--verbose' => true]));
 *
 * ARFA 1.3 P4: Protocol Agnosticism — CLI adapter over the Compiler port.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): exit code 1 when any template fails, each failure with its TM code.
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
        $verbose  = (bool) ($options['--verbose'] ?? false);
        $errors   = 0;
        $compiled = 0;

        if ($option !== null && $format === null) {
            $this->writeln('  ✗ unsupported --format (expected html, email, json, text, markdown, rss or atom)', isError: true);

            return 1;
        }

        $this->writeln('KaririCode\\Template — compile check');
        $this->writeln(str_repeat('─', 50));

        foreach ($this->discoverTemplates() as $name) {
            if ($this->compileOne(name: $name, format: $format, verbose: $verbose)) {
                ++$compiled;
            } else {
                ++$errors;
            }
        }

        $this->writeln(str_repeat('─', 50));
        $this->writeln("Compiled: {$compiled}  Errors: {$errors}");

        return $errors > 0 ? 1 : 0;
    }

    /** Compiles one template, reporting a failure instead of throwing it; true when it compiled. */
    private function compileOne(string $name, ?FormatType $format, bool $verbose): bool
    {
        try {
            $source = $this->loader->load(TemplateName::of($name));

            if ($format !== null && $format !== $source->format) {
                $source = new TemplateSource(name: $source->name, content: $source->content, format: $format, path: $source->path);
            }

            $this->compiler->compile($source);

            if ($verbose) {
                $this->writeln("  ✓ {$name}");
            }
        } catch (\Throwable $exception) {
            $this->writeln("  ✗ {$name}: {$exception->getMessage()}", isError: true);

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
