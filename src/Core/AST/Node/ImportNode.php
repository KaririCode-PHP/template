<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% import "lib" as alias %}` or `{% from "lib" import a, b as c %}`.
 *
 * Resolved at compile time by TemplateCompiler (macros are copied into the
 * importing template); never reaches code generation.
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
 * use KaririCode\Template\Core\AST\Node\ImportNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{% import "forms" as f %}');
 * $import = $ast->body[0];
 *
 * assert($import instanceof ImportNode);
 * assert([$import->template, $import->alias] === ['forms', 'f']);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: ADR-007; SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class ImportNode extends Node
{
    public function __construct(
        public readonly string $template,
        public readonly string $alias,
        /** @var array<string, string> source macro name → local name (from-import) */
        public readonly array $names = [],
        public readonly int $line = 0,
        /** the template that the node was read from; null when the parser was not told */
        public readonly ?string $origin = null,
    ) {
        parent::__construct(NodeKind::Import);
    }
}
