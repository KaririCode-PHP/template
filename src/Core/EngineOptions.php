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
 * policy and the optional PSR-14 / PSR-3 / contract integrations.
 *
 * Every member has a safe default, so `new EngineOptions(mode: RenderMode::Sandbox)`
 * changes only what it names. `$astProcessor` receives the merged AST
 * (`TemplateNode`) and must return a `TemplateNode`.
 *
 * Preconditions: integrations are optional and typed: PSR-14 dispatcher, PSR-3 logger,
 * contract Processor.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $engine = new TemplateEngine($loader, new EngineOptions(
 *         cache: CacheStrategy::Smart,
 *         events: $psr14Dispatcher,
 *         logger: $psr3Logger,
 *     ));
 *
 * ARFA 1.3 P1: Immutable State Transformation — options are an immutable value; withers return copies.
 *
 * Spec V4.3.3 §13 (Complexity Budgets): Parameter Object replacing a ten-argument constructor.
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
        );
    }
}
