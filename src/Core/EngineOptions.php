<?php

declare(strict_types=1);

namespace KaririCode\Template\Core;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\Contract\SecurityPolicy;
use KaririCode\Template\Core\Security\DefaultSecurityPolicy;
use KaririCode\Template\Enum\CacheStrategy;
use KaririCode\Template\Enum\RenderMode;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Configuration of a TemplateEngine: render mode, cache strategy, sandbox
 * policy, compiled directory and the optional PSR-14 / PSR-3 / contract integrations.
 *
 * Every member has a safe default, so `new EngineOptions(mode: RenderMode::Sandbox)`
 * changes only what it names. `$astProcessor` receives the merged AST
 * (`TemplateNode`) and must return a `TemplateNode`. `$compiledDirectory` is
 * where the engine keeps the PHP it runs; without it, a private directory
 * under the system temporary directory (ADR-013).
 *
 * Preconditions: integrations are optional and typed: PSR-14 dispatcher, PSR-3 logger,
 * contract Processor. A compiled directory must belong to the user of the process and be
 * writable by nobody else; it is created with mode 0700 when it is missing, and checked
 * when a template renders.
 *
 * Thread-safety: immutable; the objects it holds set the limit.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\EngineOptions;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Enum\CacheStrategy;
 * use Psr\EventDispatcher\EventDispatcherInterface;
 *
 * $events = new class implements EventDispatcherInterface {
 *     public int $count = 0;
 *
 *     public function dispatch(object $event): object
 *     {
 *         ++$this->count;
 *
 *         return $event;
 *     }
 * };
 * $options = new EngineOptions(cache: CacheStrategy::Smart, events: $events);
 * $engine = new TemplateEngine(new ArrayLoader(['hello' => 'Hi {{ name }}']), $options);
 *
 * assert($engine->render('hello', ['name' => 'Ana'])->output === 'Hi Ana');
 * assert($events->count > 0);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — options are an immutable value; withers return copies.
 *
 * Spec V4.3.3 §13 (Complexity Budgets): Parameter Object replacing a ten-argument constructor.
 *
 * References: ADR-009; ADR-013; SPEC-001 §2.
 *
 * @see \KaririCode\Template\Core\TemplateEngine
 *
 * @api
 */
final readonly class EngineOptions
{
    public function __construct(
        public RenderMode $mode = RenderMode::Sync,
        public CacheStrategy $cache = CacheStrategy::Always,
        public bool $optimize = true,
        public SecurityPolicy $securityPolicy = new DefaultSecurityPolicy(),
        public ?EventDispatcherInterface $events = null,
        public ?LoggerInterface $logger = null,
        public ?Processor $astProcessor = null,
        public float $slowRenderThresholdMs = 50.0,
        public ?string $compiledDirectory = null,
    ) {}

    /** Copy that fills the integrations not configured yet (configured ones win). */
    public function withIntegrations(?EventDispatcherInterface $events, ?LoggerInterface $logger): self
    {
        return new self(
            mode: $this->mode,
            cache: $this->cache,
            optimize: $this->optimize,
            securityPolicy: $this->securityPolicy,
            events: $this->events ?? $events,
            logger: $this->logger ?? $logger,
            astProcessor: $this->astProcessor,
            slowRenderThresholdMs: $this->slowRenderThresholdMs,
            compiledDirectory: $this->compiledDirectory,
        );
    }
}
