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
 * Loads templates from the filesystem.
 *
 * Searches registered paths in priority order. The first match wins.
 * Template name "layouts/base" resolves to "{path}/layouts/base.{ext}".
 *
 * Preconditions: each path must be a readable directory; names cannot leave it, because
 * TemplateName rejects traversal.
 *
 * Thread-safety: immutable; reads the filesystem on each call.
 *
 * Side effects: reads template files from disk.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\FileLoader;
 * use KaririCode\Template\ValueObject\TemplateName;
 *
 * $dir = sys_get_temp_dir() . '/templates-' . bin2hex(random_bytes(4));
 * mkdir($dir);
 * file_put_contents($dir . '/invoice.html', '<p>{{ total }}</p>');
 *
 * $loader = new FileLoader([$dir]);
 * $source = $loader->load(TemplateName::of('invoice'));
 * $names = iterator_to_array($loader->names(), false);
 *
 * unlink($dir . '/invoice.html');
 * rmdir($dir);
 *
 * assert($source->content === '<p>{{ total }}</p>' && $names === ['invoice']);
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — filesystem adapter behind the Loader port.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): traversal rejected by TemplateName before any filesystem access.
 *
 * References: ADR-003; SPEC-001 §2.
 *
 * @see https://owasp.org/www-community/attacks/Path_Traversal
 *
 * @api
 */
final class FileLoader implements Loader, TemplateCatalog
{
    /** @param list<string> $paths */
    public function __construct(
        private readonly array $paths,
        private readonly string $extension = '.html',
        private readonly FormatType $format = FormatType::Html,
    ) {}

    #[\Override]
    public function load(TemplateName $name): TemplateSource
    {
        foreach ($this->paths as $base) {
            $file = rtrim($base, '/') . '/' . $name->value . $this->extension;

            if (is_file($file)) {
                return TemplateSource::fromFile(path: $file, format: $this->format, name: $name->value);
            }
        }

        throw TemplateNotFoundException::forName($name->value);
    }

    #[\Override]
    public function exists(TemplateName $name): bool
    {
        foreach ($this->paths as $base) {
            if (is_file(rtrim($base, '/') . '/' . $name->value . $this->extension)) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function cacheKey(TemplateName $name): string
    {
        return $this->load($name)->cacheKey;
    }

    /**
     * List all discoverable template names across registered paths.
     *
     * Recursively scans directories for files matching the configured extension.
     * Used by CompileCommand for cache warm-up.
     *
     * @return \Generator<int, string, void, void>
     */
    /** @return \Generator<int, string> */
    #[\Override]
    public function names(): \Generator
    {
        foreach ($this->paths as $base) {
            $base = rtrim($base, '/');

            if (!is_dir($base)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            );

            /** @var mixed $file Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }

                $path = $file->getPathname();

                if (!str_ends_with($path, $this->extension)) {
                    continue;
                }

                // Convert absolute path to relative template name:
                // /var/views/emails/welcome.html → emails/welcome
                $relative = substr($path, strlen($base) + 1);
                $name     = substr($relative, 0, -strlen($this->extension));

                yield $name;
            }
        }
    }
}
