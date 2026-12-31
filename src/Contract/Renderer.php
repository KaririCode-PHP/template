<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Exception\TemplateException;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\RenderResult;

/**
 * Executes compiled PHP and produces a RenderResult.
 *
 * Implementations: SyncRenderer, StreamRenderer, SandboxRenderer.
 *
 * Preconditions: the CompilationResult must come from a compiler that used the same
 * ExtensionRegistry.
 *
 * Thread-safety: an interface; do not share one renderer between threads.
 *
 * Side effects: executes compiled template code, which calls the registered filters and
 * functions.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\Core\Component\ComponentRegistry;
 * use KaririCode\Template\Core\Context\TemplateContext;
 * use KaririCode\Template\Core\Extension\ExtensionRegistry;
 * use KaririCode\Template\Core\Renderer\SyncRenderer;
 * use KaririCode\Template\ValueObject\TemplateSource;
 *
 * $compiled = (new TemplateCompiler())->compile(TemplateSource::fromString('hi', 'Hi {{ name }}'));
 * $renderer = new SyncRenderer(new ExtensionRegistry(), new ComponentRegistry());
 * $context = TemplateContext::of(['name' => 'Ana']);
 *
 * assert($renderer->render($compiled, $context)->output === 'Hi Ana');
 * assert(iterator_to_array($renderer->stream($compiled, $context, 3)) === ['Hi ', 'Ana']);
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — sync, stream and sandbox adapters behind one port.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * References: ADR-013; SPEC-001 §3.
 *
 * @see \KaririCode\Template\Core\Renderer\SyncRenderer
 *
 * @api
 */
interface Renderer
{
    /** @throws TemplateException when rendering fails, including CompiledFileException (TM_7061) */
    public function render(CompilationResult $compiled, TemplateContext $context): RenderResult;

    /**
     * @param positive-int $chunkSize
     * @return \Generator<int, string, void, void>
     *
     * @throws TemplateException during iteration, including CompiledFileException (TM_7061)
     */
    public function stream(CompilationResult $compiled, TemplateContext $context, int $chunkSize): \Generator;
}
