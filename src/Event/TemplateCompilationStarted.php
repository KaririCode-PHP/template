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
 * Side effects: none.
 *
 * Example:
 *
 *     $event = new TemplateCompilationStarted('emails/welcome', FormatType::Html);
 *
 * ARFA 1.3 P5: Continuous Observability — typed lifecycle signal.
 *
 * Spec V4.3.3 §9 (Serialization, E-001): SerializableData marker, no toArray().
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
