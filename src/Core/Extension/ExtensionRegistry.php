<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Extension;

use KaririCode\Template\Contract\Extension;
use KaririCode\Template\Exception\ExtensionException;

/**
 * Registry of named extensions providing filters, functions, and globals.
 *
 * Extensions are registered once and apply to all renders in the engine.
 * Duplicate registration (same getName()) throws ExtensionException.
 *
 * Preconditions: names are unique per registry (TM_7040); register before compiling
 * templates that use them.
 *
 * Thread-safety: mutable; register at boot, one registry per thread.
 *
 * Side effects: register(), addFilter() and addFunction() mutate the registry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Extension\CoreExtension;
 * use KaririCode\Template\Core\Extension\ExtensionRegistry;
 *
 * $registry = new ExtensionRegistry();
 * $registry->register(new CoreExtension());
 * $registry->addFilter('brl', static fn(int $cents): string
 *     => 'R$ ' . number_format($cents / 100, 2, ',', '.'));
 *
 * assert($registry->hasFilter('upper'));
 * assert(($registry->filter('brl'))(123450) === 'R$ 1.234,50');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — one registry serves every output format.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): names validated at compile time (TM_7017, TM_7018).
 *
 * References: ADR-008; SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Expression\ExpressionCompiler
 *
 * @api
 */
final class ExtensionRegistry
{
    /** @var array<string, Extension> */
    private array $extensions = [];

    /** @var array<string, callable> */
    public private(set) array $filters = [];

    /** @var array<string, callable> */
    public private(set) array $functions = [];

    /** @var array<string, mixed> */
    public private(set) array $globals = [];

    public function register(Extension $extension): void
    {
        $name = $extension->name;

        if (isset($this->extensions[$name])) {
            throw ExtensionException::alreadyRegistered($name);
        }

        $this->extensions[$name] = $extension;
        $this->filters           = [...$this->filters, ...$extension->filters];
        $this->functions         = [...$this->functions, ...$extension->functions];
        $this->globals           = [...$this->globals, ...$extension->globals];
    }

    public function addFilter(string $name, callable $filter): void
    {
        $this->filters[$name] = $filter;
    }

    public function addFunction(string $name, callable $fn): void
    {
        $this->functions[$name] = $fn;
    }

    public function hasFilter(string $name): bool
    {
        return isset($this->filters[$name]);
    }

    public function hasFunction(string $name): bool
    {
        return isset($this->functions[$name]);
    }

    public function filter(string $name): callable
    {
        if (!isset($this->filters[$name])) {
            throw ExtensionException::filterNotFound($name);
        }

        return $this->filters[$name];
    }

    public function fn(string $name): callable
    {
        if (!isset($this->functions[$name])) {
            throw ExtensionException::functionNotFound($name);
        }

        return $this->functions[$name];
    }

}
