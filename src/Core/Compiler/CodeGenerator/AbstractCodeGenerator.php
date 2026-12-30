<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\BlockNode;
use KaririCode\Template\Core\AST\Node\ComponentNode;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\ImportNode;
use KaririCode\Template\Core\AST\Node\IncludeNode;
use KaririCode\Template\Core\AST\Node\MacroNode;
use KaririCode\Template\Core\AST\Node\NullsafeFilterNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Node\SlotNode;
use KaririCode\Template\Core\AST\Node\SpacelessNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstVisitor;
use KaririCode\Template\Core\Expression\ExpressionCompiler;
use KaririCode\Template\Core\Expression\NestingLimit;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Lexer\TemplateLexer;
use KaririCode\Template\Core\Renderer\TraversedItems;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\ValueObject\SafeString;
use KaririCode\Template\ValueObject\SourcePosition;

/**
 * Format-independent PHP code generation.
 *
 * Implements every statement once — conditionals, scoped loops with the
 * `loop` variable, assignments and captures, includes (runtime or inlined),
 * hoisted macros, components, slots and `t:*` directives — so HTML, JSON,
 * text and XML templates share identical semantics. Subclasses decide only
 * how literal text and output values are written (emitText/emitOutput).
 *
 * Compiled code runs inside TemplateRuntime with these locals:
 *   $__ctx $__globals $__filters $__fns $__components $__includer $__access
 *
 * Preconditions: generate() expects a tree whose inheritance and imports
 * TemplateCompiler already resolved; an ImportNode left in the tree fails with TM_7019, and
 * nesting deeper than NestingLimit::LEVELS with TM_7014.
 *
 * Thread-safety: mutable during generate(); use one instance per compilation.
 *
 * Side effects: none: it returns PHP source and never evaluates it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\CodeGenerator\AbstractCodeGenerator;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 * use KaririCode\Template\Enum\EscapeStrategy;
 *
 * $upperCase = new class extends AbstractCodeGenerator {
 *     protected function emitText(string $text): void
 *     {
 *         $this->line('echo ' . var_export(strtoupper($text), true) . ';');
 *     }
 *
 *     protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void
 *     {
 *         $this->line("echo {$value};");
 *     }
 * };
 * $php = $upperCase->generate((new TemplateParser())->parse('total: {{ total }}'));
 *
 * assert(str_contains($php, "echo 'TOTAL: ';"));
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — one grammar; formats differ only in two output hooks.
 *
 * Spec V4.3.3 §28 #12 (Composition over Inheritance, max 2 levels): template method; generators sit one level below.
 *
 * References: ADR-004; SPEC-001 §3.
 *
 * @see https://twig.symfony.com/doc/3.x/tags/for.html#the-loop-variable
 *
 * @api
 */
abstract class AbstractCodeGenerator extends AbstractAstVisitor
{
    /** In an expression that ExpressionCompiler wrote: the call of a function, a macro or a method. */
    private const string CALL = '/\$__(?:fns|macros)\[|\], \[\d+ => \[/';

    /** More conditions than a page asks again after an `if` with that many branches. Each branch keeps those of the branches before it. */
    private const int MOST_CONDITIONS = 64;

    protected ExpressionCompiler $expressions;

    private string $code = '';
    private int $sequence = 0;
    /** @var array<string, true> */
    private array $tags = [];
    /** @var array<string, true> */
    private array $dependencySet = [];
    /** @var array<int, true> */
    private array $hoisted = [];

    /** How many nodes are being written around the current one. */
    private int $nesting = 0;

    /** @var list<string|null> the variables that got a value so far, in order; null stands for all of them */
    private array $assigned = [];

    private readonly AssignedVariables $assignedVariables;

    /** @var list<string> tags used by the last generated template */
    public array $usedTags {
        get => array_keys($this->tags);
    }

    /** @var list<string> */
    public array $usedFunctions {
        get => $this->expressions->usedFunctions;
    }

    /** @var list<string> */
    public array $usedFilters {
        get => $this->expressions->usedFilters;
    }

    /** @var list<string> */
    public array $usedMethods {
        get => $this->expressions->usedMethods;
    }

    /** @var list<string> literal template names referenced by runtime includes */
    public array $dependencies {
        get => array_map('strval', array_keys($this->dependencySet));
    }

    /** @param MarkupPlace|null $place follows the markup from part to part; null in a format without markup */
    public function __construct(
        private readonly ?ExtensionRegistry $extensions = null,
        private readonly ?MarkupPlace $place = null,
    ) {
        $this->expressions       = new ExpressionCompiler($extensions);
        $this->assignedVariables = new AssignedVariables();
    }

    /** @throws CompilationException on what no PHP can be written for, nesting deeper than NestingLimit::LEVELS included */
    public function generate(TemplateNode $root): string
    {
        $this->nesting      = 0;
        $this->code         = '';
        $this->sequence     = 0;
        $this->tags          = [];
        $this->dependencySet = [];
        $this->hoisted      = [];
        $this->assigned     = [];

        $macros            = self::collectMacros($root->body);
        $this->expressions = new ExpressionCompiler(
            $this->extensions,
            array_map(static fn(MacroNode $macro): string => $macro->name, $macros),
        );

        $this->beginDocument();

        if ($macros !== []) {
            $this->line('$__macros = [];');
            $this->hoist($macros);
        }

        self::readFrom($root->origin, fn() => $this->visitAll($root->body));

        return "<?php\n" . $this->code;
    }

    /** @throws CompilationException on what no PHP can be written for, nesting deeper than NestingLimit::LEVELS included */
    #[\Override]
    public function visit(Node $node): ?Node
    {
        if ($this->nesting > NestingLimit::LEVELS) {
            throw SyntaxException::nestingTooDeep(node: $node->kind->name, line: 0);
        }

        ++$this->nesting;
        $visited = parent::visit($node);
        --$this->nesting;

        return $visited;
    }

    // ── Format hooks ─────────────────────────────────────────────────────

    abstract protected function emitText(string $text): void;

    abstract protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void;

    protected function beginDocument(): void
    {
        $this->place?->reset();
    }

    /** Called before markup rendered out of the main flow (macro bodies, component slots). */
    protected function enterIsolatedMarkup(): void
    {
        $this->enterCapture();
        $this->place?->here->reset();
    }

    /** Called after it, so the surrounding markup continues where it was. */
    protected function leaveIsolatedMarkup(): void
    {
        $this->leaveCapture();
    }

    /** Called before the body of a `{% set %}`, which goes into a variable and not into the markup around it. */
    protected function enterCapture(): void
    {
        $this->place?->enterCapture();
    }

    /** Called after it. */
    protected function leaveCapture(): void
    {
        $this->place?->leaveCapture();
    }

    /** Called where compiled code starts to buffer content that it writes here after all (`{% spaceless %}`). */
    protected function enterBuffer(): void {}

    /** Called before it writes that. */
    protected function leaveBuffer(): void {}

    /** Called before something that may write nothing: a block or a partial, and in openAlternatives(). */
    protected function allowNothing(): void {}

    /** Called before parts of which the render writes at most one: the branches of a condition, or a loop and its `else`. */
    protected function openAlternatives(): void
    {
        $this->place?->openAlternatives();
    }

    /**
     * Called before an output, before what goes to a buffer or is written on some way only, and at the end of each part:
     * with a `&` in front, a value could complete a character reference.
     *
     * @return bool whether no reference stands open here now; no text ends a `&#`
     */
    protected function closeAmpersand(): bool
    {
        return true;
    }

    /**
     * Called before each part; a part that $repeats is the body of a loop.
     *
     * @param array<array-key, bool> $conditions what is known of the conditions, in PHP, when the render writes the part
     */
    protected function enterAlternative(bool $repeats, array $conditions): void
    {
        $this->place?->enterAlternative($conditions);
    }

    /** Called after each part; $loop is the line of the loop whose body it is, null for other parts. */
    protected function leaveAlternative(?int $loop): void
    {
        $this->place?->leaveAlternative();
    }

    /**
     * Called after the last part.
     *
     * @param array<array-key, bool>|null $unless what is known when the render writes none of them; null when it always writes one
     * @param int                         $line   where the construct starts
     *
     * @throws CompilationException when the parts end at too many places of the markup
     */
    protected function closeAlternatives(?array $unless, int $line): void
    {
        if ($this->place?->closeAlternatives($unless) === false) {
            throw CompilationException::markupInTooManyPlaces($line);
        }
    }

    /**
     * Called before markup compiled elsewhere is written here (runtime includes, components, slots).
     *
     * @param 'Runtime include'|'Component'|'Slot' $construct
     */
    protected function placeMarkup(string $construct, int $line): void {}

    protected function line(string $php): void
    {
        $this->code .= $php . "\n";
    }

    // ── Statements ───────────────────────────────────────────────────────

    #[\Override]
    public function visitTemplate(TemplateNode $node): ?Node
    {
        self::readFrom($node->origin, fn() => $this->visitAll($node->body));

        return $node;
    }

    #[\Override]
    public function visitText(TextNode $node): ?Node
    {
        $this->emitText($node->content);

        if ($this->place?->here->hasTooManyPlaces() === true) {
            throw CompilationException::markupInTooManyPlaces($node->line);
        }

        $colon = $node->verbatim ? null : $this->place?->here->directiveAt();

        if ($colon !== null) {
            self::refuseDirective($node, $colon);
        }

        return $node;
    }

    #[\Override]
    public function visitVariable(VariableNode $node): ?Node
    {
        $this->emitOutput(value: $this->valueWithFilters(expression: $node->expression, filters: $node->filters, line: $node->line), escape: $node->escape, line: $node->line);

        return $node;
    }

    #[\Override]
    public function visitNullsafeFilter(NullsafeFilterNode $node): ?Node
    {
        $subject = $this->tmp('ns');
        $this->line("{$subject} = " . $this->expressions->compile($node->expression, $node->line) . ';');
        $this->line("if ({$subject} !== null) {");

        $value = $subject;

        foreach ($node->filters as $filter) {
            $value = $this->expressions->compileFilter(name: $filter->name, subject: $value, arguments: $filter->arguments, line: $filter->line);
        }

        $this->emitOutput(value: $value, escape: EscapeStrategy::Html, line: $node->line);
        $this->line('}');

        return $node;
    }

    #[\Override]
    public function visitIf(IfNode $node): ?Node
    {
        $this->markTag('if');
        $this->openAlternatives();
        $conditions = [];

        foreach ($node->branches as $index => $branch) {
            $condition = $this->expressions->compile($branch['condition'], $node->line);
            $this->line(($index === 0 ? 'if' : '} elseif') . " ({$condition}) {");
            $this->visitAlternative($branch['body'], conditions: self::decided($condition, true) + $conditions);

            if (count($conditions) < self::MOST_CONDITIONS) {
                $conditions = self::decided($condition, false) + $conditions;
            }
        }

        if ($node->elseBranch !== null) {
            $this->line('} else {');
            $this->visitAlternative($node->elseBranch, conditions: $conditions);
        }

        $this->line('}');
        $this->closeAlternatives(unless: $node->elseBranch === null ? $conditions : null, line: $node->line);

        return $node;
    }

    #[\Override]
    public function visitFor(ForNode $node): ?Node
    {
        $this->markTag('for');
        $scope = $this->assign(...array_filter([$node->valueVar, $node->keyVar, 'loop'], is_string(...)), ...$this->assignedVariables->in($node));
        $this->openAlternatives();
        $loop = $this->openLoop(collection: $node->collection, key: $node->keyVar, value: $node->valueVar, line: $node->line);
        $this->visitAlternative($node->body, loop: $node->line);
        $this->closeLoop($loop, $node->elseBody);
        $this->closeAlternatives(unless: $node->elseBody === null ? [] : null, line: $node->line);
        $this->endScope($scope);

        return $node;
    }

    #[\Override]
    public function visitSet(SetNode $node): ?Node
    {
        $this->markTag('set');
        self::readFrom($node->origin, fn() => $this->emitAssignment($node));

        return $node;
    }

    #[\Override]
    public function visitSpaceless(SpacelessNode $node): ?Node
    {
        $this->markTag('spaceless');
        $this->closeAmpersand();
        $keepsStart = $this->needsSpace();
        $this->line('ob_start();');
        $this->enterBuffer();
        $this->visitAll($node->body);
        $keepsEnd = $this->needsSpace();
        $this->leaveBuffer();
        $trim = match (true) {
            $keepsStart && $keepsEnd => '',
            $keepsStart              => 'rtrim',
            $keepsEnd                => 'ltrim',
            default                  => 'trim',
        };
        $this->line("echo {$trim}((string) preg_replace('/>\\s+</', '><', (string) ob_get_clean()));");

        return $node;
    }

    /** Whether two parts of a tag would become one if whitespace were left out here. */
    private function needsSpace(): bool
    {
        return $this->place !== null && $this->place->here->needsSpace();
    }

    #[\Override]
    public function visitBlock(BlockNode $node): ?Node
    {
        $this->markTag('block');
        $this->allowNothing();
        self::readFrom($node->origin, fn() => $this->visitAll($node->body));

        return $node;
    }

    #[\Override]
    public function visitInclude(IncludeNode $node): ?Node
    {
        $this->markTag('include');
        $with = $node->with === null ? null : '(array) (' . $this->expressions->compile($node->with, $node->line) . ')';

        if ($node->inlined !== null) {
            $this->emitInlinedInclude(include: $node, body: $node->inlined, with: $with);

            return $node;
        }

        $literal = $this->expressions->literalString($node->template);

        if ($literal !== null) {
            $this->dependencySet[$literal] = true;
        }

        $context = match (true) {
            $node->only      => $with ?? '[]',
            $with !== null   => "array_merge(\$__ctx, {$with})",
            default          => '$__ctx',
        };

        $this->placeMarkup('Runtime include', $node->line);
        $this->line(
            'echo $__includer(' . $this->expressions->compile($node->template, $node->line) . ", {$context}, "
            . ($node->ignoreMissing ? 'true' : 'false') . ');',
        );

        return $node;
    }

    /**
     * @param list<Node>  $body the partial, compiled where the include stands
     * @param string|null $with the variables given to it, in PHP
     */
    private function emitInlinedInclude(IncludeNode $include, array $body, ?string $with): void
    {
        $saved     = $this->tmp('include');
        $variables = match (true) {
            $include->only && $with === null => '$__globals',
            $include->only                   => "array_merge(\$__globals, {$with})",
            $with !== null                   => "array_merge(\$__ctx, {$with})",
            default                          => null,
        };

        $this->line("{$saved} = \$__ctx;");

        if ($variables !== null) {
            $this->line("\$__ctx = {$variables};");
        }

        $this->allowNothing();
        $scope = $variables === null ? $this->assign() : $this->assign(null);
        self::readFrom($this->expressions->literalString($include->template), fn() => $this->emitPartial(body: $body, id: $saved));
        $this->line("\$__ctx = {$saved};");
        $this->endScope($scope);
    }

    /**
     * The macros in the blocks of a partial are its own: in it they come before those of the page with the same
     * name, which they do not replace, because no template can write the keys that they get here.
     *
     * @param list<Node> $body
     * @param string     $id   differs for each include
     */
    private function emitPartial(array $body, string $id): void
    {
        $macros = self::collectMacros($body);
        $keys   = [];

        foreach ($macros as $macro) {
            $keys[$macro->name] = "{$id}.{$macro->name}";
        }

        $outer = $this->expressions->enterPartial($keys);
        $this->hoist($macros);
        $this->visitAll($body);
        $this->expressions->enterPartial($outer);
    }

    #[\Override]
    public function visitMacro(MacroNode $node): ?Node
    {
        if (!isset($this->hoisted[spl_object_id($node)])) {
            self::readFrom($node->origin, fn() => $this->emitMacro($node));
        }

        return $node;
    }

    #[\Override]
    public function visitImport(ImportNode $node): ?Node
    {
        throw CompilationException::importNeedsCompiler($node->template);
    }

    #[\Override]
    public function visitComponent(ComponentNode $node): ?Node
    {
        $this->markTag('component');
        $this->placeMarkup('Component', $node->line);
        $slots = $this->tmp('slots');
        $scope = $this->assign();
        $this->line("{$slots} = [];");

        foreach ($node->slots as $name => $body) {
            $this->line('ob_start();');
            $this->enterIsolatedMarkup();
            $this->visitAll($body);
            $this->leaveIsolatedMarkup();
            $this->line("{$slots}[" . var_export($name, true) . '] = (string) ob_get_clean();');
        }

        $this->endScope($scope);

        $props = [];

        foreach (array_map('strval', array_keys($node->props)) as $name) {
            $value   = $node->props[$name];
            $props[] = str_starts_with($name, ':')
                ? var_export(substr($name, 1), true) . ' => ' . $this->expressions->compile($value, $node->line)
                : var_export($name, true) . ' => ' . var_export($value, true);
        }

        $this->line(
            'echo $__components->render(' . var_export($node->componentName, true)
            . ', $__ctx, [' . implode(', ', $props) . "], {$slots});",
        );

        return $node;
    }

    #[\Override]
    public function visitSlot(SlotNode $node): ?Node
    {
        $this->markTag('slot');
        $this->placeMarkup('Slot', $node->line);
        $this->openAlternatives();
        $slot = "\$__ctx['__slots'][" . var_export($node->name, true) . ']';
        $this->line("if (isset({$slot})) {");
        $this->line("echo {$slot};");

        if ($node->defaultBody !== null) {
            $this->line('} else {');
            $this->visitAlternative($node->defaultBody);
        }

        $this->line('}');
        $this->closeAlternatives(unless: [], line: $node->line);

        return $node;
    }

    #[\Override]
    public function visitDirective(DirectiveNode $node): ?Node
    {
        $isConditional = isset($node->directives['if']);
        $scope         = $this->assign(...$this->loopVariables($node));
        $this->openAlternatives();
        $loop = $this->openDirectiveScopes($node);

        $this->enterAlternative(repeats: $loop !== null, conditions: []);
        $this->emitDirectiveElement($node);
        $this->leaveAlternative(loop: $loop === null ? null : $node->line);

        if ($isConditional) {
            $this->line('}');
        }

        if ($loop !== null) {
            $this->closeLoop($loop, null);
        }

        $this->closeAlternatives(unless: $isConditional || $loop !== null ? [] : null, line: $node->line);
        $this->endScope($scope);

        return $node;
    }

    /**
     * Marks the t:* tags in use and opens the t:foreach loop and the t:if
     * block around the element, in that order.
     *
     * @return array{saved: string, length: string, index: string}|null the loop opened, if any
     */
    private function openDirectiveScopes(DirectiveNode $node): ?array
    {
        $directives = $node->directives;
        $loop       = null;

        foreach (['foreach', 'if', 'class'] as $name) {
            if (isset($directives[$name])) {
                $this->markTag('t:' . $name);
            }
        }

        if (isset($directives['foreach'])) {
            $key  = $directives['foreach.key'] ?? '';
            $key  = $key === '' ? null : $key;
            $loop = $this->openLoop(collection: $directives['foreach'], key: $key, value: $directives['foreach.value'] ?? 'item', line: $node->line);
        }

        if (isset($directives['if'])) {
            $this->line('if (' . $this->expressions->compile($directives['if'], $node->line) . ') {');
        }

        return $loop;
    }

    /** @return list<string> the variables that the t:foreach of an element sets, and those that the element sets in each round */
    private function loopVariables(DirectiveNode $node): array
    {
        $directives = $node->directives;

        return isset($directives['foreach'])
            ? [$directives['foreach.value'] ?? 'item', ...array_filter([$directives['foreach.key'] ?? '']), 'loop', ...$this->assignedVariables->in($node)]
            : [];
    }

    /**
     * The element itself: its tag with t:class merged, attributes, body and closing tag.
     *
     * @throws SyntaxException when a browser does not end at that closing tag the element that a directive hides or repeats
     */
    private function emitDirectiveElement(DirectiveNode $node): void
    {
        $this->emitText('<' . $node->tag);

        if (isset($node->directives['class'])) {
            $this->emitClassAttribute($node, $node->directives['class']);
        }

        $this->visitAll($node->attributes);
        $this->emitText($node->selfClosing ? ' />' : '>');

        $name = strtolower($node->tag);

        if ($node->selfClosing || ($node->void ?? in_array($name, TemplateLexer::VOID_ELEMENTS, true))) {
            $this->visitAll($node->body);

            return;
        }

        $this->place?->here->startElement($name);
        $this->visitAll($node->body);

        if ($this->place?->here->endElement() === false && array_intersect_key($node->directives, ['if' => true, 'foreach' => true]) !== []) {
            throw SyntaxException::closingTagMisplaced("<{$node->tag}>", $node->line);
        }

        $this->emitText("</{$node->tag}>");
    }

    // ── Building blocks ──────────────────────────────────────────────────

    protected function tmp(string $prefix): string
    {
        return '$__' . $prefix . (++$this->sequence);
    }

    protected function markTag(string $tag): void
    {
        $this->tags[$tag] = true;
    }

    /** @param list<Node> $nodes */
    protected function visitAll(array $nodes): void
    {
        foreach ($nodes as $node) {
            $this->visit($node);
        }
    }

    /**
     * Compiles what was read from the template $origin. An error found there names that template,
     * unless a template merged into it has given its own name already.
     *
     * @param \Closure(): void $compile
     */
    private static function readFrom(?string $origin, \Closure $compile): void
    {
        try {
            $compile();
        } catch (CompilationException $exception) {
            throw $origin === null || $exception->position?->file !== SourcePosition::UNNAMED
                ? $exception
                : $exception->withTemplate($origin);
        }
    }

    /**
     * @param list<Node>          $nodes      a branch of a condition, the body of a loop or its `else`
     * @param int|null            $loop       the line of the loop when it is the body
     * @param array<array-key, bool> $conditions see enterAlternative()
     */
    private function visitAlternative(array $nodes, ?int $loop = null, array $conditions = []): void
    {
        $this->enterAlternative(repeats: $loop !== null, conditions: $conditions);
        $this->visitAll($nodes);
        $this->leaveAlternative(loop: $loop);
    }

    /**
     * What is known wherever $condition, in PHP, was $value: nothing after a call, which may return another value
     * the next time. A negation, `!(…)` or `!` before a test, says it of the condition without it as well, so that
     * `x` and `not x` are known to differ.
     *
     * @return array<array-key, bool>
     */
    private static function decided(string $condition, bool $value): array
    {
        return match (true) {
            preg_match(self::CALL, $condition) === 1 => [],
            str_starts_with($condition, '!')         => [substr($condition, 1) => !$value, substr($condition, 2, -1) => !$value],
            default                                  => [$condition => $value],
        };
    }

    /**
     * The variables get a value, null for all of them.
     *
     * @return int for endScope(), when they have the old value again after a loop, a partial or a capture
     */
    private function assign(?string ...$variables): int
    {
        $scope = count($this->assigned);

        foreach ($variables as $variable) {
            $this->assigned[] = $variable;
            $this->forgetConditions($variable);
        }

        return $scope;
    }

    /** A condition that names $variable, null for every variable, may now be another one. */
    private function forgetConditions(?string $variable): void
    {
        $this->place?->here->forget($variable === null ? '' : var_export($variable, true));
    }

    /** The variables that got a value since assign() returned $scope change once more. */
    private function endScope(int $scope): void
    {
        foreach (array_slice($this->assigned, $scope) as $variable) {
            $this->forgetConditions($variable);
        }
    }

    /** @param list<\KaririCode\Template\Core\AST\Node\FilterNode> $filters */
    private function valueWithFilters(string $expression, array $filters, int $line): string
    {
        $value = $this->expressions->compile($expression, $line);

        foreach ($filters as $filter) {
            $value = $this->expressions->compileFilter(name: $filter->name, subject: $value, arguments: $filter->arguments, line: $filter->line);
        }

        return $value;
    }

    /** @return array{saved: string, length: string, index: string} */
    private function openLoop(string $collection, ?string $key, string $value, int $line): array
    {
        $saved    = $this->tmp('saved');
        $sequence = $this->tmp('seq');
        $length   = $this->tmp('len');
        $index    = $this->tmp('i');
        $keyVar   = $this->tmp('k');
        $valueVar = $this->tmp('v');

        $this->line("{$saved} = \$__ctx;");
        $this->line("{$sequence} = " . $this->expressions->compile($collection, $line) . ';');
        $this->line(
            "{$sequence} = is_array({$sequence}) ? {$sequence} : ({$sequence} instanceof \\Traversable"
            . ' ? \\' . TraversedItems::class . "::of({$sequence}) : []);",
        );
        $this->line("{$length} = count({$sequence});");
        $this->line("{$index} = 0;");
        $this->line("foreach ({$sequence} as {$keyVar} => {$valueVar}) {");
        $this->line('$__ctx[' . var_export($value, true) . "] = {$valueVar};");

        if ($key !== null) {
            $this->line('$__ctx[' . var_export($key, true) . "] = {$keyVar};");
        }

        $this->line(
            "\$__ctx['loop'] = ['index' => {$index} + 1, 'index0' => {$index}, 'revindex' => {$length} - {$index},"
            . " 'revindex0' => {$length} - {$index} - 1, 'first' => {$index} === 0,"
            . " 'last' => {$index} === {$length} - 1, 'length' => {$length}, 'parent' => {$saved}['loop'] ?? null];",
        );

        return ['saved' => $saved, 'length' => $length, 'index' => $index];
    }

    /**
     * @param array{saved: string, length: string, index: string} $loop
     * @param list<Node>|null                                        $else
     */
    private function closeLoop(array $loop, ?array $else): void
    {
        $this->line("++{$loop['index']};");
        $this->line('}');

        if ($else !== null) {
            $this->line("if ({$loop['length']} === 0) {");
            $this->visitAlternative($else);
            $this->line('}');
        }

        $this->line("\$__ctx = {$loop['saved']};");
    }

    private function emitAssignment(SetNode $node): void
    {
        $target = '$__ctx[' . var_export($node->name, true) . ']';

        if ($node->body === null) {
            $this->line("{$target} = " . $this->expressions->compile((string) $node->expression, $node->line) . ';');
            $this->assign($node->name);

            return;
        }

        $this->closeAmpersand();
        $scope = $this->assign();
        $this->line('ob_start();');
        $this->enterCapture();
        $this->visitAll($node->body);
        $place = $this->place;
        $end   = $place?->here;
        $this->leaveCapture();
        $this->line("{$target} = new " . self::safeClass() . '((string) ob_get_clean());');

        if ($place !== null && $end !== null && !$place->here->mayGoOnFrom($end)) {
            throw CompilationException::markupInTooManyPlaces($node->line);
        }

        $this->assign($node->name);
        $this->endScope($scope);
    }

    /** @param list<MacroNode> $macros written here, so that what follows can call them before it comes to them */
    private function hoist(array $macros): void
    {
        foreach ($macros as $macro) {
            self::readFrom($macro->origin, fn() => $this->emitMacro($macro));
            $this->hoisted[spl_object_id($macro)] = true;
        }
    }

    private function emitMacro(MacroNode $macro): void
    {
        $this->markTag('macro');
        $safe = self::safeClass();
        $this->line(
            '$__macros[' . var_export($this->expressions->macroKey($macro->name), true) . '] = static function (mixed ...$__args) use ($__globals,'
            . ' $__filters, $__fns, $__components, $__includer, $__access, &$__macros): ' . $safe . ' {',
        );
        $this->line('$__ctx = $__globals;');
        $namespace = $this->expressions->enterNamespace($macro->namespace);

        $position = 0;

        foreach ($macro->parameters as $name => $default) {
            $key          = var_export($name, true);
            $defaultValue = $default === null ? 'null' : $this->expressions->compile($default, $macro->line);
            $this->line(
                "\$__ctx[{$key}] = array_key_exists({$position}, \$__args) ? \$__args[{$position}]"
                . " : (array_key_exists({$key}, \$__args) ? \$__args[{$key}] : {$defaultValue});",
            );
            ++$position;
        }

        $this->line('ob_start();');
        $this->enterIsolatedMarkup();
        $this->visitAll($macro->body);
        $this->leaveIsolatedMarkup();
        $this->expressions->enterNamespace($namespace);
        $this->line("return new {$safe}((string) ob_get_clean());");
        $this->line('};');
    }

    private function emitClassAttribute(DirectiveNode $node, string $expression): void
    {
        $list   = $this->tmp('classes');
        $joined = $this->tmp('class');

        $this->line("{$list} = [];");
        $this->line('foreach ((array) (' . $this->expressions->compile($expression, $node->line) . ') as $__cn => $__cc) {');
        $this->line(
            "if (is_int(\$__cn)) { if (\$__cc !== null && \$__cc !== false && \$__cc !== '' && !is_array(\$__cc)) { {$list}[] = (string) \$__cc; } }"
            . " elseif (\$__cc) { {$list}[] = (string) \$__cn; }",
        );
        $this->line('}');
        $this->emitText(' class="');
        $this->visitAll($node->classAttribute);
        $this->line("{$joined} = implode(' ', {$list});");
        $separator = $node->classAttribute === [] ? "''" : "' '";
        $this->line(
            "if ({$joined} !== '') { echo {$separator} . htmlspecialchars({$joined}, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'); }",
        );
        $this->emitText('"');
    }

    /**
     * A directive that the lexer did not read: its name is unknown, or its tag is not in the same
     * template, as when a block or a partial writes the attributes of a tag.
     */
    private static function refuseDirective(TextNode $node, int $colon): never
    {
        $line   = $node->line + substr_count($node->content, "\n", 0, $colon);
        $prefix = $colon === 0 ? 't' : $node->content[$colon - 1]; // the letter may stand in the text before this one
        $name   = $prefix . substr($node->content, $colon, strcspn($node->content, " \t\n\r\f/>=", $colon));

        throw in_array(strtolower($name), ['t:if', 't:foreach', 't:class'], true)
            ? SyntaxException::directiveMisplaced($name, $line)
            : SyntaxException::directiveUnknown($name, $line);
    }

    private static function safeClass(): string
    {
        return '\\' . SafeString::class;
    }

    /**
     * Macros anywhere in the tree are hoisted so they can be called before
     * their definition, as in Twig.
     *
     * @param list<Node> $nodes
     *
     * @return list<MacroNode>
     */
    private static function collectMacros(array $nodes): array
    {
        $macros = [];

        foreach ($nodes as $node) {
            if ($node instanceof MacroNode) {
                $macros[] = $node;
            } elseif ($node instanceof BlockNode || $node instanceof TemplateNode) {
                // Appends each nested macro instead of copying the list on each
                // block (KC-PERF-007).
                foreach (self::collectMacros($node->body) as $macro) {
                    $macros[] = $macro;
                }
            }
        }

        return $macros;
    }
}
