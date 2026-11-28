<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Configuration;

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
 * @see \KaririCode\Template\Component\ComponentRegistry
 */
final class ComponentException extends TemplateException implements Configuration
{
    public static function notFound(string $name): self
    {
        return self::make(7050, 'Component not found', $name);
    }

    /** @param string $detail names the prop and the expected type, never the value */
    public static function invalidProps(string $name, string $detail): self
    {
        return self::make(7051, "Invalid component props: {$detail}", $name);
    }

    public static function alreadyRegistered(string $name): self
    {
        return self::make(7052, 'Component already registered', $name);
    }
}
