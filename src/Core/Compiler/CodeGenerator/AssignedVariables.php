<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;

/**
 * Finds the variables to which a loop gives a value.
 *
 * The body of a loop is compiled once, for all of its rounds. What it sets in one round
 * has another value in the next, so nothing that was known of such a variable before the
 * loop holds in the body. The first question about a loop answers those about the loops
 * in it too, so loops in loops are read once and not once for each around them.
 *
 * Preconditions: partials are inlined already; a variable that one of them sets counts too,
 * although it has its old value again after the partial.
 *
 * Thread-safety: mutable; one instance per code generator.
 *
 * Side effects: none; it forgets a loop together with the tree.
 *
 * Example:
 *
 *     $loop = (new TemplateParser())->parse('{% for i in list %}{% set odd = not odd %}{% endfor %}')->body[0];
 *     (new AssignedVariables())->in($loop); // ['odd']
 *
 * ARFA 1.3 P1: Immutable State Transformation — it reads the tree and changes nothing in it.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): only the names; what follows from them is AbstractCodeGenerator's.
 *
 * References: ADR-005.
 *
 * @see \KaririCode\Template\Core\Compiler\CodeGenerator\AbstractCodeGenerator
 *
 * @internal
 */
final class AssignedVariables extends AbstractAstTransformer
{
    /** @var list<string> the name of each `{% set %}` read so far */
    private array $names = [];

    /** @var \WeakMap<Node, list<string>> the names in each loop read so far */
    private \WeakMap $loops;

    public function __construct()
    {
        /** @var \WeakMap<Node, list<string>> $loops */
        $loops       = new \WeakMap();
        $this->loops = $loops;
    }

    /** @return list<string> the name of each `{% set %}` in the loop, at any depth */
    public function in(ForNode|DirectiveNode $loop): array
    {
        $names = $this->loops[$loop] ?? null;

        return $names ?? $this->read($loop);
    }

    /** @return list<string> */
    private function read(ForNode|DirectiveNode $loop): array
    {
        $this->names = [];
        $this->visit($loop);

        return self::each($this->names);
    }

    #[\Override]
    public function visit(Node $node): ?Node
    {
        $before  = count($this->names);
        $visited = parent::visit($node);

        if ($node instanceof ForNode || $node instanceof DirectiveNode) {
            $this->loops[$node] = self::each(array_slice($this->names, $before));
        }

        return $visited;
    }

    #[\Override]
    public function visitSet(SetNode $node): Node
    {
        $this->names[] = $node->name;

        return $node;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string> each of them once
     */
    private static function each(array $names): array
    {
        return array_values(array_unique($names));
    }
}
