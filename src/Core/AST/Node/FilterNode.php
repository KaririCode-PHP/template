<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * One filter application inside an output chain: `|name(arg, …)` or
 * `|name:arg, …`. Arguments are template-expression sources.
 *
 * Preconditions: none beyond the constructor types; expressions are stored as source and
 * compiled later by ExpressionCompiler.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\VariableNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{{ summary|truncate(20, "...") }}');
 * $output = $ast->body[0];
 *
 * assert($output instanceof VariableNode);
 * assert($output->filters[0]->name === 'truncate');
 * assert($output->filters[0]->arguments === ['20', '"..."']);   // sources, compiled later
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: ADR-008; SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class FilterNode extends Node
{
    public function __construct(
        public readonly string $name,
        /** @var list<string> */
        public readonly array $arguments = [],
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Filter);
    }
}
