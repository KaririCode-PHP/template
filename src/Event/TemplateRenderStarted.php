<?php

declare(strict_types=1);

namespace KaririCode\Template\Event;

use KaririCode\Contract\SerializableData;

/**
 * A render is about to execute; carries the context keys, never their values.
 *
 * Dispatched through PSR-14 when the engine has a dispatcher. Public
 * readonly properties are the serialized form (`json_encode`).
 *
 * Preconditions: created by LifecycleEvents only; carries no template variables or
 * values.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\EngineOptions;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Event\TemplateRenderStarted;
 * use Psr\EventDispatcher\EventDispatcherInterface;
 *
 * $events = new class implements EventDispatcherInterface {
 *     public array $seen = [];
 *     public function dispatch(object $event): object
 *     {
 *         return $this->seen[$event::class] = $event;
 *     }
 * };
 * $loader = new ArrayLoader(['receipt' => 'Total: {{ total }}']);
 * $engine = new TemplateEngine($loader, new EngineOptions(events: $events));
 * $engine->render('receipt', ['total' => 90]);
 *
 * $started = $events->seen[TemplateRenderStarted::class];
 * assert($started->contextKeys === ['total']);   // names only, never the values
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — typed lifecycle signal.
 *
 * Spec V4.3.3 §9 (Serialization, E-001): SerializableData marker, no toArray().
 *
 * References: ADR-009; SPEC-001 §2.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 *
 * @api
 */
final readonly class TemplateRenderStarted implements SerializableData
{
    /** @param list<string> $contextKeys */
    public function __construct(
        public array $contextKeys,
        public string $template,
    ) {}
}
