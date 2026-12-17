<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Component;

use KaririCode\Template\Contract\Component;
use KaririCode\Template\Core\Context\TemplateContext;

/**
 * Component whose markup is a template (Blade-style anonymous component).
 *
 * Registered through TemplateEngine::addComponentTemplate(). The renderer
 * closure receives the validated props and rendered slots; the template
 * sees the props as variables and prints slots with `{{ slot("name") }}`
 * or `{% slot "name" %}fallback{% endslot %}`.
 *
 * Preconditions: the renderer closure returns finished markup; slots arrive already
 * rendered.
 *
 * Side effects: whatever the renderer closure does, normally one template render.
 *
 * Example:
 *
 *     $card = new TemplateBackedComponent(
 *         ComponentDefinition::named('card'),
 *         static fn(TemplateContext $context, array $props, array $slots): string => '<div>' . ($slots['default'] ?? '') . '</div>',
 *     );
 *
 * ARFA 1.3 P4: Protocol Agnosticism — template and class components share one port.
 *
 * Spec V4.3.3 §28 #12 (Composition over Inheritance, max 2 levels): the renderer closure is injected.
 *
 * @see https://laravel.com/docs/blade#anonymous-components
 *
 * @api
 */
final class TemplateBackedComponent implements Component
{
    /** @param \Closure(TemplateContext, array<string, mixed>, array<string, string>): string $renderer */
    public function __construct(
        public readonly ComponentDefinition $definition,
        private readonly \Closure $renderer,
    ) {}


    #[\Override]
    public function render(TemplateContext $context, array $props, array $slots): string
    {
        return ($this->renderer)($context, $props, $slots);
    }
}
