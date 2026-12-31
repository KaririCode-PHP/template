<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Component;

use KaririCode\Template\Core\Context\ContextSchema;
use KaririCode\Template\Exception\ComponentException;

/**
 * Immutable description of a component: name, props schema, slot names.
 *
 * The definition is the single source of truth for what a component accepts.
 * Props validation is performed by ComponentRegistry::render() before
 * delegating to Component::render().
 *
 * Preconditions: a prop type is a PHP type name (string, int, array or a class name)
 * checked with ContextSchema::matches().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Component\ComponentDefinition;
 *
 * $alert = new ComponentDefinition('alert', [
 *     'message' => ['type' => 'string', 'required' => true],
 *     'level'   => ['type' => 'string', 'default' => 'info'],
 * ]);
 *
 * $props = $alert->resolveProps(['message' => 'Payment received']);
 *
 * assert($props === ['message' => 'Payment received', 'level' => 'info']);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — a component contract never changes after boot.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): props validated before every render.
 *
 * References: SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Component\ComponentRegistry
 *
 * @api
 */
final readonly class ComponentDefinition
{
    /**
     * @param array<string, array{type?: string, required?: bool, default?: mixed}> $propsSchema
     * @param array<string> $slotNames
     */
    public function __construct(
        public string $name,
        public array $propsSchema = [],
        public array $slotNames = ['default'],
        public string $description = '',
    ) {}

    public static function named(string $name): self
    {
        return new self($name);
    }

    /**
     * Validate and fill props against this definition.
     *
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed> Validated + default-filled props
     *
     * @throws \KaririCode\Template\Exception\ComponentException on validation failure
     */
    public function resolveProps(array $props): array
    {
        $resolved = $props;

        foreach (array_map('strval', array_keys($this->propsSchema)) as $name) {
            $schema = $this->propsSchema[$name];

            if (!array_key_exists($name, $props)) {
                if ($schema['required'] ?? false) {
                    throw ComponentException::requiredPropMissing(name: $this->name, prop: $name);
                }

                /** @psalm-suppress MixedAssignment props are arbitrary values by design, and Psalm reports any mixed assignment (E-077) */
                $resolved[$name] = $schema['default'] ?? null;

                continue;
            }

            $type = $schema['type'] ?? 'mixed';

            if (!ContextSchema::matches($props[$name], $type)) {
                throw ComponentException::propOfAnotherType(name: $this->name, prop: $name, expectedType: $type, givenType: get_debug_type($props[$name]));
            }
        }

        return $resolved;
    }
}
