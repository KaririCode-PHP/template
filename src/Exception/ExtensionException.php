<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\ConfigurationException;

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
 * @see \KaririCode\Template\Core\Extension\ExtensionRegistry
 *
 * @api
 */
final class ExtensionException extends ConfigurationException implements TemplateException
{
    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function alreadyRegistered(string $name): self
    {
        return new self(code: TmCode::ExtensionAlreadyRegistered, message: 'Extension already registered', subject: $name);
    }

    public static function filterNotFound(string $name): self
    {
        return new self(code: TmCode::FilterNotFound, message: 'Filter not found', subject: $name);
    }

    public static function functionNotFound(string $name): self
    {
        return new self(code: TmCode::FunctionNotFound, message: 'Function not found', subject: $name);
    }

    public static function invalidAstProcessor(): self
    {
        return new self(TmCode::InvalidAstProcessor, 'The AST processor must return a TemplateNode');
    }
}
