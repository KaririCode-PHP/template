<?php

declare(strict_types=1);

namespace KaririCode\Template\Event;

use KaririCode\Contract\SerializableData;
use KaririCode\Template\Enum\FormatType;

/**
 * Compilation of a template is about to start (compiled cache miss).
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
 * use KaririCode\Template\Enum\FormatType;
 * use KaririCode\Template\Event\TemplateCompilationStarted;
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
 * $started = $events->seen[TemplateCompilationStarted::class];
 * assert($started->template === 'receipt' && $started->format === FormatType::Html);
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
final readonly class TemplateCompilationStarted implements SerializableData
{
    public function __construct(
        public string $template,
        public FormatType $format,
    ) {}
}
