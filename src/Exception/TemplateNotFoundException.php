<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\NotFoundException;

/**
 * No loader resolves the requested template name (code 7001).
 *
 * NotFound maps to 404 at an edge. When the name is fixed in application
 * code, a 404 hides a deployment defect; such callers may catch this
 * exception and rethrow it as their own Configuration failure.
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
 * use KaririCode\Template\Exception\TemplateNotFoundException;
 *
 * $engine = new TemplateEngine(new ArrayLoader());
 *
 * try {
 *     $engine->render('emails/refund');
 * } catch (TemplateNotFoundException $e) {
 *     $refused = $e->subject;
 * }
 *
 * assert(isset($refused) && $refused === 'emails/refund');
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failure.
 *
 * Spec V4.3.3 §8.4 (Exception Families): NotFound family.
 *
 * References: ADR-011; SPEC-001 §6.
 *
 * @see \KaririCode\Template\Contract\Loader
 *
 * @api
 */
final class TemplateNotFoundException extends NotFoundException implements TemplateException
{
    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function forName(string $name): self
    {
        return new self(code: TmCode::TemplateNotFound, message: 'Template not found', subject: $name);
    }
}
