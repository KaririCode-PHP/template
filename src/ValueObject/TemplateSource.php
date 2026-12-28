<?php

declare(strict_types=1);

namespace KaririCode\Template\ValueObject;

use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\TemplateNotFoundException;

/**
 * Raw template text with its logical name, output format and origin.
 *
 * `$cacheKey` is the xxh128 hash of the format and the content, the two that
 * decide how a source is compiled — never a filesystem mtime — so caches stay
 * correct in containers and CI where timestamps are reset (ADR-003). It is a get-only virtual hook, which is why this value object
 * is a `final class` with `public readonly` state and not a `readonly class`
 * (Spec V4.3.3 §11, E-040 alternative form).
 *
 * Preconditions: fromFile() requires a readable file.
 *
 * Side effects: fromFile() reads one file; nothing else performs I/O.
 *
 * Example:
 *
 *     $source = TemplateSource::fromString('emails/welcome', 'Hi {{ name }}', FormatType::Text);
 *     $source->cacheKey;   // xxh128 of "text\0Hi {{ name }}"
 *
 * ARFA 1.3 P1: Immutable State Transformation — no writable state after construction.
 *
 * Spec V4.3.3 §11 (Property Hooks, E-007, E-040): computed get hook on a non-readonly class.
 *
 * @see https://www.php.net/manual/en/language.oop5.property-hooks.php
 *
 * @api
 */
final class TemplateSource
{
    public string $cacheKey {
        get => hash('xxh128', "{$this->format->value}\0{$this->content}");
    }

    public function __construct(
        public readonly TemplateName $name,
        public readonly string $content,
        public readonly FormatType $format = FormatType::Html,
        public readonly string $path = '',
    ) {}

    public static function fromString(string $name, string $content, FormatType $format = FormatType::Html): self
    {
        return new self(name: TemplateName::of($name), content: $content, format: $format);
    }

    /**
     * @param string|null $name logical template name; defaults to the file name without extension
     *
     * @throws TemplateNotFoundException when the file does not exist or cannot be read
     */
    public static function fromFile(string $path, FormatType $format = FormatType::Html, ?string $name = null): self
    {
        $logical = $name ?? pathinfo($path, PATHINFO_FILENAME);
        $content = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw TemplateNotFoundException::forName($logical);
        }

        return new self(name: TemplateName::of($logical), content: $content, format: $format, path: $path);
    }
}
