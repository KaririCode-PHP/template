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
 * Chunked renderer for progressive HTTP flushing.
 *
 * The template executes once (buffered) and the output is yielded in
 * `$chunkSize` pieces, so callers can flush to the client incrementally.
 * Incremental execution (yielding while the template runs) is a V4.1
 * roadmap item; memory is therefore O(output), not O(1).
 *
 * Preconditions: the chunk size is at least 1 byte.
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
 * use KaririCode\Template\Core\Renderer\StreamRenderer;
 * use KaririCode\Template\ValueObject\TemplateSource;
 *
 * $extensions = new ExtensionRegistry();
 * $renderer = new StreamRenderer($extensions, new ComponentRegistry());
 * $compiled = (new TemplateCompiler())->compile(
 *     TemplateSource::fromString('report', 'Orders today: {{ count }}'),
 * );
 *
 * $chunks = iterator_to_array($renderer->stream($compiled, TemplateContext::of(['count' => 42]), 6));
 *
 * assert(count($chunks) === 3);
 * assert(implode('', $chunks) === 'Orders today: 42');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — chunked-output adapter behind the Renderer port.
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): delegates execution to TemplateRuntime.
 *
 * References: ADR-013; SPEC-001 §3.
 *
 * @see https://www.php.net/manual/en/language.generators.overview.php
 *
 * @api
 */
final class StreamRenderer implements Renderer
{
    private TemplateRuntime $runtime;

    /** @param (\Closure(string, array<string, mixed>, bool): string)|null $includeResolver */
    public function __construct(ExtensionRegistry $extensions, ComponentRegistry $components, ?\Closure $includeResolver = null)
    {
        $this->runtime = new TemplateRuntime(extensions: $extensions, components: $components, access: MemberAccess::Full, includeResolver: $includeResolver);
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

        if ($length === 0) {
            yield '';

            return;
        }

        for ($offset = 0; $offset < $length; $offset += $chunkSize) {
            yield substr($output, $offset, $chunkSize);
        }
    }
}
