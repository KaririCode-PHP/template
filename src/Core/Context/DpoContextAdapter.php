<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Context;

use KaririCode\Template\Attribute\TemplateVar;
use KaririCode\Template\ValueObject\SafeString;

/**
 * Bridges DPOs and readonly value objects into a TemplateContext.
 *
 * Reads public properties annotated with #[TemplateVar] (or all public
 * properties when no annotation is present) and merges them into the context.
 * Nested objects become NESTED arrays, so dot-notation in templates resolves
 * naturally: a property graph user → address → city is reachable as
 * {{ user.address.city }}. An object that contains itself, as a child that knows
 * its parent does, is null where it comes back. A countable traversable such as
 * ArrayObject exports its items, retaining keys and applying the same export
 * rules (including TemplateVar) to its object items. Plain arrays stay unchanged.
 *
 * #[TemplateVar(alias: 'x')] overrides the context key for a property.
 *
 * Preconditions: only public, initialized properties are read; virtual properties are
 * read through their hooks.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads properties through Reflection and iterates countable traversables; never writes them.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Context\DpoContextAdapter;
 * use KaririCode\Template\Core\Context\TemplateContext;
 *
 * final readonly class UserView
 * {
 *     public function __construct(public string $displayName, public object $address) {}
 * }
 *
 * $user = new UserView('Ana Souza', new class {
 *     public string $city = 'Recife';
 * });
 *
 * $context = DpoContextAdapter::merge($user, TemplateContext::empty(), 'user');
 *
 * assert($context->get('user') === ['displayName' => 'Ana Souza', 'address' => ['city' => 'Recife']]);
 * ```
 *
 * ARFA 1.3 DPO pattern: DPOs pass through this adapter before render,
 * enabling {{ user.name }}, {{ order.total }} etc. from typed PHP objects.
 * (Raw objects placed directly in the context also work — the renderer's
 * $__access accessor walks objects too — but the adapter applies #[TemplateVar]
 * opt-in/opt-out and aliasing semantics.)
 *
 * References: SPEC-001 §5.
 *
 * @see TemplateVar — marks a property for context export
 *
 * ARFA 1.3 P1: Immutable State Transformation — objects are exported as immutable context data.
 *
 * Spec V4.3.3 §9 (Serialization, E-001): reads public properties at the boundary; DPOs need no toArray().
 *
 * @see https://www.php.net/manual/en/class.reflectionproperty.php
 *
 * @api
 */
final class DpoContextAdapter
{
    /**
     * Merge the exported properties of $object into $context.
     *
     * @param object         $object  A DPO, DTO, or readonly class instance
     * @param TemplateContext $context Existing context to merge into
     * @param string|null    $prefix  Optional namespace: 'user' → {{ user.name }}
     */
    public static function merge(object $object, TemplateContext $context, ?string $prefix = null): TemplateContext
    {
        $variables = self::extractVariables($object);

        if ($prefix !== null) {
            $variables = [$prefix => $variables];
        }

        return $context->merge($variables);
    }

    /**
     * @param array<int, true> $around ids of the objects that contain $object, on the way down to it
     *
     * @return array<string, mixed>
     */
    private static function extractVariables(object $object, array $around = []): array
    {
        $around[spl_object_id($object)] = true;

        $reflection    = new \ReflectionClass($object);
        $properties    = $reflection->getProperties(\ReflectionProperty::IS_PUBLIC);
        $hasAnnotation = self::hasAnyTemplateVar($properties);

        $variables = [];

        foreach ($properties as $property) {
            $attributes = $property->getAttributes(TemplateVar::class);

            // Opt-in mode: when any property is annotated, export only annotated ones.
            if ($hasAnnotation && $attributes === []) {
                continue;
            }

            if (!$property->isVirtual() && !$property->isInitialized($object)) {
                continue;
            }

            $key   = self::resolveKey($property->getName(), $attributes);
            /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
            $value = $property->getValue($object);
            $raw   = $attributes !== [] && $attributes[0]->newInstance()->raw;

            /** @psalm-suppress MixedAssignment exported DPO values are arbitrary by design, and Psalm reports any mixed assignment (E-077) */
            $variables[$key] = self::exportValue(value: $value, raw: $raw, around: $around);
        }

        return $variables;
    }

    /**
     * A property value as the template sees it: raw text marked safe, nested
     * objects as nested arrays (NOT flattened dot-keys, so that
     * {{ user.address.city }} resolves through $__access), the rest as is.
     *
     * @param array<int, true> $around ids of the objects that contain $value
     */
    private static function exportValue(mixed $value, bool $raw, array $around): mixed
    {
        return match (true) {
            $raw && (is_string($value) || $value instanceof \Stringable) => new SafeString((string) $value),
            is_object($value) && !$value instanceof \DateTimeInterface && !$value instanceof \Stringable
                => self::exportObject($value, $around),
            default => $value,
        };
    }

    /**
     * @param array<int, true> $around
     *
     * @return array<array-key, mixed>|null
     */
    private static function exportObject(object $value, array $around): ?array
    {
        if (isset($around[spl_object_id($value)])) {
            return null;
        }

        return $value instanceof \Traversable && $value instanceof \Countable
            ? self::exportItems($value, $around)
            : self::extractVariables($value, $around);
    }

    /**
     * @param \Traversable<mixed, mixed>&\Countable $value
     * @param array<int, true> $around
     *
     * @return array<array-key, mixed>
     */
    private static function exportItems(\Traversable&\Countable $value, array $around): array
    {
        $around[spl_object_id($value)] = true;

        return array_map(
            static fn(mixed $item): mixed => self::exportValue(value: $item, raw: false, around: $around),
            iterator_to_array($value),
        );
    }

    /**
     * Resolve the context key for a property, honoring #[TemplateVar(alias:)].
     *
     * @param list<\ReflectionAttribute<TemplateVar>> $attributes
     */
    private static function resolveKey(string $propertyName, array $attributes): string
    {
        if ($attributes === []) {
            return $propertyName;
        }

        $alias = $attributes[0]->newInstance()->alias;

        return $alias ?? $propertyName;
    }

    /** @param list<\ReflectionProperty> $properties */
    private static function hasAnyTemplateVar(array $properties): bool
    {
        foreach ($properties as $property) {
            if ($property->getAttributes(TemplateVar::class) !== []) {
                return true;
            }
        }

        return false;
    }
}
