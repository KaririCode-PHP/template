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
 * Side effects: none.
 *
 * Example:
 *
 *     final class MoneyExtension implements Extension
 *     {
 *         public string $name { get => 'money'; }
 *         public array $filters { get => ['brl' => fn(mixed $v): string => 'R$ ' . number_format((float) $v, 2, ',', '.')]; }
 *         public array $functions { get => []; }
 *         public array $globals { get => []; }
 *     }
 *
 * ARFA 1.3 P4: Protocol Agnosticism — filters and functions are format-independent.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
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
