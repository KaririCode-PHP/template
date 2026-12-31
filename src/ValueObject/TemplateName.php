<?php

declare(strict_types=1);

namespace KaririCode\Template\ValueObject;

use KaririCode\Template\Exception\InvalidTemplateNameException;

/**
 * Validated logical template name, e.g. `emails/welcome`.
 *
 * Rejected (never silently rewritten): empty names, absolute paths, `.` or
 * `..` segments, empty segments, NUL bytes and characters outside
 * `[A-Za-z0-9/_.-]`. Backslashes are normalised to `/` first. This makes
 * path traversal through loaders impossible by construction.
 *
 * Preconditions: empty, absolute, traversing and illegal names are rejected (TM_7002).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\ValueObject\TemplateName;
 *
 * $name = TemplateName::of('emails\\welcome');
 *
 * assert($name->value === 'emails/welcome');
 * assert($name->namespace() === 'emails');
 * assert($name->withSuffix('.text')->value === 'emails/welcome.text');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — invalid names never become instances.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-004): private constructor plus named constructor `of()`.
 *
 * References: SPEC-001 §8.
 *
 * @see https://owasp.org/www-community/attacks/Path_Traversal
 *
 * @api
 */
final readonly class TemplateName implements \Stringable
{
    private function __construct(
        public string $value,
    ) {}

    /** @throws InvalidTemplateNameException */
    public static function of(string $name): self
    {
        $normalised = str_replace('\\', '/', trim($name));

        if ($normalised === ''
            || str_starts_with($normalised, '/')
            || preg_match('#[^a-zA-Z0-9/_.\-]#', $normalised) === 1
        ) {
            throw InvalidTemplateNameException::forName($name);
        }

        foreach (explode('/', $normalised) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw InvalidTemplateNameException::forName($name);
            }
        }

        return new self($normalised);
    }

    public function withSuffix(string $suffix): self
    {
        return self::of($this->value . $suffix);
    }

    /** Directory part of the name ("emails/welcome" → "emails"). */
    public function namespace(): string
    {
        $slash = strrpos($this->value, '/');

        return $slash === false ? '' : substr($this->value, 0, $slash);
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
