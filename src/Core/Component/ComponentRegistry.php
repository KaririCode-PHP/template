<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Component;

use KaririCode\Template\Contract\Component;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Exception\ComponentException;

/**
 * Registry of named components. Resolves <x-name> tags during rendering.
 *
 * Components are registered by name (matching the #[TemplateComponent] attribute
 * value) and resolved at render time. The registry validates props against the
 * component's ComponentDefinition before delegating to Component::render().
 *
 * Preconditions: component names are unique (TM_7052); register components at boot,
 * before the first render.
 *
 * Thread-safety: mutable; register at boot, one registry per thread.
 *
 * Side effects: register() mutates the registry; render() runs the component's own code.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Component\ComponentDefinition;
 * use KaririCode\Template\Core\Component\ComponentRegistry;
 * use KaririCode\Template\Core\Component\TemplateBackedComponent;
 * use KaririCode\Template\Core\Context\TemplateContext;
 *
 * $registry = new ComponentRegistry();
 * $registry->register(new TemplateBackedComponent(
 *     ComponentDefinition::named('badge'),
 *     static fn(TemplateContext $context, array $props, array $slots): string
 *         => '<span>' . $props['label'] . '</span>',
 * ));
 *
 * $html = $registry->render('badge', TemplateContext::empty(), ['label' => 'new'], []);
 *
 * assert($registry->count === 1 && $html === '<span>new</span>');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — components resolve by name; the engine never depends on their implementation.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): props validated before delegation; codes 7050–7059.
 *
 * References: SPEC-001 §4.
 *
 * @see https://laravel.com/docs/blade#components
 *
 * @api
 */
final class ComponentRegistry
{
    /** @var array<string, Component> */
    private array $components = [];

    public int $count {
        get => count($this->components);
    }

    public function register(Component $component): void
    {
        $name = $component->definition->name;

        if (isset($this->components[$name])) {
            throw ComponentException::alreadyRegistered($name);
        }

        $this->components[$name] = $component;
    }

    public function has(string $name): bool
    {
        return isset($this->components[$name]);
    }

    /**
     * Render a named component with the given props and slots.
     *
     * Compiled templates pass their raw context array; it is wrapped into an
     * immutable TemplateContext before reaching the component.
     *
     * @param TemplateContext|array<string, mixed> $context
     * @param array<string, mixed>                 $props
     * @param array<string, string>                $slots slot-name → rendered content
     */
    public function render(string $name, TemplateContext|array $context, array $props, array $slots): string
    {
        $component = $this->components[$name] ?? throw ComponentException::notFound($name);
        $context   = is_array($context) ? TemplateContext::of($context) : $context;

        return $component->render(context: $context, props: $component->definition->resolveProps($props), slots: $slots);
    }

}
