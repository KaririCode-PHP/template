<?php

declare(strict_types=1);

namespace KaririCode\Template\Integration;

use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Event\TemplateCompilationStarted;
use KaririCode\Template\Event\TemplateCompiled;
use KaririCode\Template\Event\TemplateRendered;
use KaririCode\Template\Event\TemplateRenderStarted;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\RenderResult;
use KaririCode\Template\ValueObject\TemplateName;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Publishes the engine's lifecycle as typed PSR-14 events.
 *
 * Without a dispatcher every method is a no-op. Events carry names, formats,
 * hashes, timings and context keys — never context values.
 *
 * Preconditions: the dispatcher is optional; without it every method is a no-op.
 *
 * Side effects: dispatches events synchronously to the configured PSR-14
 * dispatcher; listener exceptions propagate to the caller.
 *
 * Example:
 *
 *     (new LifecycleEvents($dispatcher))->rendered($name, $result);   // TemplateRendered
 *
 * @internal used by TemplateEngine
 *
 * ARFA 1.3 P5: Continuous Observability — compile and render lifecycle events.
 *
 * Spec V4.3.3 §31 (Ecosystem): events between packages go through PSR-14.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 */
final class LifecycleEvents
{
    public function __construct(
        private readonly ?EventDispatcherInterface $dispatcher = null,
    ) {}

    public function compilationStarted(TemplateName $name, FormatType $format): void
    {
        $this->dispatcher?->dispatch(new TemplateCompilationStarted($name->value, $format));
    }

    public function compiled(TemplateName $name, CompilationResult $compiled): void
    {
        $this->dispatcher?->dispatch(new TemplateCompiled(
            template: $name->value,
            format: $compiled->format,
            sourceHash: $compiled->sourceHash,
            dependencyCount: count($compiled->dependencies),
        ));
    }

    public function renderStarted(TemplateName $name, TemplateContext $context): void
    {
        $this->dispatcher?->dispatch(new TemplateRenderStarted(array_map('strval', array_keys($context->variables)), $name->value));
    }

    public function rendered(TemplateName $name, RenderResult $result): void
    {
        $this->dispatcher?->dispatch(new TemplateRendered(
            template: $name->value,
            format: $result->format,
            renderTimeMs: $result->renderTimeMs,
            fromCache: $result->fromCache,
        ));
    }
}
