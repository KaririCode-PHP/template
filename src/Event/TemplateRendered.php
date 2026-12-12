<?php

declare(strict_types=1);

namespace KaririCode\Template\Event;

use KaririCode\Contract\SerializableData;
use KaririCode\Template\Enum\FormatType;

/**
 * A render finished; carries timing and whether the compiled cache served it.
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
 *     $event = new TemplateRendered(template: 'page', format: FormatType::Html, renderTimeMs: 1.8, fromCache: true);
 *
 * ARFA 1.3 P5: Continuous Observability — typed lifecycle signal.
 *
 * Spec V4.3.3 §9 (Serialization, E-001): SerializableData marker, no toArray().
 *
 * @see https://www.php-fig.org/psr/psr-14/
 *
 * @api
 */
final readonly class TemplateRendered implements SerializableData
{
    public function __construct(
        public string $template,
        public FormatType $format,
        public float $renderTimeMs,
        public bool $fromCache,
    ) {}
}
