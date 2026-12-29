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

    public function __construct(
        private readonly ?ExtensionRegistry $extensions = null,
    ) {
        $this->expressions = new ExpressionCompiler($extensions);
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

        $macros            = self::collectMacros($root->body);
        $this->expressions = new ExpressionCompiler(
            $this->extensions,
            array_map(static fn(MacroNode $macro): string => $macro->name, $macros),
        );

        $this->beginDocument();

        if ($macros !== []) {
            $this->line('$__macros = [];');

            foreach ($macros as $macro) {
                self::readFrom($macro->origin, fn() => $this->emitMacro($macro));
                $this->hoisted[spl_object_id($macro)] = true;
            }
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

    protected function beginDocument(): void {}

    /** Called before markup rendered out of the main flow (macro bodies, component slots). */
    protected function enterIsolatedMarkup(): void {}

    /** Called after it, so the surrounding markup continues where it was. */
    protected function leaveIsolatedMarkup(): void {}

    /** Called before the body of a `{% set %}`, which goes into a variable and not into the markup around it. */
    protected function enterCapture(): void {}

    /** Called after it. */
    protected function leaveCapture(): void {}

    /** Called before parts of which the render writes at most one: the branches of a condition, or a loop and its `else`. */
    protected function openAlternatives(): void {}

    /** Called before each part; a part that $repeats is the body of a loop. */
    protected function enterAlternative(bool $repeats): void {}

    /** Called after each part. */
    protected function leaveAlternative(): void {}

    /** Called after the last part: whether one of them is always written. */
    protected function closeAlternatives(bool $always): void {}

    /**
     * Called before markup compiled elsewhere is written here (runtime includes, components, slots).
     *
     * @param 'Runtime include'|'Component'|'Slot' $construct
     */
    protected function placeMarkup(string $construct, int $line): void {}

    /**
     * Called after literal text of the template: the offset in it of the colon of an attribute whose name
     * starts with `t:`, null when there is none or the format has no attributes.
     */
    protected function directiveAt(): ?int
    {
        return null;
    }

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
        $colon = $node->verbatim ? null : $this->directiveAt();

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

        foreach ($node->branches as $index => $branch) {
            $condition = $this->expressions->compile($branch['condition'], $node->line);
            $this->line(($index === 0 ? 'if' : '} elseif') . " ({$condition}) {");
            $this->visitAlternative($branch['body']);
        }

        if ($node->elseBranch !== null) {
            $this->line('} else {');
            $this->visitAlternative($node->elseBranch);
        }

        $this->line('}');
        $this->closeAlternatives(always: $node->elseBranch !== null);

        return $node;
    }

    #[\Override]
    public function visitFor(ForNode $node): ?Node
    {
        $this->markTag('for');
        $this->openAlternatives();
        $loop = $this->openLoop(collection: $node->collection, key: $node->keyVar, value: $node->valueVar, line: $node->line);
        $this->visitAlternative($node->body, repeats: true);
        $this->closeLoop($loop, $node->elseBody);
        $this->closeAlternatives(always: $node->elseBody !== null);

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
        $this->line('ob_start();');
        $this->visitAll($node->body);
        $this->line("echo trim((string) preg_replace('/>\\s+</', '><', (string) ob_get_clean()));");

        return $node;
    }

    #[\Override]
    public function visitBlock(BlockNode $node): ?Node
    {
        $this->markTag('block');
        self::readFrom($node->origin, fn() => $this->visitAll($node->body));

        return $node;
    }

    #[\Override]
    public function visitInclude(IncludeNode $node): ?Node
    {
        $this->markTag('include');
        $with = $node->with === null ? null : '(array) (' . $this->expressions->compile($node->with, $node->line) . ')';

        if ($node->inlined !== null) {
            $saved = $this->tmp('include');
            $this->line("{$saved} = \$__ctx;");

            if ($node->only) {
                $this->line('$__ctx = ' . ($with === null ? '$__globals' : "array_merge(\$__globals, {$with})") . ';');
            } elseif ($with !== null) {
                $this->line("\$__ctx = array_merge(\$__ctx, {$with});");
            }

            $inlined = $node->inlined;
            self::readFrom($this->expressions->literalString($node->template), fn() => $this->visitAll($inlined));
            $this->line("\$__ctx = {$saved};");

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
        $this->line("{$slots} = [];");

        foreach ($node->slots as $name => $body) {
            $this->line('ob_start();');
            $this->enterIsolatedMarkup();
            $this->visitAll($body);
            $this->leaveIsolatedMarkup();
            $this->line("{$slots}[" . var_export($name, true) . '] = (string) ob_get_clean();');
        }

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
        $slot = "\$__ctx['__slots'][" . var_export($node->name, true) . ']';
        $this->line("if (isset({$slot})) {");
        $this->line("echo {$slot};");

        if ($node->defaultBody !== null) {
            $this->line('} else {');
            $this->visitAll($node->defaultBody);
        }

        $this->line('}');

        return $node;
    }

    #[\Override]
    public function visitDirective(DirectiveNode $node): ?Node
    {
        $directives = $node->directives;
        $loop       = $this->openDirectiveScopes($node);

        $this->emitDirectiveElement($node);

        if (isset($directives['if'])) {
            $this->line('}');
        }

        if ($loop !== null) {
            $this->closeLoop($loop, null);
        }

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

    /** The element itself: its tag with t:class merged, attributes, body and closing tag. */
    private function emitDirectiveElement(DirectiveNode $node): void
    {
        $this->emitText('<' . $node->tag);

        if (isset($node->directives['class'])) {
            $this->emitClassAttribute($node, $node->directives['class']);
        }

        $this->visitAll($node->attributes);
        $this->emitText($node->selfClosing ? ' />' : '>');
        $this->visitAll($node->body);

        if (!$node->selfClosing && !($node->void ?? in_array(strtolower($node->tag), TemplateLexer::VOID_ELEMENTS, true))) {
            $this->emitText('</' . $node->tag . '>');
        }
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

    /** @param list<Node> $nodes a branch of a condition, the body of a loop ($repeats) or its `else` */
    private function visitAlternative(array $nodes, bool $repeats = false): void
    {
        $this->enterAlternative(repeats: $repeats);
        $this->visitAll($nodes);
        $this->leaveAlternative();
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

            return;
        }

        $this->line('ob_start();');
        $this->enterCapture();
        $this->visitAll($node->body);
        $this->leaveCapture();
        $this->line("{$target} = new " . self::safeClass() . '((string) ob_get_clean());');
    }

    private function emitMacro(MacroNode $macro): void
    {
        $this->markTag('macro');
        $safe = self::safeClass();
        $this->line(
            '$__macros[' . var_export($macro->name, true) . '] = static function (mixed ...$__args) use ($__globals,'
            . ' $__filters, $__fns, $__components, $__includer, $__access, &$__macros): ' . $safe . ' {',
        );
        $this->line('$__ctx = $__globals;');
        $this->expressions->enterNamespace($macro->namespace);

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
        $this->expressions->enterNamespace('');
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
        $line = $node->line + substr_count($node->content, "\n", 0, $colon);
        $name = 't' . substr($node->content, $colon, strcspn($node->content, " \t\n\r\f/>=", $colon));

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
