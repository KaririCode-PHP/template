<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

use KaririCode\Template\Core\Context\TemplateContext;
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
 * Side effects: executes compiled template code, which calls the registered filters and
 * functions.
 *
 * Example:
 *
 *     $result = $renderer->render($compiled, TemplateContext::of(['name' => 'Ana']));
 *
 * ARFA 1.3 P4: Protocol Agnosticism — sync, stream and sandbox adapters behind one port.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * @see \KaririCode\Template\Core\Renderer\SyncRenderer
 *
 * @api
 */
interface Renderer
{
    public function render(CompilationResult $compiled, TemplateContext $context): RenderResult;

    /**
     * @param positive-int $chunkSize
     * @return \Generator<int, string, void, void>
     */
    public function stream(CompilationResult $compiled, TemplateContext $context, int $chunkSize): \Generator;
}
