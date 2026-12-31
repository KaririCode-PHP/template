<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A compiled template failed while rendering (codes 7020–7029).
 *
 * Only foreign throwables are wrapped (7020) — the original is always kept
 * as `getPrevious()` and its message is not copied, since it may contain
 * data. Coded exceptions of this package propagate unchanged.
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
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Exception\RenderException;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['order' => '{{ id|lookup }}']));
 * $engine->addFilter('lookup', static fn(int $id) => throw new UnexpectedValueException('gone'));
 *
 * try {
 *     $engine->render('order', ['id' => 101]);
 * } catch (RenderException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused) && $refused->subject === 'order');
 * assert($refused->getPrevious() instanceof UnexpectedValueException);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — wraps the original throwable.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Runtime family.
 *
 * References: ADR-012; SPEC-001 §6.
 *
 * @see \KaririCode\Template\Core\Renderer\TemplateRuntime
 *
 * @api
 */
final class RenderException extends RuntimeException implements TemplateException
{
    /** The context variable that is missing or of another type. */
    public private(set) ?string $variable = null;

    /** The type the context schema declares. */
    public private(set) ?string $expectedType = null;

    /** The debug type of the value given. */
    public private(set) ?string $givenType = null;

    /** The include depth that was exceeded. */
    public private(set) ?int $maxDepth = null;

    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function executionFailed(string $template, \Throwable $cause): self
    {
        return new self(code: TmCode::RenderFailed, message: "Rendering \"{$template}\" failed", subject: $template, previous: $cause);
    }

    public static function requiredVariableMissing(string $template, string $variable): self
    {
        $invalid = new self(code: TmCode::ContextValidationFailed, message: 'Context validation failed: required variable ' . self::quote($variable) . ' is missing', subject: $template);
        $invalid->variable = $variable;

        return $invalid;
    }

    public static function variableOfAnotherType(string $template, string $variable, string $expectedType, string $givenType): self
    {
        $invalid = new self(code: TmCode::ContextValidationFailed, message: 'Context validation failed: variable ' . self::quote($variable) . " expects {$expectedType}, got {$givenType}", subject: $template);
        $invalid->variable = $variable;
        $invalid->expectedType = $expectedType;
        $invalid->givenType = $givenType;

        return $invalid;
    }

    public static function includeUnavailable(string $template): self
    {
        return new self(code: TmCode::IncludeUnavailable, message: 'Includes are not available in this renderer (render through TemplateEngine)', subject: $template);
    }

    public static function includeDepthExceeded(string $template, int $maxDepth): self
    {
        $exceeded = new self(code: TmCode::IncludeDepthExceeded, message: "Include depth {$maxDepth} exceeded (recursive include?)", subject: $template);
        $exceeded->maxDepth = $maxDepth;

        return $exceeded;
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: use requiredVariableMissing() or variableOfAnotherType() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function contextValidationFailed(string $template, string $detail): self
    {
        return new self(code: TmCode::ContextValidationFailed, message: "Context validation failed: {$detail}", subject: $template);
    }
}
