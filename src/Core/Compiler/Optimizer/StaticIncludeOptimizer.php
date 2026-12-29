<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\Optimizer;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\IncludeNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\Expression\ExpressionCompiler;

/**
 * Pass 4 (html/email) — inlines static partials at compile time.
 *
 * An include is inlined when its name is a string literal and the fragment
 * loader returns a parsed partial (the compiler refuses partials that
 * extend, import, or define macros at their top). The generated code keeps include
 * semantics: the context is saved, `with`/`only` applied, and restored
 * afterwards, so `{% set %}` inside the partial never leaks. Nested
 * includes are inlined up to $maxDepth; deeper (or recursive) ones stay
 * runtime includes, guarded by the engine's include-depth limit.
 *
 * Preconditions: the fragment loader returns null for partials that must stay runtime
 * includes (other format, imports, macros at the top, extends).
 *
 * Thread-safety: mutable (depth and counter); one instance per thread.
 *
 * Side effects: calls the fragment loader, which reads templates through a Loader.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\TemplateNode;
 * use KaririCode\Template\Core\Compiler\Optimizer\StaticIncludeOptimizer;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $parser = new TemplateParser();
 * $partials = ['footer' => $parser->parse('<footer>Acme Store</footer>')];
 *
 * $inliner = new StaticIncludeOptimizer(
 *     static fn(string $name): ?TemplateNode => $partials[$name] ?? null,
 * );
 * $inliner->visit($parser->parse('{% include "footer" %}{% include chosen %}'));
 *
 * assert($inliner->inlinedCount === 1);   // a name known only at run time is left alone
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — returns a new tree with partial bodies inlined.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): inlining only; dependency hashing stays in TemplateCompiler.
 *
 * References: ADR-007; SPEC-001 §3.
 *
 * @see \KaririCode\Template\Core\Compiler\TemplateCompiler
 *
 * @api
 */
final class StaticIncludeOptimizer extends AbstractAstTransformer
{
    private int $depth = 0;
    public private(set) int $inlinedCount = 0;

    /** @param (\Closure(string): ?TemplateNode)|null $fragmentLoader */
    public function __construct(
        private readonly ?\Closure $fragmentLoader = null,
        private readonly int $maxDepth = 8,
        private readonly ExpressionCompiler $expressions = new ExpressionCompiler(),
    ) {}

    #[\Override]
    public function visitInclude(IncludeNode $node): Node
    {
        if ($node->inlined !== null
            || $this->fragmentLoader === null
            || $this->depth >= $this->maxDepth
        ) {
            return $node;
        }

        $name = $this->expressions->literalString($node->template);

        if ($name === null) {
            return $node;
        }

        $fragment = ($this->fragmentLoader)($name);

        if ($fragment === null) {
            return $node;
        }

        ++$this->depth;

        try {
            $body = $this->visitList($fragment->body);
        } finally {
            --$this->depth;
        }

        ++$this->inlinedCount;

        return new IncludeNode(template: $node->template, with: $node->with, only: $node->only, ignoreMissing: $node->ignoreMissing, inlined: $body, line: $node->line);
    }

}
