<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Loader;

use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Contract\TemplateCatalog;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * In-memory template loader for testing and dynamic templates.
 *
 * Thread-safety: mutable through set(); one instance per thread if templates
 * change.
 *
 * References: ADR-003; SPEC-001 §2.
 *
 * @param array<string, string> $templates name → raw source
 *
 * Preconditions: keys are logical template names; set() replaces the content and
 * therefore the cache key.
 *
 * Side effects: set() mutates the in-memory map.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\ValueObject\TemplateName;
 *
 * $loader = new ArrayLoader(['welcome' => 'Hi {{ name }}']);
 * $name = TemplateName::of('welcome');
 * $before = $loader->cacheKey($name);
 *
 * $loader->set('welcome', 'Hello {{ name }}');
 *
 * assert($loader->load($name)->content === 'Hello {{ name }}');
 * assert($loader->cacheKey($name) !== $before);
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — in-memory adapter behind the Loader port.
 *
 * Spec V4.3.3 §28 #7 (Keep It Simple): for tests and overrides.
 *
 * @see \KaririCode\Template\Contract\Loader
 *
 * @api
 */
final class ArrayLoader implements Loader, TemplateCatalog
{
    /** @param array<string, string> $templates */
    public function __construct(private array $templates = [], private readonly FormatType $format = FormatType::Html) {}

    /** @return list<string> */
    #[\Override]
    public function names(): array
    {
        return array_map('strval', array_keys($this->templates));
    }

    public function set(string $name, string $source): void
    {
        $this->templates[$name] = $source;
    }

    #[\Override]
    public function load(TemplateName $name): TemplateSource
    {
        if (!isset($this->templates[$name->value])) {
            throw TemplateNotFoundException::forName($name->value);
        }
        return TemplateSource::fromString(name: $name->value, content: $this->templates[$name->value], format: $this->format);
    }

    #[\Override]
    public function exists(TemplateName $name): bool
    {
        return isset($this->templates[$name->value]);
    }

    #[\Override]
    public function cacheKey(TemplateName $name): string
    {
        return (new TemplateSource(name: $name, content: $this->templates[$name->value] ?? '', format: $this->format))->cacheKey;
    }
}
