<?php

declare(strict_types=1);

namespace KaririCode\Template\Contract;

/**
 * A loader that can enumerate the template names it resolves.
 *
 * Used by `template:compile` to validate every template in CI. Loaders that
 * cannot enumerate (a remote store, a database without a listing query)
 * simply do not implement it.
 *
 * Preconditions: names() yields logical names accepted by TemplateName::of().
 *
 * Side effects: implementations may read directory listings.
 *
 * Example:
 *
 *     foreach ((new FileLoader([__DIR__ . '/templates']))->names() as $name) {
 *         echo $name, "\n";   // emails/welcome, layouts/base, …
 *     }
 *
 * ARFA 1.3 P4: Protocol Agnosticism — optional capability of Loader adapters.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * @see \KaririCode\Template\Core\Console\CompileCommand
 *
 * @api
 */
interface TemplateCatalog
{
    /** @return iterable<string> logical template names */
    public function names(): iterable;
}
