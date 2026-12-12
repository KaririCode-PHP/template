<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

use KaririCode\Template\Exception\SecurityException;
use KaririCode\Template\ValueObject\CompilationResult;

/**
 * Allow-list policy for sandboxed (user-authored) templates.
 *
 * `enforce()` compares the exact metadata the compiler records — tags,
 * filters, functions and explicit method calls — with the allow-lists,
 * before any compiled code runs. Implementations must be deterministic and
 * free of I/O; a rejection throws, so nothing is rendered.
 *
 * Preconditions: enforce() runs before any compiled code executes.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $policy = new DefaultSecurityPolicy(allowedFilters: array_values(array_diff(DefaultSecurityPolicy::FILTERS, ['markdown'])));
 *     new TemplateEngine($loader, new EngineOptions(mode: RenderMode::Sandbox, securityPolicy: $policy));
 *
 * ARFA 1.3 P4: Protocol Agnosticism — policies are pluggable adapters evaluated before execution.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * @see https://twig.symfony.com/doc/3.x/sandbox.html
 *
 * @api
 */
interface SecurityPolicy
{
    /** @var list<string> */
    public array $allowedTags { get; }

    /** @var list<string> */
    public array $allowedFilters { get; }

    /** @var list<string> */
    public array $allowedFunctions { get; }

    /** @var list<string> method names callable as `object.method()`; getters are never implied */
    public array $allowedMethods { get; }

    /** @throws SecurityException on the first construct outside the allow-lists */
    public function enforce(CompilationResult $compiled): void;
}
