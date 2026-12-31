<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Context;

use KaririCode\Template\Exception\RenderException;

/**
 * Immutable, validated context bag passed to the Renderer.
 *
 * Mutations return new instances (P1 ARFA 1.3: Immutable State Transformation).
 * Optional schema validation is performed on construction when a ContextSchema
 * is supplied — this prevents entire render-then-discover-missing-variable cycles.
 *
 * DPO integration: DPO/readonly objects are flattened into the context
 * automatically via DpoContextAdapter before validation.
 *
 * Thread-safety: immutable.
 *
 * References: SPEC-001 §5.
 *
 * @see DpoContextAdapter — bridges readonly/DPO objects into context
 * @see ContextSchema     — typed schema contract
 *
 * Preconditions: a schema, when given, is enforced on creation and on every derived
 * context (TM_7021).
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Context\TemplateContext;
 *
 * $first = TemplateContext::of(['customer' => 'Ana']);
 * $second = $first->with('page', 2);
 *
 * assert($second->get('page') === 2);
 * assert($first->has('page') === false);
 * assert($second->without('customer')->get('customer', 'guest') === 'guest');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — derivations return new, re-validated instances.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-004): named constructor `of()`; derived contexts re-validated.
 *
 * @see \KaririCode\Template\Core\Context\ContextSchema
 *
 * @api
 */
final readonly class TemplateContext
{
    /** @param array<string, mixed> $variables */
    private function __construct(
        public array $variables,
        private ?ContextSchema $schema = null,
    ) {}

    /** @param array<string, mixed> $variables */
    public static function of(array $variables, ?ContextSchema $schema = null): self
    {
        if ($schema === null) {
            return new self($variables);
        }

        $context = new self(array_replace($schema->defaults(), $variables), $schema);
        $context->validateAgainstSchema($schema);

        return $context;
    }

    public static function empty(): self
    {
        return new self([]);
    }

    // ── Access ───────────────────────────────────────────────────────────

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->variables[$name] ?? $default;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->variables);
    }


    // ── Derivation (returns a new, re-validated instance) ────────────────

    public function with(string $name, mixed $value): self
    {
        return $this->derive(array_replace($this->variables, [$name => $value]));
    }

    /** @param array<string, mixed> $variables */
    public function merge(array $variables): self
    {
        return $this->derive(array_replace($this->variables, $variables));
    }

    public function without(string ...$names): self
    {
        $variables = $this->variables;

        foreach ($names as $name) {
            unset($variables[$name]);
        }

        return $this->derive($variables);
    }

    /**
     * Derived contexts keep the schema and are validated again, so a context
     * that passed validation can never be turned into an invalid one.
     *
     * @param array<string, mixed> $variables
     */
    private function derive(array $variables): self
    {
        $context = new self($variables, $this->schema);

        if ($this->schema !== null) {
            $context->validateAgainstSchema($this->schema);
        }

        return $context;
    }

    // ── Schema validation ────────────────────────────────────────────────

    private function validateAgainstSchema(ContextSchema $schema): void
    {
        foreach ($schema->requiredKeys() as $key) {
            if (!$this->has($key)) {
                throw RenderException::requiredVariableMissing(template: 'context', variable: $key);
            }
        }

        $types = $schema->types();

        foreach (array_map('strval', array_keys($types)) as $key) {
            $type = $types[$key];

            if ($this->has($key) && !ContextSchema::matches($this->get($key), $type)) {
                throw RenderException::variableOfAnotherType(template: 'context', variable: $key, expectedType: $type, givenType: get_debug_type($this->get($key)));
            }
        }
    }
}
