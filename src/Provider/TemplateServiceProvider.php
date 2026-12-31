<?php

declare(strict_types=1);

namespace KaririCode\Template\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Template\Contract\Engine;
use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Core\Console\CompileCommand;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Loader\CachedLoader;
use KaririCode\Template\Core\Loader\ChainLoader;
use KaririCode\Template\Core\Loader\FileLoader;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\ExtensionException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Registers the template engine and its CLI command in a KaririCode container.
 *
 * Two-phase contract: register() only binds factories; nothing is resolved
 * until the engine is first requested. When the container has PSR-14,
 * PSR-3 or PSR-16 services bound, the engine uses them — unless the given
 * EngineOptions already configure an integration, which then wins and the
 * container entry is not read. An entry it reads that has another type is refused with ExtensionException (TM_7044), never
 * skipped.
 *
 * Preconditions: register() only binds; nothing is resolved before boot().
 *
 * Thread-safety: immutable; register once, at boot.
 *
 * Side effects: register() writes bindings into the container; boot() does nothing.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\Template\Core\Console\CompileCommand;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Provider\TemplateServiceProvider;
 *
 * $container = new class implements BindableContainer {
 *     private array $bound = [];
 *     public function get(string $id): mixed { return $this->bound[$id](); }
 *     public function has(string $id): bool { return isset($this->bound[$id]); }
 *     public function bind(
 *         string $abstract,
 *         callable|string|null $concrete,
 *         bool $singleton = false,
 *     ): void
 *     {
 *         $this->bound[$abstract] = $concrete;
 *     }
 *     public function instance(string $abstract, mixed $value): void {}
 * };
 * $provider = new TemplateServiceProvider([__DIR__ . '/templates']);
 * $provider->register($container);
 * $provider->boot();
 *
 * assert($container->get(TemplateEngine::class) instanceof TemplateEngine);
 * assert($container->has(CompileCommand::class));
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — configuration mapped to adapters at the edge.
 *
 * Spec V4.3.3 §31 (Ecosystem): implements kariricode/contract DI\ServiceProvider.
 *
 * References: ADR-009; SPEC-001 §2.
 *
 * @see \KaririCode\Contract\DI\ServiceProvider
 *
 * @api
 */
final class TemplateServiceProvider implements ServiceProvider
{
    /** @param list<string> $paths template directories, in override order */
    public function __construct(
        private readonly array $paths,
        private readonly EngineOptions $options = new EngineOptions(),
        private readonly FormatType $format = FormatType::Html,
        private readonly string $extension = '.html',
    ) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(abstract: TemplateEngine::class, concrete: fn(): TemplateEngine => $this->engine($container), singleton: true);
        $container->bind(abstract: Engine::class, concrete: static fn(): mixed => $container->get(TemplateEngine::class), singleton: true);
        $container->bind(abstract: CompileCommand::class, concrete: static function () use ($container): CompileCommand {
            $engine = $container->get(TemplateEngine::class);
            // The container returns mixed, which the analysers narrow only from a
            // check; TemplateEngine is bound just above, so this one holds (E-077).
            assert($engine instanceof TemplateEngine);

            return new CompileCommand(compiler: $engine->compiler, loader: $engine->loader, engineOptions: $engine->options);
        }, singleton: true);
    }

    #[\Override]
    public function boot(): void {}

    private function engine(BindableContainer $container): TemplateEngine
    {
        $loaders = array_map(
            fn(string $path): Loader => new FileLoader(paths: [$path], extension: $this->extension, format: $this->format),
            $this->paths,
        );
        $loader  = count($loaders) === 1 ? $loaders[0] : new ChainLoader($loaders);
        $cache   = self::optional($container, CacheInterface::class);

        return new TemplateEngine(
            $cache === null ? $loader : new CachedLoader($loader, $cache),
            $this->options->withIntegrations(
                $this->options->events ?? self::optional($container, EventDispatcherInterface::class),
                $this->options->logger ?? self::optional($container, LoggerInterface::class),
            ),
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T|null
     *
     * @throws ExtensionException TM_7044 when the entry is not a $id
     */
    private static function optional(BindableContainer $container, string $id): ?object
    {
        if (!$container->has($id)) {
            return null;
        }

        /** @var mixed $service the container returns mixed; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $service = $container->get($id);

        return $service instanceof $id ? $service : throw ExtensionException::integrationOfAnotherType($id);
    }
}
