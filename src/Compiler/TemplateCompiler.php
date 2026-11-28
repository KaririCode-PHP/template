<?php

declare(strict_types=1);

namespace KaririCode\Template\Compiler;

use KaririCode\Contract\Processor\Processor;
use KaririCode\Template\AST\Node;
use KaririCode\Template\AST\Node\BlockNode;
use KaririCode\Template\AST\Node\ImportNode;
use KaririCode\Template\AST\Node\MacroNode;
use KaririCode\Template\AST\Node\SetNode;
use KaririCode\Template\AST\Node\TemplateNode;
use KaririCode\Template\AST\Node\VariableNode;
use KaririCode\Template\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Compiler\CodeGenerator\AbstractCodeGenerator;
use KaririCode\Template\Compiler\CodeGenerator\HtmlCodeGenerator;
use KaririCode\Template\Compiler\CodeGenerator\JsonCodeGenerator;
use KaririCode\Template\Compiler\CodeGenerator\TextCodeGenerator;
use KaririCode\Template\Compiler\CodeGenerator\XmlCodeGenerator;
use KaririCode\Template\Compiler\Optimizer\ConstantFoldingOptimizer;
use KaririCode\Template\Compiler\Optimizer\DeadCodeOptimizer;
use KaririCode\Template\Compiler\Optimizer\StaticIncludeOptimizer;
use KaririCode\Template\Compiler\Optimizer\WhitespaceOptimizer;
use KaririCode\Template\Contract\Compiler;
use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\ExtensionException;
use KaririCode\Template\Extension\ExtensionRegistry;
use KaririCode\Template\Parser\TemplateParser;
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
 * partials) is recorded with its content hash, so CacheStrategy::Smart can
 * invalidate a child when its layout changes (ADR-003).
 *
 * Preconditions: templates that extend, import or include literal partials need a
 * Loader; an AST processor, when configured, must return a TemplateNode (TM_7043).
 *
 * Side effects: reads parents, macro libraries and partials through the Loader and calls
 * the optional AST processor.
 *
 * Example:
 *
 *     $compiler = new TemplateCompiler(loader: $loader);
 *     $compiled = $compiler->compile(TemplateSource::fromString('page', 'Hi {{ name|upper }}'));
 *     $compiled->usedFilters; // ['upper']
 *
 * ARFA 1.3 P1: Immutable State Transformation — every pass returns a new tree (synchronous composition, Level 1).
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): failures carry the template name and line.
 *
 * @see https://twig.symfony.com/doc/3.x/tags/extends.html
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
            $ast        = $this->parser->parse($source->content);
            $extends    = $ast->parent !== null;
            $ast        = $this->resolveInheritance($ast, $dependencies, [$name]);
            $hasImports = self::containsImports($ast->body);
            $ast        = $this->resolveImports($ast, $dependencies, [$name]);

            if ($this->optimize) {
                $ast = $this->optimizeAst($ast, $source->format, $dependencies);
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

        if ($hasImports) {
            $tags[] = 'import';
        }

        return new CompilationResult(
            compiledCode: $code,
            sourceHash: $source->cacheKey,
            format: $source->format,
            dependencies: array_values(array_unique([...array_keys($dependencies), ...$generator->dependencies])),
            usedTags: array_values(array_unique($tags)),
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
        $parent    = $this->resolveInheritance($parent, $dependencies, [...$chain, $ast->parent]);
        $overrides = self::collectBlocks($ast->body);
        $merged    = self::mergeBlocks($parent, $overrides);
        $preamble  = array_values(array_filter(
            $ast->body,
            static fn(Node $node): bool => $node instanceof MacroNode || $node instanceof ImportNode || $node instanceof SetNode,
        ));

        return new TemplateNode([...$preamble, ...$merged->body], null, 1);
    }

    /**
     * @param list<Node> $nodes
     *
     * @return array<string, BlockNode>
     */
    private static function collectBlocks(array $nodes): array
    {
        $collector = new class extends AbstractAstTransformer {
            /** @var array<string, BlockNode> */
            public array $blocks = [];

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

                $parentBody = $node->body;
                $replacer   = new class ($parentBody) extends AbstractAstTransformer {
                    /** @param list<Node> $parentBody */
                    public function __construct(private readonly array $parentBody) {}

                    #[\Override]
                    public function visitVariable(VariableNode $node): Node
                    {
                        $isParentCall = $node->filters === []
                            && preg_match('/^parent\(\s*\)$/', trim($node->expression)) === 1;

                        return $isParentCall ? new TemplateNode($this->parentBody) : $node;
                    }
                };

                $body = $replacer->visit(new TemplateNode($this->overrides[$node->name]->body));

                return new BlockNode($node->name, $body instanceof TemplateNode ? $body->body : [], $node->line);
            }
        };

        $merged = $merger->visit($parent);

        return $merged instanceof TemplateNode ? $merged : new TemplateNode([]);
    }

    // ── Imports ──────────────────────────────────────────────────────────

    /**
     * @param array<string, string> $dependencies
     * @param list<string>          $chain
     */
    private function resolveImports(TemplateNode $ast, array &$dependencies, array $chain): TemplateNode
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

        if ($remover->imports === [] || !$stripped instanceof TemplateNode) {
            return $ast;
        }

        $local    = self::topLevelMacros($stripped->body);
        $imported = [];
        $hidden   = 0;

        foreach ($remover->imports as $import) {
            $library = $import->template === '_self'
                ? $local
                : $this->importLibrary($import->template, $dependencies, $chain);

            if ($import->alias !== '') {
                foreach ($library as $name => $macro) {
                    $imported[] = self::renameMacro($macro, $import->alias . '.' . $name, $import->alias);
                }

                continue;
            }

            $namespace = '__from' . (++$hidden) . '_' . count($chain);

            foreach ($library as $name => $macro) {
                $imported[] = self::renameMacro($macro, $namespace . '.' . $name, $namespace);
            }

            foreach ($import->names as $source => $alias) {
                if (!isset($library[$source])) {
                    throw CompilationException::importFailed($import->template, 'a requested macro is not defined');
                }

                $imported[] = self::renameMacro($library[$source], $alias, $namespace);
            }
        }

        return new TemplateNode([...$imported, ...$stripped->body], $stripped->parent, $stripped->line);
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
            throw CompilationException::importFailed($template, 'imports require a Loader');
        }

        if (in_array($template, $chain, true)) {
            throw CompilationException::circularInheritance(implode(' → ', [...$chain, $template]));
        }

        $ast = $this->resolveImports($this->loadAst($template, $dependencies), $dependencies, [...$chain, $template]);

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

        return new MacroNode($name, $macro->parameters, $macro->body, $macro->line, $inner);
    }

    /** @param list<Node> $nodes */
    private static function containsImports(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if ($node instanceof ImportNode) {
                return true;
            }
        }

        return false;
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
                    return $this->loadPartial($name, $format, $dependencies);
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
            $ast = $this->parser->parse($source->content);
        } catch (CompilationException $exception) {
            throw $exception->withTemplate($name);
        }

        foreach ($ast->body as $node) {
            if ($node instanceof MacroNode || $node instanceof ImportNode) {
                return null;
            }
        }

        if ($ast->parent !== null) {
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

        /** @var mixed $processed the contract returns mixed; checked below */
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
            return $this->parser->parse($source->content);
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
