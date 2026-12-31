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
 * An entry is served only while the hash of its content and format equals the
 * inner loader's cacheKey(), so neither a stale source nor another format is
 * ever returned (ADR-003). Entries hold strings only — the layout, content,
 * format value and path — and are rebuilt into a TemplateSource, so no object
 * of this package is ever unserialized from the pool (CWE-502). An entry of
 * another layout, such as those of 5.2.0, is read again from the inner loader.
 *
 * Useful in front of loaders whose cacheKey() is cheaper than load()
 * (a database column that holds the key). In front of FileLoader it brings no
 * gain: computing the hash already reads the file.
 *
 * Preconditions: the inner cacheKey() is the `$cacheKey` of the source that load()
 * returns; a loader that hashes the content only never gets a cached source.
 *
 * Thread-safety: no state of its own; the inner loader and pool set the limit.
 *
 * Side effects: reads and writes the PSR-16 pool; a failed write throws
 * CacheException (TM_7060), as Twig does for unwritable caches.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\Loader\CachedLoader;
 * use KaririCode\Template\ValueObject\TemplateName;
 * use Psr\SimpleCache\CacheInterface;
 *
 * $pool = new class implements CacheInterface {
 *     public array $items = [];
 *     public function get(string $key, mixed $default = null): mixed
 *     {
 *         return $this->items[$key] ?? $default;
 *     }
 *     public function set(string $key, mixed $value, mixed $ttl = null): bool
 *     {
 *         $this->items[$key] = $value;
 *
 *         return true;
 *     }
 *     public function delete(string $key): bool { unset($this->items[$key]); return true; }
 *     public function clear(): bool { $this->items = []; return true; }
 *     public function has(string $key): bool { return isset($this->items[$key]); }
 *     public function getMultiple(iterable $keys, mixed $default = null): iterable { return []; }
 *     public function setMultiple(iterable $values, mixed $ttl = null): bool { return false; }
 *     public function deleteMultiple(iterable $keys): bool { return false; }
 * };
 * $loader = new CachedLoader(new ArrayLoader(['invoice' => 'Total: {{ total }}']), $pool, 3600);
 *
 * assert($loader->load(TemplateName::of('invoice'))->content === 'Total: {{ total }}');
 * assert(count($pool->items) === 1);
 * $loader->forget(TemplateName::of('invoice'));
 * assert($pool->items === []);
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — cache adapter decorating any Loader.
 *
 * Spec V4.3.3 §31 (Ecosystem): cache between packages goes through PSR-16.
 *
 * References: ADR-003; SPEC-001 §2.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final class CachedLoader implements Loader
{
    private const string PREFIX = 'tpl_src_';

    /** First string of each entry: it names the fields and their order. An entry with another one, or without it, is a miss. */
    private const string LAYOUT = '5.3';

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
            $stored = $cache->set(key: $key, value: [self::LAYOUT, $source->content, $source->format->value, $source->path], ttl: $this->ttlSeconds);
        } catch (\Throwable $exception) {
            throw CacheException::writeFailed($key, $exception);
        }

        if (!$stored) {
            throw CacheException::writeFailed($key);
        }
    }

    private static function rebuild(TemplateName $name, mixed $entry): ?TemplateSource
    {
        if (!is_array($entry) || !array_is_list($entry) || count($entry) !== 4 || $entry[0] !== self::LAYOUT) {
            return null;
        }

        [, $content, $format, $path] = $entry;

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
