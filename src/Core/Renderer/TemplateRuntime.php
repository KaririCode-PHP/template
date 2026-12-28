<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Exception\CompiledFileException;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\TemplateException;
use KaririCode\Template\ValueObject\CompilationResult;

/**
 * Executes compiled template code in an isolated closure scope.
 *
 * CompiledFiles writes the code to a file, verifies it and includes it; the
 * file is a function, and what follows is all it sees.
 *
 * The only variables visible to compiled code are:
 *   $__ctx        caller context merged over extension globals
 *   $__globals    extension globals (macros and `only` includes start here)
 *   $__filters    filter callables        $__fns  function callables
 *   $__components ComponentRegistry       $__includer  include resolver
 *   $__access     null-safe member access over arrays, ArrayAccess, objects
 *
 * Output buffering is unwound to its original level on any failure, so a
 * throwing template never leaks partial output or open buffers. Coded
 * TemplateExceptions (components, nested includes, sandbox, a refused
 * directory) propagate
 * unchanged; any other throwable is wrapped as RenderException TM_7020.
 *
 * Preconditions: the compiled code must come from TemplateCompiler, because it runs.
 *
 * Thread-safety: keeps compiled templates in memory; one instance per thread.
 *
 * Side effects: writes compiled PHP to files in the compiled directory (ADR-013), includes
 * them, and calls the registered filters, functions and include resolver under output
 * buffering.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\Core\Component\ComponentRegistry;
 * use KaririCode\Template\Core\Context\TemplateContext;
 * use KaririCode\Template\Core\Extension\CoreExtension;
 * use KaririCode\Template\Core\Extension\ExtensionRegistry;
 * use KaririCode\Template\Core\Renderer\TemplateRuntime;
 * use KaririCode\Template\ValueObject\TemplateSource;
 *
 * $extensions = new ExtensionRegistry();
 * $extensions->register(new CoreExtension());
 * $runtime = new TemplateRuntime($extensions, new ComponentRegistry());
 * $compiled = (new TemplateCompiler(extensions: $extensions))->compile(
 *     TemplateSource::fromString('hello', 'Hi {{ name|upper }}'),
 * );
 *
 * assert($runtime->execute($compiled, TemplateContext::of(['name' => 'Ana'])) === 'Hi ANA');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — the caller's context is copied into the closure, never mutated.
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): single execution path shared by every Renderer.
 *
 * References: ADR-013; SPEC-001 §4.3.
 *
 * @see https://www.php.net/manual/en/function.ob-get-level.php
 *
 * @api
 */
final class TemplateRuntime
{
    private CompiledFiles $files;

    /** @param (\Closure(string, array<string, mixed>, bool): string)|null $includeResolver */
    public function __construct(
        private readonly ExtensionRegistry $extensions,
        private readonly ComponentRegistry $components,
        private readonly MemberAccess $access = MemberAccess::Full,
        private readonly ?\Closure $includeResolver = null,
    ) {
        $this->files = new CompiledFiles(new CompiledDirectory());
    }

    /**
     * Copy that keeps compiled PHP in $directory; null is a private directory
     * under the system temporary directory.
     */
    public function withCompiledDirectory(?string $directory): self
    {
        $copy        = clone $this;
        $copy->files = new CompiledFiles(new CompiledDirectory($directory));

        return $copy;
    }

    /**
     * @throws RenderException       when the template fails
     * @throws CompiledFileException when its file cannot be written or its directory is not private
     */
    public function execute(CompilationResult $compiled, TemplateContext $context): string
    {
        $globals = $this->extensions->globals;
        $level   = ob_get_level();
        ob_start();

        try {
            $this->files->template($compiled)(
                [...$globals, ...$context->variables],
                $globals,
                $this->extensions->filters,
                $this->extensions->functions,
                $this->components,
                $this->includer(),
                $this->accessor(),
            );

            return (string) ob_get_clean();
        } catch (\Throwable $exception) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            if ($exception instanceof TemplateException) {
                throw $exception;
            }

            throw RenderException::executionFailed($compiled->templateName, $exception);
        }
    }

    private function includer(): \Closure
    {
        $resolver = $this->includeResolver;

        return static function (string $name, array $context, bool $ignoreMissing = false) use ($resolver): string {
            /** @var array<string, mixed> $context a closure's array parameter has no key type the analysers can read (E-077) */
            return $resolver !== null ? $resolver($name, $context, $ignoreMissing) : throw RenderException::includeUnavailable($name);
        };
    }

    private function accessor(): \Closure
    {
        $access = $this->access;

        return static function (mixed $base, array $path, array $calls = []) use ($access): mixed {
            /** @var mixed $segment Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
            foreach ($path as $index => $segment) {
                if ($base === null) {
                    return null;
                }

                $name = self::segmentName($segment);

                if (isset($calls[$index])) {
                    $callable = $access !== MemberAccess::PropertiesOnly && is_object($base) && is_callable([$base, $name]);
                    /**
                     * Dynamic member access is the purpose of this accessor; the name comes from
                     * the compiled template and, in the sandbox, from the policy's allow-list.
                     *
                     * @psalm-suppress MixedMethodCall Psalm cannot type a method called by a name known only at runtime (E-077)
                     * @var mixed $base Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077)
                     */
                    $base     = $callable ? $base->{$name}(...(array) $calls[$index]) : null;

                    continue;
                }

                /** @var mixed $base Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
                $base = self::member(base: $base, segment: $segment, access: $access);
            }

            return $base;
        };
    }

    /** One `.segment` / `[segment]` step over arrays, ArrayAccess and object properties. */
    private static function member(mixed $base, mixed $segment, MemberAccess $access): mixed
    {
        $name = self::segmentName($segment);
        $key  = is_int($segment) ? $segment : $name;

        return match (true) {
            is_array($base)                => $base[$key] ?? null,
            $base instanceof \ArrayAccess  => $base->offsetExists($key) ? $base[$key] : null,
            !is_object($base)              => null,
            isset($base->{$name})          => $base->{$name},
            $access === MemberAccess::Full => self::callGetter($base, $name),
            default                        => null,
        };
    }

    private static function segmentName(mixed $segment): string
    {
        return is_scalar($segment) || $segment instanceof \Stringable ? (string) $segment : '';
    }

    /** Twig-compatible getter fallback: name(), getName(), isName(), hasName(). */
    private static function callGetter(object $object, string $name): mixed
    {
        foreach ([$name, 'get' . ucfirst($name), 'is' . ucfirst($name), 'has' . ucfirst($name)] as $method) {
            if (is_callable([$object, $method])) {
                return $object->{$method}();
            }
        }

        return null;
    }
}
