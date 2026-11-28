<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * Extension registry misuse (codes 7040–7049): duplicate registration or a
 * runtime lookup of a name that was never registered.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->addExtension(new CoreExtension());
 *     } catch (ExtensionException $e) {
 *         $name = $e->subject; // TM_7040: already registered
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failures.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Configuration family.
 *
 * @see \KaririCode\Template\Extension\ExtensionRegistry
 */
final class ExtensionException extends TemplateException implements Configuration
{
    public static function alreadyRegistered(string $name): self
    {
        return self::make(7040, 'Extension already registered', $name);
    }

    public static function filterNotFound(string $name): self
    {
        return self::make(7041, 'Filter not found', $name);
    }

    public static function functionNotFound(string $name): self
    {
        return self::make(7042, 'Function not found', $name);
    }

    public static function invalidAstProcessor(): self
    {
        return self::make(7043, 'The AST processor must return a TemplateNode');
    }
}
