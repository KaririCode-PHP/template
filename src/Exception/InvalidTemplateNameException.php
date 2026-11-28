<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Validation;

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
 */
final class InvalidTemplateNameException extends TemplateException implements Validation
{
    public static function forName(string $name): self
    {
        return self::make(7002, 'Invalid template name (empty, absolute, traversing or illegal characters)', $name);
    }
}
