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
 * Side effects: none.
 *
 * Example:
 *
 *     $event = new TemplateRenderStarted(contextKeys: ['user', 'items'], template: 'page');
 *
 * ARFA 1.3 P5: Continuous Observability — typed lifecycle signal.
 *
 * Spec V4.3.3 §9 (Serialization, E-001): SerializableData marker, no toArray().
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
