<?php

declare(strict_types=1);

namespace KaririCode\Template\Integration;

use KaririCode\Template\ValueObject\RenderResult;
use KaririCode\Template\ValueObject\TemplateName;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Writes one structured PSR-3 record per render.
 *
 * Level: `warning` above the slow-render threshold, `debug` for renders
 * served from the compiled cache, `info` otherwise. The record holds the
 * template name, format, timing, memory and cache flag — never context data.
 *
 * Preconditions: the slow-render threshold is in milliseconds; without a logger nothing
 * is written.
 *
 * Side effects: writes to the configured PSR-3 logger; no-op without one.
 *
 * Example:
 *
 *     (new RenderLog($logger, slowThresholdMs: 25.0))->record($name, $result);
 *
 * @internal used by TemplateEngine
 *
 * ARFA 1.3 P5: Continuous Observability — structured render telemetry.
 *
 * Spec V4.3.3 §31 (Ecosystem): logging between packages goes through PSR-3.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 */
final class RenderLog
{
    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        private readonly float $slowThresholdMs = 50.0,
    ) {}

    public function record(TemplateName $name, RenderResult $result): void
    {
        $level = match (true) {
            $result->renderTimeMs > $this->slowThresholdMs => LogLevel::WARNING,
            $result->fromCache                             => LogLevel::DEBUG,
            default                                        => LogLevel::INFO,
        };

        $this->logger?->log(level: $level, message: 'template.render', context: [
            'template'     => $name->value,
            'format'       => $result->format->value,
            'renderTimeMs' => round($result->renderTimeMs, 2),
            'peakMemoryKb' => (int) round($result->peakMemoryBytes / 1024),
            'fromCache'    => $result->fromCache,
        ]);
    }
}
