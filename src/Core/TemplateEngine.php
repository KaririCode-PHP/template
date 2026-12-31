<?php

declare(strict_types=1);

namespace KaririCode\Template\Core;

use KaririCode\Template\Contract\Component;
use KaririCode\Template\Contract\Engine;
use KaririCode\Template\Contract\Extension;
use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Contract\Renderer;
use KaririCode\Template\Core\Compiler\TemplateCompiler;
use KaririCode\Template\Core\Component\ComponentDefinition;
use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Component\TemplateBackedComponent;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\Extension\CoreExtension;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Renderer\SandboxRenderer;
use KaririCode\Template\Core\Renderer\StreamRenderer;
use KaririCode\Template\Core\Renderer\SyncRenderer;
use KaririCode\Template\Enum\CacheStrategy;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Enum\RenderMode;
use KaririCode\Template\Exception\InvalidTemplateNameException;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Integration\LifecycleEvents;
use KaririCode\Template\Integration\RenderLog;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\RenderResult;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * Entry point of the component: loads, compiles and renders templates in
 * seven output formats, keeping compiled templates in a per-process cache.
 *
 * Preconditions: one engine per worker or coroutine — the compiled cache and
 * the include depth are instance state. Configure filters, functions and
 * components at boot, before the first render.
 *
 * Thread-safety: mutable (compiled cache, include depth); one engine per worker
 * or coroutine.
 *
 * Side effects: reads templates through the Loader; writes the PHP of each
 * compiled template to a file and includes it (ADR-013); when configured,
 * dispatches PSR-14 lifecycle events and writes one PSR-3 record per render.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 *
 * $engine = new TemplateEngine(new ArrayLoader([
 *     'emails/welcome' => 'Hi {{ name }}, you have {{ orders|length }} orders.',
 * ]));
 *
 * $result = $engine->render('emails/welcome', ['name' => 'Ana', 'orders' => [101, 102]]);
 *
 * assert($result->output === 'Hi Ana, you have 2 orders.');
 * assert($engine->exists('emails/welcome') && !$engine->exists('../secrets'));
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — sources, results and contexts are immutable values.
 * ARFA 1.3 P4: Protocol Agnosticism — composes ports (Loader, Compiler, Renderer) with optional adapters.
 * ARFA 1.3 P5: Continuous Observability — lifecycle events and telemetry for every render.
 * P2 and P3 are not claimed: this is a Level 1 (structural) component (§4, E-009).
 *
 * Spec V4.3.3 §31 (Ecosystem): integrations typed against PSR-3, PSR-14 and kariricode/contract.
 *
 * References: ADR-009; ADR-013; SPEC-001 §2.
 *
 * @see \KaririCode\Template\Core\Compiler\TemplateCompiler
 *
 * @api
 */
final class TemplateEngine implements Engine
{
    public const int MAX_INCLUDE_DEPTH = 64;

    public readonly ExtensionRegistry $extensions;
    public readonly ComponentRegistry $components;
    public readonly TemplateCompiler $compiler;

    private readonly SyncRenderer $syncRenderer;
    private readonly StreamRenderer $streamRenderer;
    private readonly SandboxRenderer $sandboxRenderer;
    private readonly LifecycleEvents $events;
    private readonly RenderLog $log;

    /** @var array<string, CompilationResult> */
    private array $compiledCache = [];
    private int $includeDepth = 0;

    public function __construct(
        public readonly Loader $loader,
        public readonly EngineOptions $options = new EngineOptions(),
    ) {
        $this->extensions = new ExtensionRegistry();
        $this->components = new ComponentRegistry();
        $this->compiler   = new TemplateCompiler(
            optimize: $options->optimize,
            loader: $loader,
            extensions: $this->extensions,
            astProcessor: $options->astProcessor,
        );

        $includer              = $this->includeResolver(...);
        $this->syncRenderer    = (new SyncRenderer(extensions: $this->extensions, components: $this->components, includeResolver: $includer))->withCompiledDirectory($options->compiledDirectory);
        $this->streamRenderer  = (new StreamRenderer(extensions: $this->extensions, components: $this->components, includeResolver: $includer))->withCompiledDirectory($options->compiledDirectory);
        $this->sandboxRenderer = (new SandboxRenderer(extensions: $this->extensions, components: $this->components, policy: $options->securityPolicy))->withCompiledDirectory($options->compiledDirectory);
        $this->events          = new LifecycleEvents($options->events);
        $this->log             = new RenderLog($options->logger, $options->slowRenderThresholdMs);

        $this->extensions->register(new CoreExtension());
    }

    // ── Engine contract ──────────────────────────────────────────────────

    /** @param array<string, mixed> $context */
    #[\Override]
    public function render(string|TemplateName $name, array $context = [], ?FormatType $format = null): RenderResult
    {
        $templateName        = self::nameOf($name);
        [$compiled, $cached] = $this->compiled($templateName, $format);
        $variables           = TemplateContext::of($context);

        $this->events->renderStarted($templateName, $variables);

        $result = $this->renderer()->render($compiled, $variables)->withFromCache($cached);

        $this->events->rendered($templateName, $result);
        $this->log->record($templateName, $result);

        return $result;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return \Generator<int, string, void, void>
     */
    #[\Override]
    public function stream(string|TemplateName $name, array $context = [], int $chunkSize = 8192): \Generator
    {
        $templateName = self::nameOf($name);
        [$compiled]   = $this->compiled($templateName);
        $variables    = TemplateContext::of($context);

        $this->events->renderStarted($templateName, $variables);

        $renderer = $this->options->mode === RenderMode::Sandbox ? $this->sandboxRenderer : $this->streamRenderer;

        return $renderer->stream(compiled: $compiled, context: $variables, chunkSize: max(1, $chunkSize));
    }

    #[\Override]
    public function exists(string|TemplateName $name): bool
    {
        if ($name instanceof TemplateName) {
            return $this->loader->exists($name);
        }

        try {
            return $this->loader->exists(TemplateName::of($name));
        } catch (InvalidTemplateNameException) {
            return false;
        }
    }

    #[\Override]
    public function addFilter(string $name, callable $filter): static
    {
        $this->extensions->addFilter($name, $filter);

        return $this;
    }

    #[\Override]
    public function addFunction(string $name, callable $fn): static
    {
        $this->extensions->addFunction($name, $fn);

        return $this;
    }

    #[\Override]
    public function addExtension(Extension $extension): static
    {
        $this->extensions->register($extension);

        return $this;
    }

    #[\Override]
    public function clearCache(): void
    {
        $this->compiledCache = [];
    }

    // ── Components ───────────────────────────────────────────────────────

    public function addComponent(Component $component): static
    {
        $this->components->register($component);

        return $this;
    }

    /**
     * Register a template as component `<x-{$name}>`: props become template
     * variables and slots are printed with `{{ slot("name") }}`.
     */
    public function addComponentTemplate(string $name, string $template, ?ComponentDefinition $definition = null): static
    {
        $templateName = TemplateName::of($template);

        $this->components->register(new TemplateBackedComponent(
            $definition ?? new ComponentDefinition($name),
            fn(TemplateContext $context, array $props, array $slots): string
                => $this->render($templateName, [...$props, '__slots' => $slots])->output,
        ));

        return $this;
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function renderer(): Renderer
    {
        return $this->options->mode === RenderMode::Sandbox ? $this->sandboxRenderer : $this->syncRenderer;
    }

    /** @param array<string, mixed> $context */
    private function includeResolver(string $name, array $context, bool $ignoreMissing = false): string
    {
        if ($this->includeDepth >= self::MAX_INCLUDE_DEPTH) {
            throw RenderException::includeDepthExceeded($name, self::MAX_INCLUDE_DEPTH);
        }

        $templateName = TemplateName::of($name);

        if ($ignoreMissing && !$this->loader->exists($templateName)) {
            return '';
        }

        ++$this->includeDepth;

        try {
            unset($context['__slots']);

            return $this->render($templateName, $context)->output;
        } finally {
            --$this->includeDepth;
        }
    }

    /** @return array{0: CompilationResult, 1: bool} compiled template and whether the cache served it */
    private function compiled(TemplateName $name, ?FormatType $format = null): array
    {
        $source = $this->loader->load($name);
        $format ??= $source->format;
        $key    = $source->cacheKey . ':' . $format->value;
        $cached = $this->compiledCache[$key] ?? null;

        if ($cached !== null && $this->isReusable($cached)) {
            return [$cached, true];
        }

        $this->events->compilationStarted($name, $format);

        $compiled = $this->compiler->compile(
            $source->format === $format ? $source : new TemplateSource(name: $source->name, content: $source->content, format: $format, path: $source->path),
        );

        $this->events->compiled($name, $compiled);

        if ($this->options->cache !== CacheStrategy::Never) {
            $this->compiledCache[$key] = $compiled;
        }

        return [$compiled, false];
    }

    private function isReusable(CompilationResult $compiled): bool
    {
        return match ($this->options->cache) {
            CacheStrategy::Never  => false,
            CacheStrategy::Always => true,
            CacheStrategy::Smart  => $this->dependenciesFresh($compiled),
        };
    }

    /** Smart strategy: every template merged at compile time must still exist with the recorded cache key. */
    private function dependenciesFresh(CompilationResult $compiled): bool
    {
        foreach (array_map('strval', array_keys($compiled->dependencyHashes)) as $dependency) {
            $name = TemplateName::of($dependency);

            if (!$this->loader->exists($name) || $this->loader->cacheKey($name) !== $compiled->dependencyHashes[$dependency]) {
                return false;
            }
        }

        return true;
    }

    private static function nameOf(string|TemplateName $name): TemplateName
    {
        return $name instanceof TemplateName ? $name : TemplateName::of($name);
    }
}
