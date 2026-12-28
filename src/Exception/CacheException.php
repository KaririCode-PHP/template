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
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\Loader\CachedLoader;
 * use KaririCode\Template\Exception\CacheException;
 * use KaririCode\Template\Exception\TmCode;
 * use KaririCode\Template\ValueObject\TemplateName;
 * use Psr\SimpleCache\CacheInterface;
 *
 * $full = new class implements CacheInterface {
 *     public function get(string $key, mixed $default = null): mixed { return $default; }
 *     public function set(string $key, mixed $value, $ttl = null): bool { return false; }
 *     public function delete(string $key): bool { return true; }
 *     public function clear(): bool { return true; }
 *     public function has(string $key): bool { return false; }
 *     public function getMultiple(iterable $keys, mixed $default = null): iterable { return []; }
 *     public function setMultiple(iterable $values, $ttl = null): bool { return false; }
 *     public function deleteMultiple(iterable $keys): bool { return true; }
 * };
 * $loader = new CachedLoader(new ArrayLoader(['invoice' => 'Total']), $full);
 *
 * try {
 *     $loader->load(TemplateName::of('invoice'));
 * } catch (CacheException $e) {
 *     $refused = $e->errorCode;
 * }
 *
 * assert(isset($refused) && $refused === TmCode::CacheWriteFailed);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — coded failure with the backend error preserved.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Runtime family.
 *
 * References: ADR-011; SPEC-001 §6.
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
