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
 * Thread-safety: an interface; the guarantee is that of the implementation.
 *
 * Side effects: implementations may read directory listings.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\ValueObject\TemplateName;
 *
 * $catalog = new ArrayLoader(['emails/welcome' => 'Hi', 'layouts/base' => '<main></main>']);
 * $compiler = new TemplateCompiler();
 *
 * foreach ($catalog->names() as $name) {
 *     $compiled = $compiler->compile($catalog->load(TemplateName::of($name)));   // a CI syntax check
 *     assert($compiled->templateName === $name);
 * }
 *
 * assert($catalog->names() === ['emails/welcome', 'layouts/base']);
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — optional capability of Loader adapters.
 *
 * Spec V4.3.3 §18 (Prohibited Antipatterns): contract named by role, without an `Interface` suffix.
 *
 * References: SPEC-001 §2.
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
