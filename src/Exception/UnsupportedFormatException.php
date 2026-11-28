<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Validation;

/**
 * A format string from configuration or the command line does not name a
 * FormatType (code 7003). Raised at the edges that still accept strings.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $format = FormatType::tryFrom($option) ?? throw UnsupportedFormatException::forFormat($option);
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failure.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Validation family.
 *
 * @see \KaririCode\Template\Enum\FormatType
 */
final class UnsupportedFormatException extends TemplateException implements Validation
{
    public static function forFormat(string $format): self
    {
        return self::make(7003, 'Unsupported output format (expected html, email, json, text, markdown, rss or atom)', $format);
    }
}
