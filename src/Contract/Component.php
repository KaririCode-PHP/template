<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

use KaririCode\Template\Core\Component\ComponentDefinition;
use KaririCode\Template\Core\Context\TemplateContext;

/**
 * A reusable piece of markup rendered from `<x-name …>` tags.
 *
 * `render()` receives props already validated against `$definition`
 * (TM_7051 otherwise) and the rendered slots keyed by name. Output is
 * inserted verbatim, so implementations escape what they print.
 *
 * Preconditions: render() receives props already validated against $definition.
 *
 * Side effects: none required; implementations document their own.
 *
 * Example:
 *
 *     final class Badge implements Component
 *     {
 *         public ComponentDefinition $definition { get => new ComponentDefinition('badge'); }
 *
 *         public function render(TemplateContext $context, array $props, array $slots): string
 *         {
 *             return '<span>' . ($slots['default'] ?? '') . '</span>';
 *         }
 *     }
 *
 * ARFA 1.3 P4: Protocol Agnosticism — class and template components share one port.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * @see \KaririCode\Template\Core\Component\TemplateBackedComponent
 *
 * @api
 */
interface Component
{
    public ComponentDefinition $definition { get; }

    /**
     * @param array<string, mixed>  $props validated props, defaults applied
     * @param array<string, string> $slots slot name → rendered markup
     */
    public function render(TemplateContext $context, array $props, array $slots): string;
}
