<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The PHP of a compiled template has no safe file to run from (code 7061).
 *
 * The engine runs compiled templates from files. It refuses a directory in
 * which another user could change them, and it stops when a file cannot be
 * written; it never runs a template in another way instead.
 *
 * Preconditions: thrown only through the named factories; the directory stays in
 * $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->render('page');
 *     } catch (CompiledFileException $e) {
 *         $directory = $e->subject; // give EngineOptions a private, writable one
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — coded failure that names the condition the directory breaks.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Runtime family.
 *
 * @see \KaririCode\Template\Core\EngineOptions
 *
 * @api
 */
final class CompiledFileException extends RuntimeException implements TemplateException
{
    private function __construct(string $message, public readonly ?string $subject)
    {
        parent::__construct(errorCode: TmCode::CompiledFileRefused, message: $message);
    }

    public static function directoryUnavailable(string $directory): self
    {
        return new self('Compiled templates cannot be stored (their directory does not exist and cannot be created)', $directory);
    }

    public static function directoryLinked(string $directory): self
    {
        return new self('Compiled templates cannot be stored (their directory is a symbolic link)', $directory);
    }

    public static function directoryOfAnotherUser(string $directory): self
    {
        return new self('Compiled templates cannot be stored (their directory belongs to another user)', $directory);
    }

    public static function directoryWritableByOthers(string $directory): self
    {
        return new self('Compiled templates cannot be stored (their directory is writable by group or others)', $directory);
    }

    public static function fileNotWritten(string $directory): self
    {
        return new self('Compiled templates cannot be stored (writing a file to their directory failed)', $directory);
    }
}
