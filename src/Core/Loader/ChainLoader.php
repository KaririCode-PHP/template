<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Loader;

use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Contract\TemplateCatalog;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * Chains multiple loaders; the first one that can resolve the name wins.
 *
 * Typical setup:
 *   ChainLoader([
 *       new ArrayLoader($overrides),   // test/tenant overrides first
 *       new FileLoader($themePaths),   // theme templates
 *       new FileLoader($defaultPaths), // framework defaults last
 *   ])
 *
 * Preconditions: loaders are asked in order; the first that has the name wins.
 *
 * Thread-safety: immutable list; the chained loaders set the limit.
 *
 * Side effects: delegates every read to the inner loaders.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\Loader\ChainLoader;
 * use KaririCode\Template\ValueObject\TemplateName;
 *
 * $theme = new ArrayLoader(['header' => 'Holiday sale']);
 * $defaults = new ArrayLoader(['header' => 'Acme Store', 'footer' => 'Thanks']);
 *
 * $loader = new ChainLoader([$theme, $defaults]);
 *
 * assert($loader->load(TemplateName::of('header'))->content === 'Holiday sale');
 * assert($loader->load(TemplateName::of('footer'))->content === 'Thanks');
 * assert($loader->names() === ['header', 'footer']);
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — combines adapters behind the Loader port.
 *
 * Spec V4.3.3 §28 #2 (Open/Closed): new sources are added without touching the engine.
 *
 * References: SPEC-001 §2.
 *
 * @see \KaririCode\Template\Contract\Loader
 *
 * @api
 */
final class ChainLoader implements Loader, TemplateCatalog
{
    /** @param list<Loader> $loaders */
    public function __construct(private readonly array $loaders) {}

    #[\Override]
    public function load(TemplateName $name): TemplateSource
    {
        foreach ($this->loaders as $loader) {
            if ($loader->exists($name)) {
                return $loader->load($name);
            }
        }
        throw TemplateNotFoundException::forName($name->value);
    }

    #[\Override]
    public function exists(TemplateName $name): bool
    {
        foreach ($this->loaders as $loader) {
            if ($loader->exists($name)) {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function cacheKey(TemplateName $name): string
    {
        foreach ($this->loaders as $loader) {
            if ($loader->exists($name)) {
                return $loader->cacheKey($name);
            }
        }
        return '';
    }

    /** @return list<string> names from every loader that can enumerate, first occurrence wins */
    #[\Override]
    public function names(): array
    {
        $names = [];

        foreach ($this->loaders as $loader) {
            if ($loader instanceof TemplateCatalog) {
                foreach ($loader->names() as $name) {
                    $names[$name] = true;
                }
            }
        }

        return array_map('strval', array_keys($names));
    }
}
