<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Exception\CompiledFileException;
use KaririCode\Template\ValueObject\CompilationResult;

/**
 * Gives the renderers a compiled template as a closure, loaded from a PHP file
 * that this class wrote and verified.
 *
 * A file is named by the SHA-256 of its content, so different templates never
 * share one, equal ones always do, and nothing of a template or its values
 * reaches a path. It is written under a temporary name, with mode 0600, and
 * then renamed: another process sees the whole file or none. Before it is
 * included its content is compared with the compiled code, and a file that
 * differs, or that another user could change, is written again, never run.
 *
 * A closure lives as long as its CompilationResult, so a template is included
 * once for each compilation. When the directory holds more than 4,096 files,
 * writing one removes the oldest until 2,048 remain, except those of the last
 * minute; a file that is missing is written again.
 *
 * Preconditions: compiled code opens with `<?php` and ends in PHP mode, as
 * TemplateCompiler writes it.
 *
 * Thread-safety: safe across processes; one instance serves one thread.
 *
 * Side effects: creates the directory; writes, includes and removes files in it.
 *
 * Example:
 *
 *     $template = (new CompiledFiles(new CompiledDirectory()))->template($compiled);
 *
 * ARFA 1.3 P1: Immutable State Transformation — a file's name fixes its content.
 *
 * Spec V4.3.3 §23 (Injection): PHP runs from a verified file, never from a string.
 *
 * @see https://cwe.mitre.org/data/definitions/95.html
 *
 * @internal
 */
final class CompiledFiles
{
    private const int MOST_FILES = 4096;
    private const int FILES_LEFT = 2048;
    private const int SECONDS_KEPT = 60;

    /** What the temporary name of a file starts with; six letters and digits follow. */
    private const string TEMPORARY = 'kc-template-';

    /** On one line with the first of the compiled code, whose line numbers stay. */
    private const string OPENING = '<?php return static function (array $__ctx, array $__globals, array $__filters, array $__fns, \\'
        . ComponentRegistry::class . ' $__components, \Closure $__includer, \Closure $__access): void { ?>';
    private const string CLOSING = "\n};\n";

    /** @var \WeakMap<object, mixed> the closure of each CompilationResult still in use */
    private \WeakMap $templates;

    public function __construct(private readonly CompiledDirectory $directory)
    {
        $this->templates = new \WeakMap();
    }

    /** @throws CompiledFileException when the directory is refused or the file cannot be written */
    public function template(CompilationResult $compiled): \Closure
    {
        $template = self::closure($this->templates[$compiled] ?? null);

        if ($template === null) {
            $template                   = $this->load(self::OPENING . $compiled->compiledCode . self::CLOSING);
            $this->templates[$compiled] = $template;
        }

        return $template;
    }

    private function load(string $code): \Closure
    {
        $directory = $this->directory->path();
        $path      = $directory . '/' . hash('sha256', $code) . '.php';
        $template  = CompiledDirectory::isPrivateFile($path) && @file_get_contents($path) === $code ? self::included($path) : null;

        if ($template === null) {
            self::write(directory: $directory, path: $path, code: $code);
            $template = self::included($path);
        }

        return $template ?? throw CompiledFileException::fileNotWritten($directory);
    }

    /** The closure that the file returns; null when another process removed the file. */
    private static function included(string $path): ?\Closure
    {
        return self::closure(file_exists($path) ? include $path : null);
    }

    private static function closure(mixed $value): ?\Closure
    {
        return $value instanceof \Closure ? $value : null;
    }

    private static function write(string $directory, string $path, string $code): void
    {
        // With mode 0600 from the start, whatever the umask is. PHP takes another directory when it cannot write to this one.
        $temporary = (string) @tempnam($directory, self::TEMPORARY);

        if (dirname($temporary) !== $directory || @file_put_contents($temporary, $code) !== strlen($code) || !@rename($temporary, $path)) {
            @unlink($temporary);

            throw CompiledFileException::fileNotWritten($directory);
        }

        self::removeOldest($directory);
    }

    /** Only files with the names this class gives; other content of a configured directory is not touched. */
    private static function removeOldest(string $directory): void
    {
        $entries = scandir($directory);
        $files   = array_filter(
            $entries === false ? [] : $entries,
            static fn(string $entry): bool => preg_match('/\A(?:[0-9a-f]{64}\.php|' . self::TEMPORARY . '[0-9A-Za-z]{6})\z/', $entry) === 1,
        );

        if (count($files) <= self::MOST_FILES) {
            return;
        }

        $writtenAt = [];

        foreach ($files as $file) {
            // Another process may remove files at the same time: a missing one counts as the oldest.
            $writtenAt[$directory . '/' . $file] = (int) @filemtime($directory . '/' . $file);
        }

        asort($writtenAt);
        $recent = time() - self::SECONDS_KEPT;

        foreach (array_slice($writtenAt, 0, count($files) - self::FILES_LEFT, true) as $path => $second) {
            if ($second < $recent) {
                @unlink($path);
            }
        }
    }
}
