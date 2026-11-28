<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Runtime;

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
 * @see \KaririCode\Template\Loader\CachedLoader
 */
final class CacheException extends TemplateException implements Runtime
{
    public static function writeFailed(string $key, ?\Throwable $cause = null): self
    {
        return self::make(7060, 'Source cache write failed', $key, $cause);
    }
}
