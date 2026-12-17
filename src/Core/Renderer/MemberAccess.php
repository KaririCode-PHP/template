<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Renderer;

/**
 * How compiled templates may reach object members at runtime.
 *
 *   Full                  explicit calls `obj.method()` and Twig-style getter
 *                         fallback for `obj.name` (getName(), isName(), hasName())
 *   ExplicitMethodsOnly   explicit calls only; the sandbox policy has already
 *                         verified every called name against its allow-list
 *   PropertiesOnly        no method is ever invoked
 *
 * Getter fallback is never enabled in the sandbox: `user.name` would call
 * `getName()` without the name appearing in the compiled metadata, which
 * would bypass the policy.
 *
 * Preconditions: chosen once per renderer; sandboxed rendering never uses Full.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new SyncRenderer($extensions, $components, MemberAccess::PropertiesOnly);
 *
 * @internal chosen by TemplateEngine and SandboxRenderer
 *
 * ARFA 1.3 P1: Immutable State Transformation — access modes are immutable enum values.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * @see https://twig.symfony.com/doc/3.x/sandbox.html
 */
enum MemberAccess
{
    case Full;
    case ExplicitMethodsOnly;
    case PropertiesOnly;
}
