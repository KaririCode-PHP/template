<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Context;

/**
 * Typed schema contract for a TemplateContext.
 *
 * The schema declares required keys and optional type constraints.
 * It is evaluated at TemplateContext construction time, preventing
 * render-then-discover-missing-variable cycles.
 *
 * This is the single feature that no competitor (Twig, Blade, Latte, Plates)
 * provides — typed, pre-render context validation.
 *
 * Preconditions: types are PHP type names; defaults fill only absent keys.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Context\ContextSchema;
 * use KaririCode\Template\Core\Context\TemplateContext;
 *
 * $schema = new ContextSchema(
 *     required: ['customer'],
 *     types: ['page' => 'int'],
 *     defaults: ['page' => 1],
 * );
 *
 * $context = TemplateContext::of(['customer' => 'Ana'], $schema);
 *
 * assert($context->get('page') === 1);
 * assert(ContextSchema::matches('2', 'int') === false);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — schemas are immutable values.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): declarative validation; failures raise TM_7021.
 *
 * References: SPEC-001 §5.
 *
 * @see \KaririCode\Template\Core\Context\TemplateContext
 *
 * @api
 */
final readonly class ContextSchema
{
    /**
     * @param array<string>        $required  Keys that must be present
     * @param array<string, string> $types     key → PHP type string (e.g. 'string', 'int', UserDTO::class)
     * @param array<string, mixed>  $defaults  Default values injected when key is absent
     */
    public function __construct(
        private array $required = [],
        private array $types = [],
        private array $defaults = [],
    ) {}

    /** @return array<string> */
    public function requiredKeys(): array
    {
        return $this->required;
    }

    /** @return array<string, string> */
    public function types(): array
    {
        return $this->types;
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return $this->defaults;
    }

    public static function require(string ...$keys): self
    {
        return new self(required: $keys);
    }

    /** True when $value satisfies a PHP type name (scalar keyword, pseudo-type or class/interface). */
    public static function matches(mixed $value, string $type): bool
    {
        return match ($type) {
            'string'   => is_string($value),
            'int'      => is_int($value),
            'float'    => is_float($value) || is_int($value),
            'bool'     => is_bool($value),
            'array'    => is_array($value),
            'object'   => is_object($value),
            'null'     => $value === null,
            'callable' => is_callable($value),
            'iterable' => is_iterable($value),
            'mixed'    => true,
            default    => $value instanceof $type,
        };
    }
}
