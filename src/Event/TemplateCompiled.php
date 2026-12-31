<?php

declare(strict_types=1);

namespace KaririCode\Template\Event;

use KaririCode\Contract\SerializableData;
use KaririCode\Template\Enum\FormatType;

/**
 * A template was compiled and stored in the per-process compiled cache.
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
 * use KaririCode\Template\Event\TemplateCompiled;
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
 * $compiled = $events->seen[TemplateCompiled::class];
 * assert($compiled->template === 'receipt' && $compiled->dependencyCount === 0);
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
final readonly class TemplateCompiled implements SerializableData
{
    public function __construct(
        public string $template,
        public FormatType $format,
        public string $sourceHash,
        public int $dependencyCount,
    ) {}
}
