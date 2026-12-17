<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * The PSR-16 backend of CachedLoader failed to store a source (code 7060).
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $loader->load(TemplateName::of('page'));
 *     } catch (CacheException $e) {
 *         $backendError = $e->getPrevious();
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — coded failure with the backend error preserved.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Runtime family.
 *
 * @see \KaririCode\Template\Core\Loader\CachedLoader
 *
 * @api
 */
final class CacheException extends RuntimeException implements TemplateException
{
    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function writeFailed(string $key, ?\Throwable $cause = null): self
    {
        return new self(code: TmCode::CacheWriteFailed, message: 'Source cache write failed', subject: $key, previous: $cause);
    }
}
