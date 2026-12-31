<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Loader;

use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Loader\CachedLoader;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CacheException;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
        (new CachedLoader(new ArrayLoader(['emails/welcome' => 'x'], FormatType::Email), $pool))->load(TemplateName::of('emails/welcome'));

        foreach ($pool->items as $key => $entry) {
            self::assertDoesNotMatchRegularExpression('#[{}()/\\\\@:]#', $key);
            self::assertSame(['5.3', 'x', 'email', ''], $entry);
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

    /** @return iterable<string, array{mixed}> */
    public static function damagedEntries(): iterable
    {
        yield 'not a list'        => [['layout' => '5.3', 'content' => 'real', 'format' => 'html', 'path' => '']];
        yield 'a field missing'   => [['5.3', 'real', 'html']];
        yield 'a field too many'  => [['5.3', 'real', 'html', '', '']];
        yield 'another layout'    => [['5.2', 'real', 'html', '']];
        yield 'content, no text'  => [['5.3', ['real'], 'html', '']];
        yield 'format, no text'   => [['5.3', 'real', 1, '']];
        yield 'path, no text'     => [['5.3', 'real', 'html', null]];
        yield 'an unknown format' => [['5.3', 'real', 'php', '']];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('damagedEntries')]
    public function aDamagedEntryIsReadAgainFromTheInnerLoader(mixed $entry): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => 'real']), $pool);
        $loader->load(TemplateName::of('a'));

        foreach (array_keys($pool->items) as $key) {
            $pool->items[$key] = $entry;
        }

        self::assertSame('real', $loader->load(TemplateName::of('a'))->content);
        self::assertSame(2, $pool->sets);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSourceInjectedIntoTheCacheIsNotServed(): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => 'real']), $pool);
        $loader->load(TemplateName::of('a'));

        foreach (array_keys($pool->items) as $key) {
            $pool->items[$key] = ['5.3', '{!! injected !!}', 'html', ''];
        }

        self::assertSame('real', $loader->load(TemplateName::of('a'))->content);
    }

    /** @return iterable<string, array{FormatType}> */
    public static function otherFormats(): iterable
    {
        foreach (FormatType::cases() as $format) {
            if ($format !== FormatType::Html) {
                yield $format->value => [$format];
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('otherFormats')]
    public function aFormatChangedInTheCacheIsNotServed(FormatType $format): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => '{{ name }}']), $pool);
        $loader->load(TemplateName::of('a'));

        foreach (array_keys($pool->items) as $key) {
            $pool->items[$key] = ['5.3', '{{ name }}', $format->value, ''];
        }

        self::assertSame(FormatType::Html, $loader->load(TemplateName::of('a'))->format);
        self::assertSame(2, $pool->sets);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryOfVersion52IsReadAgainFromTheInnerLoader(): void
    {
        $pool   = new ArrayPool();
        $loader = new CachedLoader(new ArrayLoader(['a' => 'real']), $pool);
        $loader->load(TemplateName::of('a'));

        foreach (array_keys($pool->items) as $key) {
            $pool->items[$key] = ['real', 'html', ''];
        }

        self::assertSame('real', $loader->load(TemplateName::of('a'))->content);
        self::assertSame(2, $pool->sets);
        self::assertSame([['5.3', 'real', 'html', '']], array_values($pool->items));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anInnerKeyThatLeavesTheFormatOutNeverServesTheCache(): void
    {
        $inner = new class implements Loader {
            public function load(TemplateName $name): TemplateSource
            {
                return new TemplateSource(name: $name, content: 'real', format: FormatType::Html);
            }

            public function exists(TemplateName $name): bool
            {
                return true;
            }

            public function cacheKey(TemplateName $name): string
            {
                return hash('xxh128', 'real');
            }
        };
        $pool   = new ArrayPool();
        $loader = new CachedLoader($inner, $pool);

        $loader->load(TemplateName::of('a'));
        $loader->load(TemplateName::of('a'));

        self::assertSame(2, $pool->sets);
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
    public function existenceAndKeysComeFromTheLoaderInsideItAndNeverFromThePool(): void
    {
        $pool   = new ArrayPool();
        $inner  = new ArrayLoader(['a' => 'v1']);
        $loader = new CachedLoader($inner, $pool);
        $key    = $loader->load(TemplateName::of('a'))->cacheKey;

        self::assertTrue($loader->exists(TemplateName::of('a')));
        self::assertFalse($loader->exists(TemplateName::of('b')));
        self::assertSame($key, $loader->cacheKey(TemplateName::of('a')));

        $inner->set('a', 'v2');

        self::assertNotSame($key, $loader->cacheKey(TemplateName::of('a')));
        self::assertSame(1, $pool->sets);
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
