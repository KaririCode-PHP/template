<?php

declare(strict_types=1);

namespace KaririCode\Template\Attribute;

/**
 * Marks a public readonly property for export into the TemplateContext.
 *
 * When placed on any property of a DPO or VO, DpoContextAdapter will
 * include only annotated properties (opt-in mode).
 *
 * When no #[TemplateVar] appears on any property of the class, the adapter
 * exports ALL public properties (opt-out mode — zero friction for simple DPOs).
 *
 * Usage:
 *   final readonly class UserDpo {
 *       #[TemplateVar]
 *       public string $name;
 *
 *       #[TemplateVar(alias: 'email_address')]
 *       public string $email;
 *
 *       public string $internalSecret; // excluded — no annotation
 *   }
 *
 * Preconditions: applies to public properties; once one property of a class carries it,
 * unannotated properties are not exported.
 *
 * Side effects: none (metadata read by DpoContextAdapter).
 *
 * Example:
 *
 *     final class UserView
 *     {
 *         #[TemplateVar(alias: 'displayName')]
 *         public string $name = 'Ana';
 *     }
 *
 * ARFA 1.3 P1: Immutable State Transformation — DPO properties are exported as read-only context values.
 *
 * Spec V4.3.3 §5.1 (DPO): opt-in export; `raw` wraps strings in SafeString.
 *
 * @see \KaririCode\Template\Core\Context\DpoContextAdapter
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class TemplateVar
{
    public function __construct(
        /** Override the context key; defaults to the property name. */
        public ?string $alias = null,
        /** When true, the value is passed through EscapeStrategy::None. */
        public bool $raw = false,
    ) {}
}
