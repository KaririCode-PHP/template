<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Loader;

use KaririCode\Template\Exception\CacheException;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Loader\CachedLoader;
use KaririCode\Template\ValueObject\TemplateName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

/** In-memory PSR-16 pool. */
final class ArrayPool implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $items = [];
    public int $sets = 0;
    public bool $refuseWrites = false;
    public ?\Throwable $throwOnWrite = null;

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->items[$key] ?? $default;
    }

    public function set(string $key, mixed $value, int|\DateInterval|null $ttl = null): bool
    {
        if ($this->throwOnWrite !== null) {
            throw $this->throwOnWrite;
        }

        if ($this->refuseWrites) {
            return false;
        }

        $this->items[$key] = $value;
        ++$this->sets;

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->items[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->items = [];

        return true;
    }

    /** @param iterable<string> $keys */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        foreach ($keys as $key) {
            yield $key => $this->get($key, $default);
        }
    }

    /** @param iterable<string, mixed> $values */
    public function setMultiple(iterable $values, int|\DateInterval|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    /** @param iterable<string> $keys */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return isset($this->items[$key]);
    }
}

#[CoversClass(CachedLoader::class)]
final class CachedLoaderTest extends TestCase
{
    #[Test]
    public function servesCachedSourcesWhileTheContentIsUnchanged(): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => 'v1']), $pool);

        $loader->load(TemplateName::of('a'));
        $loader->load(TemplateName::of('a'));

        self::assertSame(1, $pool->sets);
    }

    #[Test]
    public function neverServesStaleContent(): void
    {
        $inner  = new ArrayLoader(['a' => 'v1']);
        $loader = new CachedLoader($inner, new ArrayPool());
        $loader->load(TemplateName::of('a'));

        $inner->set('a', 'v2');

        self::assertSame('v2', $loader->load(TemplateName::of('a'))->content);
    }

    #[Test]
    public function entriesHoldStringsOnlyAndKeysArePsr16Safe(): void
    {
        $pool = new ArrayPool();
        (new CachedLoader(new ArrayLoader(['emails/welcome' => 'x']), $pool))->load(TemplateName::of('emails/welcome'));

        foreach ($pool->items as $key => $entry) {
            self::assertDoesNotMatchRegularExpression('#[{}()/\\\\@:]#', $key);
            self::assertSame(['x', 'html', ''], $entry);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function foreignOrDamagedEntriesAreIgnored(): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => 'real']), $pool);
        $loader->load(TemplateName::of('a'));

        foreach (array_keys($pool->items) as $key) {
            $pool->items[$key] = new \ArrayObject(['injected']);
        }

        self::assertSame('real', $loader->load(TemplateName::of('a'))->content);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSourceInjectedIntoTheCacheIsNotServed(): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => 'real']), $pool);
        $loader->load(TemplateName::of('a'));

        foreach (array_keys($pool->items) as $key) {
            $pool->items[$key] = ['{!! injected !!}', 'html', ''];
        }

        self::assertSame('real', $loader->load(TemplateName::of('a'))->content);
    }

    #[Test]
    public function forgetRemovesOneTemplate(): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => '1', 'b' => '2']), $pool);
        $loader->load(TemplateName::of('a'));
        $loader->load(TemplateName::of('b'));

        $loader->forget(TemplateName::of('a'));

        self::assertCount(1, $pool->items);
    }

    #[Test]
    public function withoutBackendItIsAPassthrough(): void
    {
        $loader = new CachedLoader(new ArrayLoader(['a' => 'x']));

        self::assertSame('x', $loader->load(TemplateName::of('a'))->content);
    }

    #[Test]
    public function refusedWritesRaise7060(): void
    {
        $pool               = new ArrayPool();
        $pool->refuseWrites = true;

        $this->expectException(CacheException::class);
        $this->expectExceptionCode(7060);

        (new CachedLoader(new ArrayLoader(['a' => 'x']), $pool))->load(TemplateName::of('a'));
    }

    #[Test]
    public function backendExceptionsAreWrappedWithTheCause(): void
    {
        $pool               = new ArrayPool();
        $pool->throwOnWrite = new \RuntimeException('disk full');

        try {
            (new CachedLoader(new ArrayLoader(['a' => 'x']), $pool))->load(TemplateName::of('a'));
            self::fail('Expected CacheException');
        } catch (CacheException $exception) {
            self::assertSame($pool->throwOnWrite, $exception->getPrevious());
            self::assertStringNotContainsString('disk full', $exception->getMessage());
        }
    }
}
