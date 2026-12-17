<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Loader;

use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CacheException;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;
use Psr\SimpleCache\CacheInterface;

/**
 * Caches template sources in a PSR-16 pool, in front of any Loader.
 *
 * One entry per template name, keyed `tpl_src_<xxh128(name)>` (PSR-16 safe).
 * An entry is served only while its content hash equals the inner loader's
 * cacheKey(), so a stale source is never returned (ADR-003). Entries hold
 * strings only — content, format value and path — and are rebuilt into a
 * TemplateSource, so no object of this package is ever unserialized from
 * the pool (CWE-502).
 *
 * Useful in front of loaders whose cacheKey() is cheaper than load()
 * (database version column, HTTP ETag). In front of FileLoader it brings no
 * gain: computing the content hash already reads the file.
 *
 * Preconditions: the PSR-16 backend must store TemplateSource values; keys are
 * PSR-16-safe hashes.
 *
 * Side effects: reads and writes the PSR-16 pool; a failed write throws
 * CacheException (TM_7060), as Twig does for unwritable caches.
 *
 * Example:
 *
 *     $loader = new CachedLoader(new DatabaseLoader($pdo), $psr16Pool, ttlSeconds: 3600);
 *
 * ARFA 1.3 P4: Protocol Agnosticism — cache adapter decorating any Loader.
 *
 * Spec V4.3.3 §31 (Ecosystem): cache between packages goes through PSR-16.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final class CachedLoader implements Loader
{
    private const string PREFIX = 'tpl_src_';

    public function __construct(
        public readonly Loader $inner,
        private readonly ?CacheInterface $cache = null,
        private readonly ?int $ttlSeconds = null,
    ) {}

    #[\Override]
    public function load(TemplateName $name): TemplateSource
    {
        if ($this->cache === null) {
            return $this->inner->load($name);
        }

        $key    = self::key($name);
        $cached = self::rebuild($name, $this->cache->get($key));

        if ($cached !== null && $cached->cacheKey === $this->inner->cacheKey($name)) {
            return $cached;
        }

        $source = $this->inner->load($name);
        $this->store(cache: $this->cache, key: $key, source: $source);

        return $source;
    }

    #[\Override]
    public function exists(TemplateName $name): bool
    {
        return $this->inner->exists($name);
    }

    #[\Override]
    public function cacheKey(TemplateName $name): string
    {
        return $this->inner->cacheKey($name);
    }

    /** Remove the cached source of one template (reclaims space; never needed for correctness). */
    public function forget(TemplateName $name): void
    {
        $this->cache?->delete(self::key($name));
    }

    private function store(CacheInterface $cache, string $key, TemplateSource $source): void
    {
        try {
            $stored = $cache->set(key: $key, value: [$source->content, $source->format->value, $source->path], ttl: $this->ttlSeconds);
        } catch (\Throwable $exception) {
            throw CacheException::writeFailed($key, $exception);
        }

        if (!$stored) {
            throw CacheException::writeFailed($key);
        }
    }

    private static function rebuild(TemplateName $name, mixed $entry): ?TemplateSource
    {
        if (!is_array($entry) || !array_is_list($entry) || count($entry) !== 3) {
            return null;
        }

        [$content, $format, $path] = $entry;

        if (!is_string($content) || !is_string($format) || !is_string($path)) {
            return null;
        }

        $type = FormatType::tryFrom($format);

        return $type === null ? null : new TemplateSource(name: $name, content: $content, format: $type, path: $path);
    }

    private static function key(TemplateName $name): string
    {
        return self::PREFIX . hash('xxh128', $name->value);
    }
}
