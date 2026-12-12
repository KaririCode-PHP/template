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
 * Chunked renderer for progressive HTTP flushing.
 *
 * The template executes once (buffered) and the output is yielded in
 * `$chunkSize` pieces, so callers can flush to the client incrementally.
 * Incremental execution (yielding while the template runs) is a V4.1
 * roadmap item; memory is therefore O(output), not O(1).
 *
 * Preconditions: the chunk size is at least 1 byte.
 *
 * Side effects: executes compiled template code.
 *
 * Example:
 *
 *     foreach ($renderer->stream($compiled, $context, 8192) as $chunk) {
 *         echo $chunk;
 *     }
 *
 * ARFA 1.3 P4: Protocol Agnosticism — chunked-output adapter behind the Renderer port.
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): delegates execution to TemplateRuntime.
 *
 * @see https://www.php.net/manual/en/language.generators.overview.php
 *
 * @api
 */
final class StreamRenderer implements Renderer
{
    private readonly TemplateRuntime $runtime;

    /** @param (\Closure(string, array<string, mixed>, bool): string)|null $includeResolver */
    public function __construct(ExtensionRegistry $extensions, ComponentRegistry $components, ?\Closure $includeResolver = null)
    {
        $this->runtime = new TemplateRuntime($extensions, $components, MemberAccess::Full, $includeResolver);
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

        if ($length === 0) {
            yield '';

            return;
        }

        for ($offset = 0; $offset < $length; $offset += $chunkSize) {
            yield substr($output, $offset, $chunkSize);
        }
    }
}
