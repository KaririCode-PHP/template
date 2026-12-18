<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\TemplateException;
use KaririCode\Template\ValueObject\CompilationResult;

/**
 * Executes compiled template code in an isolated closure scope.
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
 * TemplateExceptions (components, nested includes, sandbox) propagate
 * unchanged; any other throwable is wrapped as RenderException TM_7020.
 *
 * Preconditions: the compiled code must come from TemplateCompiler, because it is
 * evaluated.
 *
 * Side effects: evaluates compiled PHP with eval() under output buffering and calls the
 * registered filters, functions and include resolver.
 *
 * Example:
 *
 *     $html = $runtime->execute($compiled, TemplateContext::of(['name' => 'Ana']));
 *
 * ARFA 1.3 P1: Immutable State Transformation — the caller's context is copied into the closure, never mutated.
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): single execution path shared by every Renderer.
 *
 * @see https://www.php.net/manual/en/function.ob-get-level.php
 *
 * @api
 */
final class TemplateRuntime
{
    /** @param (\Closure(string, array<string, mixed>, bool): string)|null $includeResolver */
    public function __construct(
        private readonly ExtensionRegistry $extensions,
        private readonly ComponentRegistry $components,
        private readonly MemberAccess $access = MemberAccess::Full,
        private readonly ?\Closure $includeResolver = null,
    ) {}

    /** @throws RenderException */
    public function execute(CompilationResult $compiled, TemplateContext $context): string
    {
        $globals = $this->extensions->globals;
        $run     = static function (
            string $__code,
            array $__ctx,
            array $__globals,
            array $__filters,
            array $__fns,
            ComponentRegistry $__components,
            \Closure $__includer,
            \Closure $__access,
        ): void {
            eval('?>' . $__code);
        };

        $level = ob_get_level();
        ob_start();

        try {
            $run(
                $compiled->compiledCode,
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
