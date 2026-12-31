<?php

declare(strict_types=1);

namespace KaririCode\Template\ValueObject;

use KaririCode\Template\Enum\FormatType;

/**
 * Immutable output of a render: content, format and telemetry.
 *
 * `$mimeType` is a virtual get-only hook derived from the format; stored
 * state is `public readonly` (a readonly class cannot declare hooks in
 * PHP 8.4 — see TemplateSource).
 *
 * `$fromCache` is true when the compiled template was served from the
 * engine's compiled cache, i.e. no compilation happened for this render.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['order' => 'Order {{ id }}']));
 * $first = $engine->render('order', ['id' => 101]);
 * $second = $engine->render('order', ['id' => 102]);
 *
 * assert($first->mimeType === 'text/html' && (string) $first === 'Order 101');
 * assert(!$first->fromCache && $second->fromCache);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — render time, peak memory, cache hits.
 *
 * Spec V4.3.3 §11 (Property Hooks, E-007, E-040): `mimeType` is a computed get hook; class shape per the E-002 erratum.
 *
 * References: ADR-004; SPEC-001 §2.
 *
 * @see https://www.iana.org/assignments/media-types/media-types.xhtml
 *
 * @api
 */
final class RenderResult implements \Stringable
{
    public string $mimeType {
        get => match ($this->format) {
            FormatType::Html, FormatType::Email => 'text/html',
            FormatType::Json                    => 'application/json',
            FormatType::Text                    => 'text/plain',
            FormatType::Markdown                => 'text/markdown',
            FormatType::Rss                     => 'application/rss+xml',
            FormatType::Atom                    => 'application/atom+xml',
        };
    }

    public function __construct(
        public readonly string $output,
        public readonly FormatType $format,
        public readonly float $renderTimeMs,
        public readonly int $peakMemoryBytes,
        public readonly bool $fromCache = false,
    ) {}

    public static function create(string $output, FormatType $format, float $startTime, bool $fromCache = false): self
    {
        return new self(
            output: $output,
            format: $format,
            renderTimeMs: (microtime(true) - $startTime) * 1000.0,
            peakMemoryBytes: memory_get_peak_usage(true),
            fromCache: $fromCache,
        );
    }

    /** Copy flagged as rendered from a cached compilation (compile step skipped). */
    public function withFromCache(bool $fromCache): self
    {
        return new self(output: $this->output, format: $this->format, renderTimeMs: $this->renderTimeMs, peakMemoryBytes: $this->peakMemoryBytes, fromCache: $fromCache);
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->output;
    }
}
