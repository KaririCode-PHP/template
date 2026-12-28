<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\Console\CompileCommand;
use KaririCode\Template\Contract\Engine;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Event\TemplateCompilationStarted;
use KaririCode\Template\Event\TemplateCompiled;
use KaririCode\Template\Event\TemplateRendered;
use KaririCode\Template\Event\TemplateRenderStarted;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\ExtensionException;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Provider\TemplateServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\AbstractLogger;
use Psr\SimpleCache\CacheInterface;

final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }
}

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{0: mixed, 1: string, 2: array<mixed>}> */
    public array $records = [];

    /** @param array<mixed> $context */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, (string) $message, $context];
    }
}

/** Minimal PSR-16 pool. */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $items = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->items[$key] ?? $default;
    }

    public function set(string $key, mixed $value, int|\DateInterval|null $ttl = null): bool
    {
        $this->items[$key] = $value;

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
        return array_key_exists($key, $this->items);
    }
}

/** Minimal BindableContainer: singletons built once, closures called without arguments. */
final class ArrayContainer implements BindableContainer
{
    /** @var array<string, array{0: callable|string|null, 1: bool}> */
    private array $bindings = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        [$concrete, $singleton] = $this->bindings[$id] ?? throw new \OutOfBoundsException('unbound');
        $value                  = is_callable($concrete) ? $concrete() : null;

        if ($singleton) {
            $this->instances[$id] = $value;
        }

        return $value;
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id]) || array_key_exists($id, $this->instances);
    }

    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        $this->bindings[$abstract] = [$concrete, $singleton];
    }

    public function instance(string $abstract, mixed $value): void
    {
        $this->instances[$abstract] = $value;
    }
}

final class IntegrationsTest extends TestCase
{
    #[Test]
    public function lifecycleIsPublishedAsTypedPsr14Events(): void
    {
        $dispatcher = new RecordingDispatcher();
        $engine     = new TemplateEngine(new ArrayLoader(['t' => 'x']), new EngineOptions(events: $dispatcher));

        $engine->render('t', ['secret' => 'value']);
        $engine->render('t');

        self::assertSame(
            [TemplateCompilationStarted::class, TemplateCompiled::class, TemplateRenderStarted::class, TemplateRendered::class,
                TemplateRenderStarted::class, TemplateRendered::class],
            array_map(static fn(object $e): string => $e::class, $dispatcher->events),
        );

        $started = $dispatcher->events[2];
        self::assertInstanceOf(TemplateRenderStarted::class, $started);
        self::assertSame(['secret'], $started->contextKeys);
        self::assertStringNotContainsString('value', (string) json_encode($dispatcher->events));

        $compiled = $dispatcher->events[3];
        self::assertInstanceOf(TemplateRendered::class, $compiled);
        self::assertFalse($compiled->fromCache);

        $cached = $dispatcher->events[5];
        self::assertInstanceOf(TemplateRendered::class, $cached);
        self::assertTrue($cached->fromCache);
    }

    #[Test]
    public function streamingPublishesItsStartBeforeTheFirstChunk(): void
    {
        $dispatcher = new RecordingDispatcher();
        $engine     = new TemplateEngine(new ArrayLoader(['t' => 'x']), new EngineOptions(events: $dispatcher));

        $chunks = $engine->stream('t');

        self::assertSame(
            [TemplateCompilationStarted::class, TemplateCompiled::class, TemplateRenderStarted::class],
            array_map(static fn(object $e): string => $e::class, $dispatcher->events),
        );
        self::assertSame(['x'], iterator_to_array($chunks, false));
    }

    #[Test]
    public function renderTelemetryUsesPsr3Levels(): void
    {
        $logger = new RecordingLogger();
        $engine = new TemplateEngine(new ArrayLoader(['t' => 'x']), new EngineOptions(logger: $logger, slowRenderThresholdMs: 10_000.0));
        $engine->render('t');
        $engine->render('t');

        $slow = new RecordingLogger();
        (new TemplateEngine(new ArrayLoader(['t' => 'x']), new EngineOptions(logger: $slow, slowRenderThresholdMs: -1.0)))->render('t');

        self::assertSame(['info', 'debug'], array_column($logger->records, 0));
        self::assertSame('warning', $slow->records[0][0]);
        self::assertSame('template.render', $logger->records[0][1]);
    }

    #[Test]
    public function astProcessorsTypedByTheContractRewriteTheTree(): void
    {
        $processor = new class implements Processor {
            public function process(mixed $input): mixed
            {
                return $input instanceof TemplateNode ? new TemplateNode([...$input->body, new TextNode('!')]) : $input;
            }
        };

        $engine = new TemplateEngine(new ArrayLoader(['t' => 'Hi']), new EngineOptions(astProcessor: $processor));

        self::assertSame('Hi!', $engine->render('t')->output);
    }

    #[Test]
    public function anAstProcessorReturningSomethingElseFailsWith7043(): void
    {
        $processor = new class implements Processor {
            public function process(mixed $input): mixed
            {
                return 'not a tree';
            }
        };

        $this->expectException(ExtensionException::class);
        $this->expectExceptionCode(7043);

        (new TemplateEngine(new ArrayLoader(['t' => 'Hi']), new EngineOptions(astProcessor: $processor)))->render('t');
    }

    #[Test]
    public function translationFiltersAreRegisteredAtTheCompositionRoot(): void
    {
        $catalog = ['greeting' => 'Olá'];
        $engine  = new TemplateEngine(new ArrayLoader(['t' => '{{ "greeting"|trans }}, {{ name }}']));
        $engine->addFilter('trans', static fn(mixed $key): string => $catalog[(string) $key] ?? (string) $key);

        self::assertSame('Olá, Ana', $engine->render('t', ['name' => 'Ana'])->output);
    }

    #[Test]
    public function configuredIntegrationsWinOverContainerOnes(): void
    {
        $mine    = new RecordingDispatcher();
        $theirs  = new RecordingDispatcher();
        $options = (new EngineOptions(events: $mine))->withIntegrations($theirs, null);

        self::assertSame($mine, $options->events);
        self::assertSame($theirs, (new EngineOptions())->withIntegrations($theirs, null)->events);
    }

    #[Test]
    public function serviceProviderRegistersLazilyAndUsesContainerPsrServices(): void
    {
        $dir = sys_get_temp_dir() . '/kc-provider-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/hello.html', 'Hello {{ name }}');

        try {
            $container  = new ArrayContainer();
            $dispatcher = new RecordingDispatcher();
            $container->instance(EventDispatcherInterface::class, $dispatcher);

            $provider = new TemplateServiceProvider([$dir]);
            $provider->register($container);
            $provider->boot();

            self::assertSame([], $dispatcher->events, 'register() must not resolve anything');

            $engine = $container->get(TemplateEngine::class);
            self::assertInstanceOf(TemplateEngine::class, $engine);
            self::assertSame('Hello Ana', $engine->render('hello', ['name' => 'Ana'])->output);
            self::assertSame($engine, $container->get(Engine::class));
            self::assertInstanceOf(CompileCommand::class, $container->get(CompileCommand::class));
            self::assertNotSame([], $dispatcher->events);
        } finally {
            @unlink($dir . '/hello.html');
            @rmdir($dir);
        }
    }

    #[Test]
    public function severalDirectoriesAreSearchedInOrderAndABoundCacheKeepsTheSources(): void
    {
        $dir = sys_get_temp_dir() . '/kc-provider-' . bin2hex(random_bytes(4));
        mkdir($dir . '/theme', 0o700, true);
        mkdir($dir . '/base', 0o700);
        file_put_contents($dir . '/theme/hello.txt', 'Theme {{ name }}');
        file_put_contents($dir . '/base/hello.txt', 'Base {{ name }}');
        file_put_contents($dir . '/base/bye.txt', 'Bye {{ name }}');

        try {
            $cache     = new ArrayCache();
            $container = new ArrayContainer();
            $container->instance(CacheInterface::class, $cache);
            (new TemplateServiceProvider([$dir . '/theme', $dir . '/base'], format: FormatType::Text, extension: '.txt'))->register($container);

            $engine = $container->get(TemplateEngine::class);
            self::assertInstanceOf(TemplateEngine::class, $engine);
            self::assertSame([], $cache->items);
            self::assertSame('Theme <Ana>', $engine->render('hello', ['name' => '<Ana>'])->output);
            self::assertSame('Bye <Ana>', $engine->render('bye', ['name' => '<Ana>'])->output);
            self::assertCount(2, $cache->items);
        } finally {
            array_map(unlink(...), glob($dir . '/*/*') ?: []);
            array_map(rmdir(...), [$dir . '/theme', $dir . '/base', $dir]);
        }
    }

    #[Test]
    public function anEntryTheGivenOptionsReplaceIsNotRead(): void
    {
        $container = new ArrayContainer();
        $container->instance(EventDispatcherInterface::class, new \stdClass());
        $container->instance(\Psr\Log\LoggerInterface::class, new \stdClass());
        $options = new EngineOptions(events: new RecordingDispatcher(), logger: new \Psr\Log\NullLogger());
        (new TemplateServiceProvider([sys_get_temp_dir()], options: $options))->register($container);

        self::assertInstanceOf(TemplateEngine::class, $container->get(TemplateEngine::class));
    }

    /** @return iterable<string, array{class-string}> */
    public static function integrations(): iterable
    {
        yield 'cache' => [CacheInterface::class];
        yield 'events' => [EventDispatcherInterface::class];
        yield 'logger' => [\Psr\Log\LoggerInterface::class];
    }

    /** @param class-string $id */
    #[Test]
    #[DataProvider('integrations')]
    public function anIntegrationOfAnotherTypeIsRefusedInsteadOfSkipped(string $id): void
    {
        $container = new ArrayContainer();
        $container->instance($id, new \stdClass());
        (new TemplateServiceProvider([sys_get_temp_dir()]))->register($container);

        try {
            $container->get(TemplateEngine::class);
            self::fail('The engine was built without the integration the application bound.');
        } catch (ExtensionException $refused) {
            self::assertSame(7044, $refused->getCode());
            self::assertSame($id, $refused->subject);
        }
    }
}
