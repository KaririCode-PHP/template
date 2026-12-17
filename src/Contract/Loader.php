<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * Resolves a TemplateName to its raw TemplateSource.
 *
 * Implementations: FileLoader, ArrayLoader, ChainLoader, CachedLoader.
 * Cache key is derived from content hash (xxh128), not mtime.
 *
 * Preconditions: names arrive validated as TemplateName; load() throws
 * TemplateNotFoundException (TM_7001) for unknown names.
 *
 * Side effects: implementations read their storage (filesystem, memory or cache).
 *
 * Example:
 *
 *     $source = $loader->load(TemplateName::of('emails/welcome'));
 *
 * ARFA 1.3 P4: Protocol Agnosticism — File, Array, Chain and Cached loaders are adapters behind this port.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * @see \KaririCode\Template\Core\Loader\FileLoader
 *
 * @api
 */
interface Loader
{
    /** Load and return the TemplateSource. Throws TemplateNotFoundException when unresolvable. */
    public function load(TemplateName $name): TemplateSource;

    public function exists(TemplateName $name): bool;

    /** Content-hash-based cache key. Invalidated when source content changes. */
    public function cacheKey(TemplateName $name): string;
}
