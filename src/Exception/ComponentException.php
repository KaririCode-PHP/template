<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * Component registry misuse (codes 7050–7059): unknown component, invalid
 * props, duplicate registration.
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
 * use KaririCode\Template\Core\Component\ComponentDefinition;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Exception\ComponentException;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['card' => '{{ total }}', 'page' => '<x-total />']));
 * $props = ['total' => ['type' => 'int', 'required' => true]];
 * $engine->addComponentTemplate('total', 'card', new ComponentDefinition('total', $props));
 *
 * try {
 *     $engine->render('page');
 * } catch (ComponentException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused) && $refused->subject === 'total' && $refused->prop === 'total');
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failures.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Configuration family.
 *
 * References: ADR-012; SPEC-001 §6.
 *
 * @see \KaririCode\Template\Core\Component\ComponentRegistry
 *
 * @api
 */
final class ComponentException extends ConfigurationException implements TemplateException
{
    /** The prop that is missing or of another type. */
    public private(set) ?string $prop = null;

    /** The type the prop's schema declares. */
    public private(set) ?string $expectedType = null;

    /** The debug type of the value given. */
    public private(set) ?string $givenType = null;

    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function notFound(string $name): self
    {
        return new self(code: TmCode::ComponentNotFound, message: 'Component not found', subject: $name);
    }

    public static function requiredPropMissing(string $name, string $prop): self
    {
        $invalid = new self(code: TmCode::InvalidComponentProps, message: 'Invalid component props: required prop ' . self::quote($prop) . ' is missing', subject: $name);
        $invalid->prop = $prop;

        return $invalid;
    }

    public static function propOfAnotherType(string $name, string $prop, string $expectedType, string $givenType): self
    {
        $invalid = new self(code: TmCode::InvalidComponentProps, message: 'Invalid component props: prop ' . self::quote($prop) . " expects {$expectedType}, got {$givenType}", subject: $name);
        $invalid->prop = $prop;
        $invalid->expectedType = $expectedType;
        $invalid->givenType = $givenType;

        return $invalid;
    }

    public static function alreadyRegistered(string $name): self
    {
        return new self(code: TmCode::ComponentAlreadyRegistered, message: 'Component already registered', subject: $name);
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: use requiredPropMissing() or propOfAnotherType() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function invalidProps(string $name, string $detail): self
    {
        return new self(code: TmCode::InvalidComponentProps, message: "Invalid component props: {$detail}", subject: $name);
    }
}
