<?php

declare(strict_types=1);

namespace KaririCode\Template\Renderer;

use KaririCode\Template\Component\ComponentRegistry;
use KaririCode\Template\Context\TemplateContext;
use KaririCode\Template\Contract\Renderer;
use KaririCode\Template\Extension\ExtensionRegistry;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\RenderResult;

/**
 * Default renderer: executes the compiled template once and returns the
 * complete output with render-time and memory telemetry.
 *
 * Preconditions: none.
 *
 * Side effects: executes compiled template code.
 *
 * Example:
 *
 *     $result = (new SyncRenderer($extensions, $components))->render($compiled, $context);
 *
 * ARFA 1.3 P5: Continuous Observability — every render is measured (time, peak memory).
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): delegates execution to TemplateRuntime.
 *
 * @see \KaririCode\Template\Renderer\TemplateRuntime
 *
 * @api
 */
final class SyncRenderer implements Renderer
{
    private readonly TemplateRuntime $runtime;

    /** @param (\Closure(string, array<string, mixed>, bool): string)|null $includeResolver */
    public function __construct(
        ExtensionRegistry $extensions,
        ComponentRegistry $components,
        MemberAccess $access = MemberAccess::Full,
        ?\Closure $includeResolver = null,
    ) {
        $this->runtime = new TemplateRuntime($extensions, $components, $access, $includeResolver);
    }

    #[\Override]
    public function render(CompilationResult $compiled, TemplateContext $context): RenderResult
    {
        $start = microtime(true);

        return RenderResult::create($this->runtime->execute($compiled, $context), $compiled->format, $start);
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
