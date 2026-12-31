<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\TemplateException;
use KaririCode\Template\ValueObject\RenderResult;
use KaririCode\Template\ValueObject\TemplateName;

/**
 * Core template engine. Orchestrates the full compile → cache → render pipeline.
 *
 * The engine is the primary entry point. All methods are protocol-agnostic (P4
 * Preconditions: template names follow TemplateName rules and formats are FormatType
 * cases.
 *
 * Thread-safety: an interface; TemplateEngine is mutable, so use one per
 * thread.
 *
 * Side effects: rendering may dispatch PSR-14 events, write PSR-3 log entries, cache
 * compiled templates in memory and write their PHP to files, which it runs.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['welcome' => 'Hello, {{ name }}!']));
 *
 * assert($engine->exists('welcome'));
 * assert($engine->render('welcome', ['name' => 'Ana'])->output === 'Hello, Ana!');
 * $chunks = $engine->stream('welcome', ['name' => 'Bo'], 4);
 * assert(implode('', iterator_to_array($chunks)) === 'Hello, Bo!');
 * ```
 *
 * ARFA 1.3): the same engine instance renders HTML, JSON, Email, and Text.
 *
 * ARFA 1.3 P4: Protocol Agnosticism — loaders, renderers and bridges are adapters behind this port.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * References: ADR-009; SPEC-001 §2.
 *
 * @see \KaririCode\Template\Core\TemplateEngine
 *
 * @api
 */
interface Engine
{
    /**
     * Render synchronously and return the full output string.
     *
     * @param array<string, mixed> $context Template variables
     *
     * @throws TemplateException when loading, compiling or rendering fails, including CompiledFileException (TM_7061)
     */
    public function render(string|TemplateName $name, array $context = [], ?FormatType $format = null): RenderResult;

    /**
     * Render as a generator, yielding UTF-8 string chunks.
     *
     * The template executes once and its output is yielded in `$chunkSize`
     * pieces for progressive flushing. Memory is O(output size); incremental
     * execution (O(1) memory) is a V4.1 roadmap item.
     *
     * @param array<string, mixed> $context
     * @param positive-int         $chunkSize
     *
     * @return \Generator<int, string, void, void>
     *
     * @throws TemplateException during iteration, including CompiledFileException (TM_7061)
     */
    public function stream(string|TemplateName $name, array $context = [], int $chunkSize = 8192): \Generator;

    /** Returns true when the named template can be located by the loader chain. */
    public function exists(string|TemplateName $name): bool;

    /** Add a named filter callable. Chainable. */
    public function addFilter(string $name, callable $filter): static;

    /** Add a named function callable. Chainable. */
    public function addFunction(string $name, callable $fn): static;

    /** Register an extension (contributes filters, functions, globals, tests). Chainable. */
    public function addExtension(Extension $extension): static;

    /** Flush compiled-template cache and all in-memory state. Files with compiled PHP stay. */
    public function clearCache(): void;
}
