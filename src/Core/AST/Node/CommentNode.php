<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{# comment #}` — never produces output; removed by DeadCodeOptimizer.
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
 * use KaririCode\Template\Core\AST\Node\CommentNode;
 * use KaririCode\Template\Core\AST\Node\TextNode;
 * use KaririCode\Template\Core\Compiler\Optimizer\DeadCodeOptimizer;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{# TODO: translate #}Cart');
 * $comment = $ast->body[0];
 *
 * assert($comment instanceof CommentNode);
 * assert(trim($comment->content) === 'TODO: translate');
 * assert((new DeadCodeOptimizer())->visit($ast)->body[0] instanceof TextNode);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — promoted readonly properties only.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): structural value type of the template AST.
 *
 * References: SPEC-001 §4.
 *
 * @see \KaririCode\Template\Core\Parser\TemplateParser
 *
 * @api
 */
final readonly class CommentNode extends Node
{
    public function __construct(
        public readonly string $content,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Comment);
    }
}
