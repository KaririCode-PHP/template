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
 * Side effects: none.
 *
 * Example:
 *
 *     new ImportNode('forms', 'f', line: 1); // {% import "forms" as f %}
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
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
    ) {
        parent::__construct(NodeKind::Import);
    }
}
