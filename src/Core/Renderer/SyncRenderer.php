<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

use KaririCode\Template\Contract\Renderer;
use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\RenderResult;

/**
 * Default renderer: executes the compiled template once and returns the
 * complete output with render-time and memory telemetry.
 *
 * Preconditions: none.
 *
 * Thread-safety: keeps compiled templates in memory; one instance per thread.
 *
 * Side effects: executes compiled template code.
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
 * $renderer = new SyncRenderer(new ExtensionRegistry(), new ComponentRegistry());
 * $compiled = (new TemplateCompiler())->compile(TemplateSource::fromString('hello', 'Hi {{ name }}'));
 *
 * $result = $renderer->render($compiled, TemplateContext::of(['name' => 'Ana']));
 *
 * assert($result->output === 'Hi Ana');
 * assert($result->mimeType === 'text/html');
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — every render is measured (time, peak memory).
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): delegates execution to TemplateRuntime.
 *
 * References: ADR-013; SPEC-001 §3.
 *
 * @see \KaririCode\Template\Core\Renderer\TemplateRuntime
 *
 * @api
 */
final class SyncRenderer implements Renderer
{
    private TemplateRuntime $runtime;

    /** @param (\Closure(string, array<string, mixed>, bool): string)|null $includeResolver */
    public function __construct(
        ExtensionRegistry $extensions,
        ComponentRegistry $components,
        MemberAccess $access = MemberAccess::Full,
        ?\Closure $includeResolver = null,
    ) {
        $this->runtime = new TemplateRuntime(extensions: $extensions, components: $components, access: $access, includeResolver: $includeResolver);
    }

    /** Copy that keeps compiled PHP in $directory; null is a private directory under the system temporary directory. */
    public function withCompiledDirectory(?string $directory): self
    {
        $copy          = clone $this;
        $copy->runtime = $this->runtime->withCompiledDirectory($directory);

        return $copy;
    }

    #[\Override]
    public function render(CompilationResult $compiled, TemplateContext $context): RenderResult
    {
        $start = microtime(true);

        return RenderResult::create(output: $this->runtime->execute($compiled, $context), format: $compiled->format, startTime: $start);
    }

    /**
     * @param positive-int $chunkSize
     *
     * @return \Generator<int, string, void, void>
     */
    #[\Override]
    public function stream(CompilationResult $compiled, TemplateContext $context, int $chunkSize): \Generator
    {
        $output = $this->runtime->execute($compiled, $context);
        $length = strlen($output);

        for ($offset = 0; $offset < $length; $offset += $chunkSize) {
            yield substr($output, $offset, $chunkSize);
        }
    }
}
