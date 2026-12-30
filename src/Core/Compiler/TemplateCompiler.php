<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\Contract\Compiler;
use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\BlockNode;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\ForNode;
use KaririCode\Template\Core\AST\Node\IfNode;
use KaririCode\Template\Core\AST\Node\ImportNode;
use KaririCode\Template\Core\AST\Node\MacroNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\Compiler\CodeGenerator\AbstractCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\HtmlCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\JsonCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\TextCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\XmlCodeGenerator;
use KaririCode\Template\Core\Compiler\Optimizer\ConstantFoldingOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\DeadCodeOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\StaticIncludeOptimizer;
use KaririCode\Template\Core\Compiler\Optimizer\WhitespaceOptimizer;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Parser\TemplateParser;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\ExtensionException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\ValueObject\CompilationResult;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;

/**
 * Compilation pipeline:
 *
 *   TemplateSource
 *     → TemplateParser             (TemplateLexer → recursive descent → AST)
 *     → inheritance merge          ({% extends %}, blocks, {{ parent() }})
 *     → import resolution          ({% import %} / {% from … import %})
 *     → StaticIncludeOptimizer     (inline literal partials, same format)
 *     → ConstantFoldingOptimizer   (numeric literals)
 *     → DeadCodeOptimizer          (comments, constant conditions)
 *     → WhitespaceOptimizer        (html/email only)
 *     → ProcessorPipelineBridge    (optional user AST passes)
 *     → {Html|Json|Text|Xml}CodeGenerator
 *     → CompilationResult          (code + metadata + dependency hashes)
 *
 * Every template merged at compile time (parents, macro libraries, inlined
 * partials) is recorded with its cache key, so CacheStrategy::Smart can
 * invalidate a child when its layout changes (ADR-003).
 *
 * Preconditions: templates that extend, import or include literal partials need a
 * Loader; an AST processor, when configured, must return a TemplateNode (TM_7043).
 *
 * Thread-safety: reuses one parser; do not enter an instance twice at once.
 *
 * Side effects: reads parents, macro libraries and partials through the Loader and calls
 * the optional AST processor.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\TemplateCompiler;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\ValueObject\TemplateSource;
 *
 * $loader = new ArrayLoader(['layout' => '<main>{% block body %}{% endblock %}</main>']);
 * $compiler = new TemplateCompiler(loader: $loader);
 *
 * $compiled = $compiler->compile(TemplateSource::fromString(
 *     'order',
 *     '{% extends "layout" %}{% block body %}Hi {{ name|upper }}{% endblock %}',
 * ));
 *
 * assert($compiled->usedFilters === ['upper']);
 * assert($compiled->dependencies === ['layout']);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — every pass returns a new tree (synchronous composition, Level 1).
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): failures carry the template name and line.
 *
 * References: ADR-003; ADR-007; SPEC-001 §3.
 *
 * @see https://twig.symfony.com/doc/3.x/tags/extends.html
 *
 * @api
 */
final class TemplateCompiler implements Compiler
{
    private const int MAX_INHERITANCE_DEPTH = 16;

    private readonly TemplateParser $parser;

    public function __construct(
        private readonly bool $optimize = true,
        private readonly ?Loader $loader = null,
        private readonly ?ExtensionRegistry $extensions = null,
        private readonly ?Processor $astProcessor = null,
    ) {
        $this->parser = new TemplateParser();
    }

    #[\Override]
    public function compile(TemplateSource $source): CompilationResult
    {
        $format       = $source->format;
        $name         = $source->name->value;
        $dependencies = [];

        try {
            $ast             = $this->parser->parse($source->content, $name);
            $extends         = $ast->parent !== null;
            $ast             = $this->resolveInheritance(ast: $ast, dependencies: $dependencies, chain: [$name]);
            [$ast, $imports] = self::detachImports($ast);
            $ast             = $this->resolveImports(ast: $ast, imports: $imports, dependencies: $dependencies, chain: [$name]);

            if ($this->optimize) {
                $ast = $this->optimizeAst(ast: $ast, format: $source->format, dependencies: $dependencies);
            }

            $ast       = $this->applyAstProcessor($ast);
            $generator = $this->resolveGenerator($format);
            $code      = $generator->generate($ast);
        } catch (CompilationException $exception) {
            throw $exception->withTemplate($name);
        }

        $tags = $generator->usedTags;

        if ($extends) {
            $tags[] = 'extends';
        }

        if ($imports !== []) {
            $tags[] = 'import';
        }

        return new CompilationResult(
            compiledCode: $code,
            sourceHash: $source->cacheKey,
            format: $source->format,
            dependencies: array_values(array_unique([...array_map('strval', array_keys($dependencies)), ...$generator->dependencies])),
            usedTags: $tags,
            usedFunctions: $generator->usedFunctions,
            compiledAt: microtime(true),
            usedFilters: $generator->usedFilters,
            usedMethods: $generator->usedMethods,
            dependencyHashes: $dependencies,
            templateName: $name,
        );
    }

    /** Every FormatType has a generator; the contract allows compilers that support a subset. */
    #[\Override]
    public function supportsFormat(FormatType $format): bool
    {
        return true;
    }

    // ── Inheritance ──────────────────────────────────────────────────────

    /**
     * @param array<string, string> $dependencies
     * @param list<string>          $chain
     */
    private function resolveInheritance(TemplateNode $ast, array &$dependencies, array $chain): TemplateNode
    {
        if ($ast->parent === null) {
            return $ast;
        }

        if ($this->loader === null) {
            throw CompilationException::inheritanceRequiresLoader($ast->parent);
        }

        if (in_array($ast->parent, $chain, true) || count($chain) >= self::MAX_INHERITANCE_DEPTH) {
            throw CompilationException::circularInheritance(implode(' → ', [...$chain, $ast->parent]));
        }

        $parent    = $this->loadAst($ast->parent, $dependencies);
        $parent    = $this->resolveInheritance(ast: $parent, dependencies: $dependencies, chain: [...$chain, $ast->parent]);
        $overrides = self::collectBlocks($ast->body);
        $merged    = self::mergeBlocks($parent, $overrides);
        $preamble  = array_filter(
            $ast->body,
            static fn(Node $node): bool => $node instanceof MacroNode || $node instanceof ImportNode || $node instanceof SetNode,
        );

        return new TemplateNode(body: [...$preamble, ...$merged->body], parent: null, line: $ast->line, origin: $merged->origin);
    }

    /**
     * @param list<Node> $nodes the content of a template that extends another one
     *
     * @return array<string, BlockNode>
     *
     * @throws SyntaxException when a condition or a loop stands around a block: the block applies at its place in the parent, whatever they say
     */
    private static function collectBlocks(array $nodes): array
    {
        $collector = new class extends AbstractAstTransformer {
            /** @var array<string, BlockNode> */
            public array $blocks = [];

            /** Whether a condition or a loop stands around the current node; null inside a block, where it does not matter. */
            private ?bool $isConditional = false;

            #[\Override]
            public function visit(Node $node): ?Node
            {
                $around = $this->isConditional;

                if ($around === true && $node instanceof BlockNode) {
                    $refused = SyntaxException::blockConditional($node->name, $node->line);

                    throw $node->origin === null ? $refused : $refused->withTemplate($node->origin);
                }

                $this->isConditional = match (true) {
                    $around === null, $node instanceof BlockNode      => null,
                    $node instanceof IfNode, $node instanceof ForNode => true,
                    $node instanceof DirectiveNode                    => $around || isset($node->directives['if']) || isset($node->directives['foreach']),
                    default                                           => $around,
                };

                $visited             = parent::visit($node);
                $this->isConditional = $around;

                return $visited;
            }

            #[\Override]
            public function visitBlock(BlockNode $node): Node
            {
                if (!isset($this->blocks[$node->name])) {
                    $this->blocks[$node->name] = $node;
                }

                return $node;
            }
        };

        $collector->visit(new TemplateNode($nodes));

        return $collector->blocks;
    }

    /** @param array<string, BlockNode> $overrides */
    private static function mergeBlocks(TemplateNode $parent, array $overrides): TemplateNode
    {
        $merger = new class ($overrides) extends AbstractAstTransformer {
            /** @param array<string, BlockNode> $overrides */
            public function __construct(private readonly array $overrides) {}

            #[\Override]
            public function visitBlock(BlockNode $node): Node
            {
                if (!isset($this->overrides[$node->name])) {
                    return $node;
                }

                $replacer = new class (new TemplateNode(body: $node->body, origin: $node->origin)) extends AbstractAstTransformer {
                    public function __construct(private readonly TemplateNode $parentBody) {}

                    #[\Override]
                    public function visitVariable(VariableNode $node): Node
                    {
                        $isParentCall = $node->filters === []
                            && preg_match('/^parent\(\s*\)$/', $node->expression) === 1;

                        return $isParentCall ? $this->parentBody : $node;
                    }
                };

                $override = $this->overrides[$node->name];
                $body     = $replacer->visit(new TemplateNode($override->body));

                return new BlockNode(
                    name: $node->name,
                    body: $body instanceof TemplateNode ? $body->body : [],
                    line: $node->line,
                    origin: $override->origin,
                );
            }
        };

        $merged = $merger->visit($parent);

        return $merged instanceof TemplateNode ? $merged : new TemplateNode([]);
    }

    // ── Imports ──────────────────────────────────────────────────────────

    /**
     * Takes the imports out of the tree, at any depth: all of them are resolved, so all of
     * them must reach the `import` tag that a SecurityPolicy checks.
     *
     * @return array{0: TemplateNode, 1: list<ImportNode>} the tree without imports, the imports
     */
    private static function detachImports(TemplateNode $ast): array
    {
        $remover = new class extends AbstractAstTransformer {
            /** @var list<ImportNode> */
            public array $imports = [];

            #[\Override]
            public function visitImport(ImportNode $node): ?Node
            {
                $this->imports[] = $node;

                return null;
            }
        };

        $stripped = $remover->visit($ast);

        return [$stripped instanceof TemplateNode ? $stripped : new TemplateNode([]), $remover->imports];
    }

    /**
     * @param list<ImportNode>      $imports      detached from $ast
     * @param array<string, string> $dependencies
     * @param list<string>          $chain
     */
    private function resolveImports(TemplateNode $ast, array $imports, array &$dependencies, array $chain): TemplateNode
    {
        if ($imports === []) {
            return $ast;
        }

        $local    = self::topLevelMacros($ast->body);
        $imported = [];
        $hidden   = 0;

        foreach ($imports as $import) {
            $library = $import->template === '_self'
                ? $local
                : $this->importLibrary(template: $import->template, dependencies: $dependencies, chain: $chain);

            if ($import->alias !== '') {
                self::appendNamespacedMacros(library: $library, namespace: $import->alias, imported: $imported);

                continue;
            }

            $namespace = '__from' . (++$hidden) . '_' . count($chain);

            self::appendNamespacedMacros(library: $library, namespace: $namespace, imported: $imported);

            foreach ($import->names as $source => $alias) {
                if (!isset($library[$source])) {
                    $missing = CompilationException::importedMacroMissing($import->template);

                    throw $import->origin === null ? $missing : $missing->withTemplate($import->origin);
                }

                $imported[] = self::renameMacro(macro: $library[$source], name: $alias, namespace: $namespace);
            }
        }

        return new TemplateNode(body: [...$imported, ...$ast->body], parent: $ast->parent, line: $ast->line, origin: $ast->origin);
    }

    /**
     * @param array<string, MacroNode> $library
     * @param list<MacroNode>           $imported
     */
    private static function appendNamespacedMacros(array $library, string $namespace, array &$imported): void
    {
        foreach ($library as $name => $macro) {
            $imported[] = self::renameMacro(macro: $macro, name: $namespace . '.' . $name, namespace: $namespace);
        }
    }

    /**
     * @param array<string, string> $dependencies
     * @param list<string>          $chain
     *
     * @return array<string, MacroNode> macro name (relative to the library) → macro
     */
    private function importLibrary(string $template, array &$dependencies, array $chain): array
    {
        if ($this->loader === null) {
            throw CompilationException::importNeedsLoader($template);
        }

        if (in_array($template, $chain, true)) {
            throw CompilationException::circularInheritance(implode(' → ', [...$chain, $template]));
        }

        [$ast, $imports] = self::detachImports($this->loadAst($template, $dependencies));
        $ast             = $this->resolveImports(ast: $ast, imports: $imports, dependencies: $dependencies, chain: [...$chain, $template]);

        return self::topLevelMacros($ast->body);
    }

    /**
     * @param list<Node> $nodes
     *
     * @return array<string, MacroNode>
     */
    private static function topLevelMacros(array $nodes): array
    {
        $macros = [];

        foreach ($nodes as $node) {
            if ($node instanceof MacroNode) {
                $macros[$node->name] = $node;
            }
        }

        return $macros;
    }

    private static function renameMacro(MacroNode $macro, string $name, string $namespace): MacroNode
    {
        $inner = $macro->namespace === '' ? $namespace : $namespace . '.' . $macro->namespace;

        return new MacroNode(
            name: $name,
            parameters: $macro->parameters,
            body: $macro->body,
            line: $macro->line,
            namespace: $inner,
            origin: $macro->origin,
        );
    }

    // ── Optimisation ─────────────────────────────────────────────────────

    /** @param array<string, string> $dependencies */
    private function optimizeAst(TemplateNode $ast, FormatType $format, array &$dependencies): TemplateNode
    {
        $passes = [];

        if ($this->loader !== null) {
            // By reference: an arrow function would record inlined partials on a copy.
            $passes[] = new StaticIncludeOptimizer(
                function (string $name) use ($format, &$dependencies): ?TemplateNode {
                    return $this->loadPartial(name: $name, format: $format, dependencies: $dependencies);
                },
            );
        }

        $passes[] = new ConstantFoldingOptimizer();
        $passes[] = new DeadCodeOptimizer();

        if ($format === FormatType::Html || $format === FormatType::Email) {
            $passes[] = new WhitespaceOptimizer();
        }

        foreach ($passes as $pass) {
            $result = $pass->visit($ast);
            $ast    = $result instanceof TemplateNode ? $result : new TemplateNode([]);
        }

        return $ast;
    }

    /** @param array<string, string> $dependencies */
    private function loadPartial(string $name, FormatType $format, array &$dependencies): ?TemplateNode
    {
        $templateName = TemplateName::of($name);

        if ($this->loader === null || !$this->loader->exists($templateName)) {
            return null;
        }

        $source = $this->loader->load($templateName);

        if ($source->format !== $format) {
            return null;
        }

        try {
            $ast = $this->parser->parse($source->content, $name);
        } catch (CompilationException $exception) {
            throw $exception->withTemplate($name);
        }

        $isCompiledAlone = $ast->parent !== null
            || self::detachImports($ast)[1] !== []
            || array_any($ast->body, static fn(Node $node): bool => $node instanceof MacroNode);

        if ($isCompiledAlone) {
            return null;
        }

        $dependencies[$name] = $source->cacheKey;

        return $ast;
    }

    private function applyAstProcessor(TemplateNode $ast): TemplateNode
    {
        if ($this->astProcessor === null) {
            return $ast;
        }

        /** @var mixed $processed the contract returns mixed; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $processed = $this->astProcessor->process($ast);

        return $processed instanceof TemplateNode ? $processed : throw ExtensionException::invalidAstProcessor();
    }

    // ── Loading & generation ─────────────────────────────────────────────

    /** @param array<string, string> $dependencies */
    private function loadAst(string $name, array &$dependencies): TemplateNode
    {
        $source              = $this->loader?->load(TemplateName::of($name))
            ?? throw CompilationException::inheritanceRequiresLoader($name);
        $dependencies[$name] = $source->cacheKey;

        try {
            return $this->parser->parse($source->content, $name);
        } catch (CompilationException $exception) {
            throw $exception->withTemplate($name);
        }
    }

    private function resolveGenerator(FormatType $format): AbstractCodeGenerator
    {
        return match ($format) {
            FormatType::Json                      => new JsonCodeGenerator($this->extensions),
            FormatType::Text, FormatType::Markdown => new TextCodeGenerator($this->extensions),
            FormatType::Rss, FormatType::Atom     => new XmlCodeGenerator($this->extensions),
            FormatType::Html, FormatType::Email   => new HtmlCodeGenerator($this->extensions),
        };
    }
}
