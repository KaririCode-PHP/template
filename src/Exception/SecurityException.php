<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Validation;

/**
 * A sandboxed template uses something the SecurityPolicy does not allow
 * (codes 7030–7039).
 *
 * Raised before any compiled code runs, so a rejected template never
 * produces partial output. Sandboxed templates are user input, hence the
 * Validation family. policyViolation() serves custom policies; its `$detail`
 * must be fixed text.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $sandboxEngine->render('user-page');
 *     } catch (SecurityException $e) {
 *         $rejected = $e->subject; // the disallowed filter, function, tag or method
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — sandbox rejections carry stable codes.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Validation family.
 *
 * @see https://twig.symfony.com/doc/3.x/sandbox.html
 */
final class SecurityException extends TemplateException implements Validation
{
    public static function policyViolation(string $detail): self
    {
        return self::make(7030, "Security policy violation ({$detail})");
    }

    public static function disallowedFunction(string $name): self
    {
        return self::make(7031, 'Function not allowed by the security policy', $name);
    }

    public static function disallowedFilter(string $name): self
    {
        return self::make(7032, 'Filter not allowed by the security policy', $name);
    }

    public static function disallowedTag(string $name): self
    {
        return self::make(7033, 'Tag not allowed by the security policy', $name);
    }

    public static function disallowedMethod(string $name): self
    {
        return self::make(7034, 'Method call not allowed by the security policy', $name);
    }
}
