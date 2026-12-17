<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A template name is empty, absolute, traversing or contains illegal
 * characters (code 7002). Names are rejected, never rewritten.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     TemplateName::of('../etc/passwd');   // throws; $e->subject === '../etc/passwd'
 *
 * ARFA 1.3 P5: Continuous Observability — coded rejection of unsafe names.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Validation family.
 *
 * @see https://owasp.org/www-community/attacks/Path_Traversal
 *
 * @api
 */
final class InvalidTemplateNameException extends ValidationException implements TemplateException
{
    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function forName(string $name): self
    {
        return new self(code: TmCode::InvalidTemplateName, message: 'Invalid template name (empty, absolute, traversing or illegal characters)', subject: $name);
    }
}
