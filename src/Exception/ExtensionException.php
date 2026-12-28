<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * Extension registry misuse (codes 7040–7049): duplicate registration or a
 * runtime lookup of a name that was never registered, or an integration the
 * container holds under the interface of another type.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Extension\CoreExtension;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Exception\ExtensionException;
 * use KaririCode\Template\Exception\TmCode;
 *
 * $engine = new TemplateEngine(new ArrayLoader());
 *
 * try {
 *     $engine->addExtension(new CoreExtension());   // the engine registered it already
 * } catch (ExtensionException $e) {
 *     $refused = $e->errorCode;
 * }
 *
 * assert(isset($refused) && $refused === TmCode::ExtensionAlreadyRegistered);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failures.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Configuration family.
 *
 * References: ADR-011; SPEC-001 §6.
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

    /** The container entry named by a PSR interface does not implement it; $subject holds the interface. */
    public static function integrationOfAnotherType(string $id): self
    {
        return new self(code: TmCode::InvalidIntegration, message: 'The container entry of an integration does not implement the interface that names it', subject: $id);
    }
}
