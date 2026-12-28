<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

use KaririCode\Template\Contract\Renderer;
use KaririCode\Template\Contract\SecurityPolicy;
use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Security\DefaultSecurityPolicy;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\RenderResult;

/**
 * Renderer for untrusted, user-authored templates.
 *
 * Two layers: (1) the closed expression language — compiled templates can
 * only reach registered filters/functions, never raw PHP; (2) the
 * SecurityPolicy allow-lists tags, filters, functions and method calls,
 * checked against compilation metadata before any code runs. Explicit method
 * calls run only when the policy allows some method names; getter fallback
 * is always off, and no include resolver is wired.
 *
 * Preconditions: the policy is enforced before execution; method calls follow the
 * configured MemberAccess.
 *
 * Thread-safety: keeps compiled templates in memory; one instance per thread.
 *
 * Side effects: executes compiled code once the policy accepts it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\Core\Component\ComponentRegistry;
 * use KaririCode\Template\Core\Context\TemplateContext;
 * use KaririCode\Template\Core\Extension\CoreExtension;
 * use KaririCode\Template\Core\Extension\ExtensionRegistry;
 * use KaririCode\Template\Core\Renderer\SandboxRenderer;
 * use KaririCode\Template\Exception\SecurityException;
 * use KaririCode\Template\ValueObject\TemplateSource;
 *
 * $extensions = new ExtensionRegistry();
 * $extensions->register(new CoreExtension());
 * $renderer = new SandboxRenderer($extensions, new ComponentRegistry());
 * $compiler = new TemplateCompiler(extensions: $extensions);
 *
 * $unsafe = $compiler->compile(TemplateSource::fromString('user', '{{ bio|raw }}'));
 * try {
 *     $renderer->render($unsafe, TemplateContext::of(['bio' => '<script>']));
 * } catch (SecurityException) {
 *     $refused = true;
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — same compiled code behind the Renderer port, stricter runtime.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): policy evaluated before execution — no partial output.
 *
 * References: ADR-013; SPEC-001 §8.
 *
 * @see https://twig.symfony.com/doc/3.x/sandbox.html
 *
 * @api
 */
final class SandboxRenderer implements Renderer
{
    private SyncRenderer $inner;

    public function __construct(
        ExtensionRegistry $extensions,
        ComponentRegistry $components,
        private readonly SecurityPolicy $policy = new DefaultSecurityPolicy(),
    ) {
        $this->inner = new SyncRenderer(
            extensions: $extensions,
            components: $components,
            access: $policy->allowedMethods === [] ? MemberAccess::PropertiesOnly : MemberAccess::ExplicitMethodsOnly,
        );
    }

    /** Copy that keeps compiled PHP in $directory; null is a private directory under the system temporary directory. */
    public function withCompiledDirectory(?string $directory): self
    {
        $copy        = clone $this;
        $copy->inner = $this->inner->withCompiledDirectory($directory);

        return $copy;
    }

    #[\Override]
    public function render(CompilationResult $compiled, TemplateContext $context): RenderResult
    {
        $this->policy->enforce($compiled);

        return $this->inner->render($compiled, $context);
    }

    /**
     * @param positive-int $chunkSize
     *
     * @return \Generator<int, string, void, void>
     */
    #[\Override]
    public function stream(CompilationResult $compiled, TemplateContext $context, int $chunkSize): \Generator
    {
        $this->policy->enforce($compiled);

        return $this->inner->stream(compiled: $compiled, context: $context, chunkSize: $chunkSize);
    }
}
