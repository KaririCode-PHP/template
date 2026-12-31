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
 * Thread-safety: an interface; an implementation should keep no state per
 * render.
 *
 * Side effects: none required; implementations document their own.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Contract\Component;
 * use KaririCode\Template\Core\Component\ComponentDefinition;
 * use KaririCode\Template\Core\Context\TemplateContext;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 *
 * $badge = new class implements Component {
 *     public ComponentDefinition $definition { get => new ComponentDefinition('badge'); }
 *
 *     public function render(TemplateContext $context, array $props, array $slots): string
 *     {
 *         return '<span class="badge">' . ($slots['default'] ?? '') . '</span>';
 *     }
 * };
 * $engine = new TemplateEngine(new ArrayLoader(['order' => '<x-badge>Paid</x-badge>']));
 * $engine->addComponent($badge);
 *
 * assert($engine->render('order')->output === '<span class="badge">Paid</span>');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — class and template components share one port.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * References: SPEC-001 §4.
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
