<?php

declare(strict_types=1);

namespace KaririCode\Template\ValueObject;

/**
 * Markup already safe for HTML text context.
 *
 * Returned by HTML-producing filters (`raw`, `e`, `nl2br`, `markdown`),
 * macros and `{% set %}` captures. The HTML escaper emits it verbatim in
 * text context only; attribute, script, style and URL contexts still escape
 * it, so "safe HTML" can never break out of a JavaScript or URL context.
 *
 * Preconditions: the wrapped markup must already be safe for HTML text context.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\ValueObject\SafeString;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['status' => '{{ state|badge }}']));
 * $engine->addFilter('badge', static fn(string $state): SafeString
 *     => new SafeString('<b>' . htmlspecialchars($state, ENT_QUOTES) . '</b>'));
 *
 * assert($engine->render('status', ['state' => 'paid'])->output === '<b>paid</b>');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — the wrapped markup never changes.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): equality by value.
 *
 * References: ADR-005; SPEC-001 §8.
 *
 * @see https://twig.symfony.com/doc/3.x/api.html#markup
 *
 * @api
 */
final readonly class SafeString implements \Stringable
{
    public function __construct(
        public string $value,
    ) {}

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
