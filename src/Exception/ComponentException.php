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
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->render('page-with-components');
 *     } catch (ComponentException $e) {
 *         $component = $e->subject;
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failures.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Configuration family.
 *
 * @see \KaririCode\Template\Core\Component\ComponentRegistry
 *
 * @api
 */
final class ComponentException extends ConfigurationException implements TemplateException
{
    private function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function notFound(string $name): self
    {
        return new self(code: TmCode::ComponentNotFound, message: 'Component not found', subject: $name);
    }

    /** @param string $detail names the prop and the expected type, never the value */
    public static function invalidProps(string $name, string $detail): self
    {
        return new self(code: TmCode::InvalidComponentProps, message: "Invalid component props: {$detail}", subject: $name);
    }

    public static function alreadyRegistered(string $name): self
    {
        return new self(code: TmCode::ComponentAlreadyRegistered, message: 'Component already registered', subject: $name);
    }
}
