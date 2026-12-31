<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Every exception thrown by the Template component: catch it to handle any
 * of them in one place.
 *
 * Each concrete exception extends the kariricode/exception base of exactly
 * one `KaririCode\Contract\Exception` family (NotFound, Validation,
 * Configuration or Runtime), so an edge maps it to a status without knowing
 * this component (ADR-011). `$errorCode` is its TmCode case and `getCode()`
 * the integer (7001–7099); the message starts with the same code as
 * `[TM_70xx]`, written by the base with control characters escaped.
 *
 * Messages contain fixed text and the location (template and line) only.
 * The value that caused the failure — a name that was not found or was
 * rejected, an expression, a token, a format — is kept in `$subject` and is
 * never written into the message, because messages reach logs.
 *
 * The error code ranges are listed on TmCode.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Thread-safety: an interface; the exceptions that implement it are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Exception\NotFound;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Exception\TemplateException;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['pages/about' => 'About us']));
 *
 * try {
 *     $engine->render('pages/pricing');
 * } catch (TemplateException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused) && $refused instanceof NotFound);   // the family: answer 404
 * assert($refused->subject === 'pages/pricing');
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — stable, machine-readable codes.
 *
 * Spec V4.3.3 §8.4 (Exception Families): one family per exception; messages without rejected values (E-047).
 *
 * References: ADR-011; SPEC-001 §6.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#name-status-codes
 *
 * @api
 */
interface TemplateException extends ExceptionInterface
{
    /** The identifier or value the failure refers to; never part of the message (E-047). */
    public ?string $subject { get; }
}
