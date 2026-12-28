<?php

declare(strict_types=1);

namespace KaririCode\Template\Enum;

/**
 * Compiled-template cache behaviour.
 *
 * All strategies use xxh128 keys over content and format (not mtime) for correctness in
 * containerised and CI environments where filesystem mtimes are unreliable.
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new EngineOptions(cache: CacheStrategy::Smart);
 *
 * ARFA 1.3 P1: Immutable State Transformation — strategies are immutable enum values.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * @see \KaririCode\Template\Core\TemplateEngine
 *
 * @api
 */
enum CacheStrategy
{
    case Always;    // Always cache (production default)
    case Never;     // Never cache (development default)
    case Smart;     // Cache with dependency-graph invalidation
}
