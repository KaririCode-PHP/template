<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

use KaririCode\Template\Exception\CompiledFileException;

/**
 * The directory that holds the PHP of compiled templates, checked on every use
 * so that no other user of the machine can change what the engine runs.
 *
 * It is the one the application configured, or else
 * `kariricode-template-<user id>` under the system temporary directory, whose
 * name another user can predict and take: that is why the checks refuse
 * instead of repairing.
 *
 * Preconditions: the application keeps the parents of a configured directory out
 * of the reach of other users. On Windows, where PHP reports neither the owner nor
 * the permissions of a directory, only the link check applies.
 *
 * Thread-safety: safe across processes: two may create the directory at once.
 *
 * Side effects: path() creates the directory, with mode 0700, when it does not exist.
 *
 * Example:
 *
 *     $path = (new CompiledDirectory('/app/var/templates'))->path();
 *
 * ARFA 1.3 P4: Protocol Agnosticism — the file system stays at the edge of the renderers.
 *
 * Spec V4.3.3 §23 (Injection): the engine runs only files that its own user controls.
 *
 * @see https://cwe.mitre.org/data/definitions/379.html
 *
 * @internal
 */
final readonly class CompiledDirectory
{
    private const int TYPE = 0o170000;
    private const int LINK = 0o120000;
    private const int DIRECTORY = 0o040000;
    private const int FILE = 0o100000;
    private const int WRITABLE_BY_OTHERS = 0o022;

    public function __construct(private ?string $configured = null) {}

    /**
     * The absolute path of the directory, created when it is missing.
     *
     * @throws CompiledFileException when it cannot be created, is a link, belongs to another user or is writable by others
     */
    public function path(): string
    {
        // lstat() follows a link whose path ends in a separator.
        $directory = rtrim($this->configured ?? sys_get_temp_dir() . '/kariricode-template-' . self::currentUser(), '/' . DIRECTORY_SEPARATOR);
        $status    = self::status($directory);

        if ($status === null) {
            // The answer of mkdir() does not matter: another process may have created the directory first.
            @mkdir($directory, 0o700, true);
            $status = self::status($directory) ?? throw CompiledFileException::directoryUnavailable($directory);
        }

        $path = realpath($directory);

        return match (true) {
            ($status['mode'] & self::TYPE) === self::LINK                       => throw CompiledFileException::directoryLinked($directory),
            ($status['mode'] & self::TYPE) !== self::DIRECTORY, $path === false => throw CompiledFileException::directoryUnavailable($directory),
            !self::isOfCurrentUser($status)                                     => throw CompiledFileException::directoryOfAnotherUser($directory),
            self::isWritableByOthers($status)                                   => throw CompiledFileException::directoryWritableByOthers($directory),
            default                                                             => $path,
        };
    }

    /** Whether $path is a regular file, not a link, that no other user can change. */
    public static function isPrivateFile(string $path): bool
    {
        $status = self::status($path);

        return $status !== null
            && ($status['mode'] & self::TYPE) === self::FILE
            && self::isOfCurrentUser($status)
            && !self::isWritableByOthers($status);
    }

    /** @return array{mode: int, uid: int}|null the entry itself, never the target of a link; null when there is none */
    private static function status(string $path): ?array
    {
        clearstatcache(true, $path);
        $status = @lstat($path);

        return $status === false ? null : ['mode' => $status['mode'], 'uid' => $status['uid']];
    }

    /** @param array{mode: int, uid: int} $status */
    private static function isOfCurrentUser(array $status): bool
    {
        return DIRECTORY_SEPARATOR === '\\' || $status['uid'] === self::currentUser();
    }

    /** @param array{mode: int, uid: int} $status */
    private static function isWritableByOthers(array $status): bool
    {
        return DIRECTORY_SEPARATOR !== '\\' && ($status['mode'] & self::WRITABLE_BY_OTHERS) !== 0;
    }

    /** The effective user of the process; without ext-posix, the owner of a file it creates; -1, which owns nothing, when that fails too. */
    private static function currentUser(): int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }

        $probe  = tmpfile();
        $status = $probe === false ? false : fstat($probe);

        return $status === false ? -1 : $status['uid'];
    }
}
