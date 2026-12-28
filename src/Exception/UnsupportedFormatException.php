<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A format string from configuration or the command line does not name a
 * FormatType (code 7003). Raised at the edges that still accept strings.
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
 * use KaririCode\Template\Enum\FormatType;
 * use KaririCode\Template\Exception\UnsupportedFormatException;
 *
 * $option = 'pdf';   // from the command line
 *
 * try {
 *     FormatType::tryFrom($option) ?? throw UnsupportedFormatException::forFormat($option);
 * } catch (UnsupportedFormatException $e) {
 *     $refused = $e->subject;
 * }
 *
 * assert(isset($refused) && $refused === 'pdf');
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failure.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Validation family.
 *
 * References: ADR-004; SPEC-001 §6.
 *
 * @see \KaririCode\Template\Enum\FormatType
 *
 * @api
 */
final class UnsupportedFormatException extends ValidationException implements TemplateException
{
    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function forFormat(string $format): self
    {
        return new self(code: TmCode::UnsupportedFormat, message: 'Unsupported output format (expected html, email, json, text, markdown, rss or atom)', subject: $format);
    }
}
