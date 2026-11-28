<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Root of every exception thrown by the Template component.
 *
 * Each concrete exception implements exactly one family of
 * `KaririCode\Contract\Exception` (NotFound, Validation, Configuration or
 * Runtime), so an edge maps it to a status without knowing this component.
 * `getCode()` returns the integer code (7001–7099); the message starts with
 * the same code as `[TM_70xx]`.
 *
 * Messages contain fixed text and the location (template and line) only.
 * The value that caused the failure — a name that was not found or was
 * rejected, an expression, a token, a format — is kept in `$subject` and is
 * never written into the message, because messages reach logs.
 *
 * Error code ranges:
 *   7001-7009  Loading & configuration (not found, invalid name, unsupported format)
 *   7010-7019  Compilation (tokenization, syntax, inheritance, unknown names)
 *   7020-7029  Rendering (execution, context validation, include depth)
 *   7030-7039  Security (sandbox policy)
 *   7040-7049  Extensions (filters, functions)
 *   7050-7059  Components
 *   7060-7069  Cache
 *
 * Ecosystem allocation (non-overlapping, partial map):
 *   1000-1499  AsyncHelper
 *   2000-2499  EventLoop
 *   3000-3049  Async
 *   4000-4099  Queue
 *   7000-7099  Template (this package)
 *   7100-7199  CircuitBreaker
 *   7300-7499  Authorization
 *   8100-8199  EventDispatcher
 *   8200-8249  Observability
 *   8300-8399  RateLimiter
 *   9200-9399  CLI
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->render('pages/' . $slug);
 *     } catch (\KaririCode\Contract\Exception\NotFound $e) {
 *         // 404 — $e->subject holds the name that was not found
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — stable, machine-readable codes.
 *
 * Spec V4.3.3 §8.4 (Exception Families): one family per exception; messages without rejected values (E-047).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#name-status-codes
 */
abstract class TemplateException extends \RuntimeException implements ExceptionInterface
{
    /** The identifier or value the failure refers to; never part of the message. */
    public protected(set) ?string $subject = null;

    /** Final so that `new static()` in the factories is safe for every subclass. */
    final public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    protected static function make(int $code, string $message, ?string $subject = null, ?\Throwable $previous = null): static
    {
        $exception          = new static(sprintf('[TM_%04d] %s', $code, $message), $code, $previous);
        $exception->subject = $subject;

        return $exception;
    }
}
