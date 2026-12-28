<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

/**
 * A named bundle of filters, functions and globals registered on the engine.
 *
 * Read once, at registration; later changes to the arrays have no effect.
 * Filter and function names are validated at compile time (TM_7017,
 * TM_7018), so a template can only reach what an extension registered.
 *
 * Preconditions: the properties are read once, when the extension is registered.
 *
 * Thread-safety: an interface; the engine reads it once, at registration.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Contract\Extension;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 *
 * $money = new class implements Extension {
 *     public string $name { get => 'money'; }
 *     public array $filters { get => ['usd' => static fn(int $cents): string => '$' . $cents / 100]; }
 *     public array $functions { get => []; }
 *     public array $globals { get => ['shop' => 'Acme']; }
 * };
 * $engine = new TemplateEngine(new ArrayLoader(['total' => '{{ shop }}: {{ cents|usd }}']));
 * $engine->addExtension($money);
 *
 * assert($engine->render('total', ['cents' => 1250])->output === 'Acme: $12.5');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — filters and functions are format-independent.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * References: ADR-008; SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Extension\CoreExtension
 *
 * @api
 */
interface Extension
{
    public string $name { get; }

    /** @var array<string, callable> */
    public array $filters { get; }

    /** @var array<string, callable> */
    public array $functions { get; }

    /** @var array<string, mixed> */
    public array $globals { get; }
}
