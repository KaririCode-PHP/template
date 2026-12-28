<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A sandboxed template uses something the SecurityPolicy does not allow
 * (codes 7030–7039).
 *
 * Raised before any compiled code runs, so a rejected template never
 * produces partial output. Sandboxed templates are user input, hence the
 * Validation family. customRuleBroken() serves custom policies: it quotes the
 * name the application gave its rule, never what the template wrote.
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
 * use KaririCode\Template\Core\EngineOptions;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Enum\RenderMode;
 * use KaririCode\Template\Exception\SecurityException;
 * use KaririCode\Template\Exception\TmCode;
 *
 * $loader = new ArrayLoader(['user-page' => '{{ name|shout }}']);
 * $engine = new TemplateEngine($loader, new EngineOptions(mode: RenderMode::Sandbox));
 * $engine->addFilter('shout', strtoupper(...));   // registered, but not on the policy's list
 *
 * try {
 *     $engine->render('user-page', ['name' => 'Ana']);
 * } catch (SecurityException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused) && $refused->subject === 'shout');
 * assert($refused->errorCode === TmCode::DisallowedFilter);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — sandbox rejections carry stable codes.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Validation family.
 *
 * References: ADR-012; SPEC-001 §8.
 *
 * @see https://twig.symfony.com/doc/3.x/sandbox.html
 *
 * @api
 */
final class SecurityException extends ValidationException implements TemplateException
{
    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    /** The rule of a custom policy that the template breaks, as the application named it. */
    public private(set) ?string $ruleName = null;

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: a custom policy names its rule with customRuleBroken(), and the built-in rules have their named constructors, such as disallowedFunction() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function policyViolation(string $detail): self
    {
        return new self(TmCode::PolicyViolation, "Security policy violation ({$detail})");
    }

    public static function customRuleBroken(string $ruleName): self
    {
        $broken = new self(code: TmCode::PolicyViolation, message: 'Security policy violation (rule ' . self::quote($ruleName) . ')');
        $broken->ruleName = $ruleName;

        return $broken;
    }

    public static function disallowedFunction(string $name): self
    {
        return new self(code: TmCode::DisallowedFunction, message: 'Function not allowed by the security policy', subject: $name);
    }

    public static function disallowedFilter(string $name): self
    {
        return new self(code: TmCode::DisallowedFilter, message: 'Filter not allowed by the security policy', subject: $name);
    }

    public static function disallowedTag(string $name): self
    {
        return new self(code: TmCode::DisallowedTag, message: 'Tag not allowed by the security policy', subject: $name);
    }

    public static function disallowedMethod(string $name): self
    {
        return new self(code: TmCode::DisallowedMethod, message: 'Method call not allowed by the security policy', subject: $name);
    }
}
