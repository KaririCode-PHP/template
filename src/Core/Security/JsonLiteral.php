<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Security;

/**
 * The JSON literal of a value, whatever the value is.
 *
 * json_encode() gives nothing at all when one part of a value has no JSON form, such as
 * NAN, INF, a resource or an enum without values. In a script or a JSON document an empty
 * place is a syntax error, which loses everything around it. Such a part is null here, as
 * in JSON.stringify(), and the rest is kept. A value that contains itself, or has more than
 * 512 levels, is null as a whole.
 *
 * Compiled templates call json_encode() themselves, and this class only when that fails.
 *
 * Preconditions: $flags has JSON_INVALID_UTF8_SUBSTITUTE, or text that is not UTF-8 is null.
 *
 * Thread-safety: of() shares nothing between calls.
 *
 * Side effects: calls jsonSerialize() of the objects that have it, more than once
 *   when a part of the value has no JSON form.
 *
 * Example:
 *
 *     $literal = JsonLiteral::of(['price' => NAN, 'name' => 'tea'], 0); // {"price":null,"name":"tea"}
 *
 * ARFA 1.3 P4: Protocol Agnosticism — encoding for an output format at the edge.
 *
 * Spec V4.3.3 §28 #6 (Don't Repeat Yourself): one rule for JSON templates, scripts and the `json` filter.
 *
 * References: ADR-004; ADR-005; SPEC-001 §8.
 *
 * @see https://tc39.es/ecma262/#sec-serializejsonproperty
 *
 * @internal used by compiled templates, EscaperService and CoreExtension
 */
final class JsonLiteral
{
    /** The levels that json_encode() writes at most. */
    private const int LEVELS = 512;

    public static function of(mixed $value, int $flags): string
    {
        if ($value instanceof \Stringable) {
            return self::of((string) $value, $flags);
        }

        $literal = json_encode($value, $flags);

        if ($literal !== false) {
            return $literal;
        }

        try {
            $literal = json_encode(self::writable(value: $value, flags: $flags, level: 0), $flags);
        } catch (\JsonException) {
            return 'null';
        }

        return $literal === false ? 'null' : $literal;
    }

    /**
     * PHP that writes the literal of the value of $value. It calls json_encode() itself and uses the
     * scratch variables `$__v` and `$__j`.
     *
     * @param string $flags the JSON_* constants, as PHP
     */
    public static function expression(string $value, string $flags): string
    {
        return "((\$__j = json_encode((\$__v = {$value}) instanceof \\Stringable ? (string) \$__v : \$__v, {$flags})) !== false"
            . ' ? $__j : \\' . self::class . "::of(\$__v, {$flags}))";
    }

    /**
     * The value with null for every part that JSON has no form for.
     *
     * @throws \JsonException below the last level, which ends the walk through a value that contains itself
     */
    private static function writable(mixed $value, int $flags, int $level): mixed
    {
        if (json_encode($value, $level > self::LEVELS ? $flags | JSON_THROW_ON_ERROR : $flags) !== false) {
            return $value;
        }

        if ($value instanceof \JsonSerializable) {
            return self::writable(value: $value->jsonSerialize(), flags: $flags, level: $level + 1);
        }

        $parts = self::parts($value);

        if ($parts === null) {
            return null;
        }

        $copy = array_map(
            static fn(mixed $part): mixed => self::writable(value: $part, flags: $flags, level: $level + 1),
            $parts,
        );

        return is_object($value) ? (object) $copy : $copy;
    }

    /** @return array<array-key, mixed>|null what json_encode() reads from a list or an object, null for any other value */
    private static function parts(mixed $value): ?array
    {
        return match (true) {
            is_array($value)                                                   => $value,
            $value instanceof \ArrayObject || $value instanceof \ArrayIterator => $value->getArrayCopy(),
            is_object($value) && !$value instanceof \UnitEnum                  => get_object_vars($value),
            default                                                            => null,
        };
    }
}
