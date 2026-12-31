<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\AST\Node;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Enum\NodeKind;

/**
 * `{% spaceless %}…{% endspaceless %}` — removes whitespace between tags.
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
 * use KaririCode\Template\Core\AST\Node\SpacelessNode;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 * use KaririCode\Template\Core\TemplateEngine;
 *
 * $source = '{% spaceless %}<ul> <li>Tea</li> </ul>{% endspaceless %}';
 * assert((new TemplateParser())->parse($source)->body[0] instanceof SpacelessNode);
 *
 * $engine = new TemplateEngine(new ArrayLoader(['menu' => $source]));
 * assert($engine->render('menu')->output === '<ul><li>Tea</li></ul>');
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
final readonly class SpacelessNode extends Node
{
    public function __construct(
        /** @var list<Node> */
        public readonly array $body,
        public readonly int $line = 0,
    ) {
        parent::__construct(NodeKind::Spaceless);
    }
}
