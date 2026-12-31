<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Parser;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\BlockNode;
use KaririCode\Template\Core\AST\Node\CommentNode;
use KaririCode\Template\Core\AST\Node\ComponentNode;
use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\FilterNode;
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
use KaririCode\Template\Core\Expression\ExpressionLexer;
use KaririCode\Template\Core\Expression\NestingLimit;
use KaririCode\Template\Core\Lexer\SourceText;
use KaririCode\Template\Core\Lexer\TagAttribute;
use KaririCode\Template\Core\Lexer\TagReader;
use KaririCode\Template\Core\Lexer\TemplateLexer;
use KaririCode\Template\Core\Lexer\Token;
use KaririCode\Template\Core\Lexer\TokenType;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\SyntaxException;

/**
 * Recursive-descent parser for the template grammar.
 *
 *   Template   → ExtendsTag? Statement* EOF
 *   Statement  → Text | Output | RawOutput | Comment | Tag | Component | Directive
 *   Tag        → if | for | set | block | include | macro | import | from
 *              | spaceless | slot
 *   Output     → Expression (("|" | "?|") Filter)*
 *   Filter     → Name ( "(" Args ")" | ":" Args )?
 *
 * Tag headers and filter chains are tokenized with ExpressionLexer; the
 * expression sources themselves are stored verbatim and compiled later by
 * ExpressionCompiler. Unknown or misplaced tags raise SyntaxException —
 * nothing is silently dropped.
 *
 * Preconditions: the input is a complete template source.
 *
 * Thread-safety: mutable while parsing; one instance per thread.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\AST\Node\IfNode;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('{% extends "layout" %}{% if vip %}Free shipping{% endif %}');
 *
 * assert($ast->parent === 'layout');
 * assert($ast->body[0] instanceof IfNode);
 * assert($ast->body[0]->branches[0]['condition'] === 'vip');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — tokens in, immutable AST out.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): every failure is a coded, line-accurate exception.
 *
 * References: ADR-008; SPEC-001 §4.
 *
 * @see https://twig.symfony.com/doc/3.x/tags/index.html
 *
 * @api
 */
final class TemplateParser
{
    /** @var list<Token> */
    private array $tokens = [];
    private int $pos = 0;

    /** How many blocks, elements and components are open around the current statement. */
    private int $depth = 0;

    /** The name of the template being read, which the nodes that a compiler merges into another template keep. */
    private ?string $origin = null;

    public function __construct(
        private readonly TemplateLexer $lexer = new TemplateLexer(),
        private readonly ExpressionLexer $expressionLexer = new ExpressionLexer(),
    ) {}

    /**
     * @param string|null $origin the name of the template, for the errors found after it was merged into another
     *
     * @throws SyntaxException on grammar errors and on nesting deeper than NestingLimit::LEVELS
     */
    public function parse(string $source, ?string $origin = null): TemplateNode
    {
        return $this->template($this->lexer->tokenize($source), $origin);
    }

    /** @param list<Node> $nodes */
    public static function isInert(array $nodes): bool
    {
        foreach ($nodes as $node) {
            $inert = $node instanceof CommentNode || ($node instanceof TextNode && trim($node->content) === '');

            if (!$inert) {
                return false;
            }
        }

        return true;
    }

    // ── Statements ───────────────────────────────────────────────────────

    /** @param list<Token> $tokens */
    private function template(array $tokens, ?string $origin): TemplateNode
    {
        $this->origin = $origin;
        $this->tokens = $tokens;
        $this->pos    = 0;
        $this->depth  = 0;
        $parent       = null;
        $body         = [];

        while (!$this->atEnd()) {
            $token = $this->current();

            if ($token->type === TokenType::Tag && $this->splitTag($token)[0] === 'extends') {
                if ($parent !== null || !self::isInert($body)) {
                    throw SyntaxException::extendsNotFirst($token->line);
                }

                ++$this->pos;
                $parent = $this->stringLiteral(source: $this->splitTag($token)[1], line: $token->line, tag: 'extends');

                continue;
            }

            $body[] = $this->parseStatement();
        }

        return new TemplateNode(body: $body, parent: $parent, line: 1, origin: $origin);
    }

    private function parseStatement(): Node
    {
        $token = $this->current();

        if ($this->depth > NestingLimit::LEVELS) {
            throw SyntaxException::nestingTooDeep(node: $token->type->name, line: $token->line);
        }

        ++$this->depth;
        $node = $this->statement($token);
        --$this->depth;

        return $node;
    }

    private function statement(Token $token): Node
    {
        switch ($token->type) {
            case TokenType::Text:
                ++$this->pos;

                return new TextNode(content: $token->value, line: $token->line, verbatim: ($token->meta['verbatim'] ?? false) === true);

            case TokenType::Output:
            case TokenType::RawOutput:
                ++$this->pos;

                return $this->parseOutput($token);

            case TokenType::Comment:
                ++$this->pos;

                return new CommentNode($token->value, $token->line);

            case TokenType::Tag:
                return $this->parseTag();

            case TokenType::ComponentOpen:
                return $this->parseComponent();

            case TokenType::DirectiveOpen:
                return $this->parseDirective();

            default:
                throw SyntaxException::tagUnexpected($this->describe($token), $token->line);
        }
    }

    /**
     * Parse an isolated output token without relying on the surrounding block.
     *
     * @internal Used by the opt-in CLI diagnostic pass; callers provide an output or raw-output token.
     */
    public function parseOutput(Token $token): Node
    {
        if ($token->value === '') {
            throw SyntaxException::outputTagEmpty(expression: '', line: $token->line);
        }

        if (preg_match('/^slot\(\s*(["\'])([a-zA-Z0-9_.:-]+)\1\s*\)$/', $token->value, $m) === 1) {
            return new SlotNode(name: $m[2], defaultBody: null, line: $token->line);
        }

        $escape = $token->type === TokenType::RawOutput ? EscapeStrategy::None : EscapeStrategy::Html;

        return $this->outputNode(source: $token->value, escape: $escape, line: $token->line);
    }

    private function outputNode(string $source, EscapeStrategy $escape, int $line): VariableNode|NullsafeFilterNode
    {
        $tokens = $this->expressionLexer->tokenize($source, $line);
        $depth  = 0;

        NestingLimit::check(tokens: $tokens, expression: $source, line: $line);

        foreach ($tokens as $index => $token) {
            $depth += self::depthDelta($token);

            $isPipe     = $depth === 0 && $token->is(TokenType::Punctuation, '|');
            $isNullsafe = $depth === 0 && $token->is(TokenType::Operator, '?|');

            if (!$isPipe && !$isNullsafe) {
                continue;
            }

            $expression = trim(substr($source, 0, $token->offset));

            if ($expression === '') {
                throw SyntaxException::filterWithoutExpression(expression: $source, line: $line);
            }

            $filters = $this->parseFilterChain(tokens: $tokens, index: $index, source: $source, line: $line);

            return $isNullsafe
                ? new NullsafeFilterNode(expression: $expression, filters: $filters, line: $line)
                : new VariableNode(expression: $expression, filters: $filters, escape: $escape, line: $line);
        }

        return new VariableNode(expression: $source, filters: [], escape: $escape, line: $line);
    }

    /**
     * @param list<Token> $tokens
     *
     * @return list<FilterNode>
     */
    private function parseFilterChain(array $tokens, int $index, string $source, int $line): array
    {
        $filters = [];

        while ($tokens[$index]->type !== TokenType::End) {
            $pipe = $tokens[$index];
            $name = $tokens[$index + 1] ?? null;

            if (!($pipe->is(TokenType::Punctuation, '|') || ($filters === [] && $pipe->is(TokenType::Operator, '?|')))
                || $name === null || $name->type !== TokenType::Name
            ) {
                throw SyntaxException::filterChainMalformed(expression: $source, line: $line);
            }

            $index    += 2;
            $arguments = [];
            $opener    = $tokens[$index];

            if ($opener->is(TokenType::Punctuation, '(')) {
                $close     = $this->matchingClose(tokens: $tokens, open: $index, source: $source, line: $line);
                $arguments = $this->splitArguments(
                    substr($source, $opener->offset + 1, $tokens[$close]->offset - $opener->offset - 1),
                    $line,
                );
                $index = $close + 1;
            } elseif ($opener->is(TokenType::Punctuation, ':')) {
                $end       = $this->nextTopLevelPipe($tokens, $index + 1);
                $arguments = $this->splitArguments(
                    substr($source, $opener->offset + 1, $tokens[$end]->offset - $opener->offset - 1),
                    $line,
                );
                $index = $end;
            }

            $filters[] = new FilterNode(name: $name->value, arguments: $arguments, line: $line);
        }

        return $filters;
    }

    // ── Tags ─────────────────────────────────────────────────────────────

    private function parseTag(): Node
    {
        $token          = $this->current();
        [$word, $rest]  = $this->splitTag($token);
        $line           = $token->line;
        ++$this->pos;

        return match ($word) {
            'if'        => $this->parseIf($rest, $line),
            'for'       => $this->parseFor($rest, $line),
            'set'       => $this->parseSet($rest, $line),
            'block'     => $this->parseBlock($rest, $line),
            'include'   => $this->parseInclude($rest, $line),
            'macro'     => $this->parseMacro($rest, $line),
            'import'    => $this->parseImport($rest, $line),
            'from'      => $this->parseFrom($rest, $line),
            'spaceless' => $this->parseSpaceless($rest, $line),
            'slot'      => $this->parseSlot($rest, $line),
            default     => throw SyntaxException::tagUnknown(tag: $word, line: $line),
        };
    }

    private function parseIf(string $condition, int $line): IfNode
    {
        $this->requireExpression(expression: $condition, tag: 'if', line: $line);
        $branches = [['condition' => $condition, 'body' => $this->parseBody(until: ['elseif', 'else', 'endif'], opener: 'if', line: $line)]];
        $else     = null;

        while (true) {
            [$word, $rest] = $this->splitTag($this->current());
            ++$this->pos;

            if ($word === 'elseif') {
                $this->requireExpression(expression: $rest, tag: 'elseif', line: $line);
                $branches[] = ['condition' => $rest, 'body' => $this->parseBody(until: ['elseif', 'else', 'endif'], opener: 'if', line: $line)];

                continue;
            }

            if ($word === 'else') {
                $else = $this->parseBody(until: ['endif'], opener: 'if', line: $line);
                $this->expectEnd(word: 'endif', opener: 'if', line: $line);
            }

            return new IfNode(branches: $branches, elseBranch: $else, line: $line);
        }
    }

    private function parseFor(string $header, int $line): ForNode
    {
        [$collection, $key, $value] = $this->parseLoopHeader(header: $header, line: $line, allowAs: false);
        $body                       = $this->parseBody(until: ['else', 'endfor'], opener: 'for', line: $line);
        $word                       = $this->splitTag($this->current())[0];
        ++$this->pos;
        $else = null;

        if ($word === 'else') {
            $else = $this->parseBody(until: ['endfor'], opener: 'for', line: $line);
            $this->expectEnd(word: 'endfor', opener: 'for', line: $line);
        }

        return new ForNode(valueVar: $value, keyVar: $key, collection: $collection, body: $body, elseBody: $else, line: $line);
    }

    private function parseSet(string $header, int $line): SetNode
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);

        if ($tokens[0]->type !== TokenType::Name) {
            throw SyntaxException::setWithoutVariable(expression: $header, line: $line);
        }

        $name = $tokens[0]->value;

        if ($tokens[1]->is(TokenType::Operator, '=')) {
            $expression = trim(substr($header, $tokens[1]->offset + 1));
            $this->requireExpression(expression: $expression, tag: 'set', line: $line);

            return new SetNode(name: $name, expression: $expression, body: null, line: $line, origin: $this->origin);
        }

        if ($tokens[1]->type !== TokenType::End) {
            throw SyntaxException::setMalformed(expression: $header, line: $line);
        }

        $body = $this->parseBody(until: ['endset'], opener: 'set', line: $line);
        $this->expectEnd(word: 'endset', opener: 'set', line: $line);

        return new SetNode(name: $name, expression: null, body: $body, line: $line, origin: $this->origin);
    }

    private function parseBlock(string $header, int $line): BlockNode
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);

        if ($tokens[0]->type !== TokenType::Name) {
            throw SyntaxException::blockWithoutName(expression: $header, line: $line);
        }

        if ($tokens[1]->type !== TokenType::End) {
            $shorthand = trim(substr($header, $tokens[1]->offset));

            $body = [$this->outputNode(source: $shorthand, escape: EscapeStrategy::Html, line: $line)];

            return new BlockNode(name: $tokens[0]->value, body: $body, line: $line, origin: $this->origin);
        }

        $body = $this->parseBody(until: ['endblock'], opener: 'block', line: $line);
        $this->expectEnd(word: 'endblock', opener: 'block', line: $line);

        return new BlockNode(name: $tokens[0]->value, body: $body, line: $line, origin: $this->origin);
    }

    private function parseInclude(string $header, int $line): IncludeNode
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);
        $end    = strlen($header);
        $with   = null;
        $only   = false;
        $ignore = false;

        // From the last option to the first, so that each one ends where the one after it starts.
        foreach (array_reverse($this->topLevelKeywords($tokens, ['ignore', 'with', 'only']), true) as $index => $keyword) {
            $start = $tokens[$index]->offset;

            if ($keyword === 'ignore' && !($tokens[$index + 1] ?? null)?->is(TokenType::Name, 'missing')) {
                throw SyntaxException::includeIgnoreMalformed(expression: $header, line: $line);
            }

            if ($keyword === 'with' && $with === null) {
                $with = trim(substr($header, $start + strlen('with'), $end - $start - strlen('with')));
                $this->requireExpression(expression: $with, tag: 'include … with', line: $line);
            }

            $only   = $only || $keyword === 'only';
            $ignore = $ignore || $keyword === 'ignore';
            $end    = $start;
        }

        $template = trim(substr($header, 0, $end));
        $this->requireExpression(expression: $template, tag: 'include', line: $line);

        return new IncludeNode(template: $template, with: $with, only: $only, ignoreMissing: $ignore, inlined: null, line: $line);
    }

    private function parseMacro(string $header, int $line): MacroNode
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);

        if ($tokens[0]->type !== TokenType::Name || !$tokens[1]->is(TokenType::Punctuation, '(')) {
            throw SyntaxException::macroSignatureMalformed(expression: $header, line: $line);
        }

        $close      = $this->matchingClose(tokens: $tokens, open: 1, source: $header, line: $line);
        $parameters = [];

        foreach ($this->splitArguments(substr($header, $tokens[1]->offset + 1, $tokens[$close]->offset - $tokens[1]->offset - 1), $line) as $parameter) {
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*(?:=\s*(.+))?$/s', $parameter, $m) !== 1) {
                throw SyntaxException::macroParameterInvalid(expression: $parameter, line: $line);
            }

            $parameters[$m[1]] = isset($m[2]) ? trim($m[2]) : null;
        }

        $body = $this->parseBody(until: ['endmacro'], opener: 'macro', line: $line);
        $this->expectEnd(word: 'endmacro', opener: 'macro', line: $line);

        return new MacroNode(name: $tokens[0]->value, parameters: $parameters, body: $body, line: $line, origin: $this->origin);
    }

    private function parseImport(string $header, int $line): ImportNode
    {
        $tokens   = $this->expressionLexer->tokenize($header, $line);
        $keywords = $this->topLevelKeywords($tokens, ['as']);
        $as       = array_key_first($keywords);

        if ($as === null || ($tokens[$as + 1] ?? null)?->type !== TokenType::Name) {
            throw SyntaxException::importMalformed(expression: $header, line: $line);
        }

        $template = $this->stringLiteral(source: substr($header, 0, $tokens[$as]->offset), line: $line, tag: 'import');

        return new ImportNode(template: $template, alias: $tokens[$as + 1]->value, names: [], line: $line, origin: $this->origin);
    }

    private function parseFrom(string $header, int $line): ImportNode
    {
        $tokens   = $this->expressionLexer->tokenize($header, $line);
        $keywords = $this->topLevelKeywords($tokens, ['import']);
        $import   = array_key_first($keywords);

        if ($import === null) {
            throw SyntaxException::fromImportMalformed(expression: $header, line: $line);
        }

        $template = $this->stringLiteral(source: substr($header, 0, $tokens[$import]->offset), line: $line, tag: 'from');
        $names    = [];

        foreach ($this->splitArguments(substr($header, $tokens[$import]->offset + 6), $line) as $entry) {
            if (preg_match('/^([a-zA-Z_]\w*)(?:\s+as\s+([a-zA-Z_]\w*))?$/', $entry, $m) !== 1) {
                throw SyntaxException::importedNameInvalid(expression: $entry, line: $line);
            }

            $names[$m[1]] = $m[2] ?? $m[1];
        }

        return new ImportNode(template: $template, alias: '', names: $names, line: $line, origin: $this->origin);
    }

    private function parseSpaceless(string $header, int $line): SpacelessNode
    {
        if ($header !== '') {
            throw SyntaxException::spacelessWithArguments(expression: $header, line: $line);
        }

        $body = $this->parseBody(until: ['endspaceless'], opener: 'spaceless', line: $line);
        $this->expectEnd(word: 'endspaceless', opener: 'spaceless', line: $line);

        return new SpacelessNode($body, $line);
    }

    private function parseSlot(string $header, int $line): SlotNode
    {
        $name = preg_match('/^[a-zA-Z_][\w.:-]*$/', $header) === 1
            ? $header
            : $this->stringLiteral(source: $header, line: $line, tag: 'slot');

        $body = $this->parseBody(until: ['endslot'], opener: 'slot', line: $line);
        $this->expectEnd(word: 'endslot', opener: 'slot', line: $line);

        return new SlotNode(name: $name, defaultBody: $body, line: $line);
    }

    // ── Components & directives ──────────────────────────────────────────

    private function parseComponent(): ComponentNode
    {
        $open  = $this->current();
        $props = $this->componentProps($open);
        ++$this->pos;

        if (($open->meta['selfClosing'] ?? false) === true) {
            return new ComponentNode(componentName: $open->value, props: $props, slots: [], line: $open->line);
        }

        $slots = ['default' => []];

        while (true) {
            $token = $this->current();

            if ($token->type === TokenType::Eof) {
                throw SyntaxException::unclosedBlock('<x-' . $open->value . '>', $open->line);
            }

            if ($token->type === TokenType::ComponentClose) {
                if ($token->value !== $open->value) {
                    throw SyntaxException::tagUnexpected('</x-' . $token->value . '>', $token->line);
                }

                ++$this->pos;

                break;
            }

            if ($token->type === TokenType::SlotOpen) {
                [$name, $body]  = $this->parseSlotContent($token);
                $slots[$name]   = $body;

                continue;
            }

            $slots['default'][] = $this->parseStatement();
        }

        if (self::isInert($slots['default'])) {
            unset($slots['default']);
        }

        return new ComponentNode(componentName: $open->value, props: $props, slots: $slots, line: $open->line);
    }

    /** @return array{0: string, 1: list<Node>} */
    private function parseSlotContent(Token $open): array
    {
        $name = $open->meta['attributes']['name'] ?? null;

        if (!is_string($name) || $name === '') {
            throw SyntaxException::slotWithoutName(expression: '<x-slot>', line: $open->line);
        }

        ++$this->pos;
        $body = [];

        while ($this->current()->type !== TokenType::SlotClose) {
            if ($this->atEnd()) {
                throw SyntaxException::unclosedBlock('<x-slot name="' . $name . '">', $open->line);
            }

            $body[] = $this->parseStatement();
        }

        ++$this->pos;

        return [$name, $body];
    }

    /** @return array<string, string> */
    private function componentProps(Token $open): array
    {
        $props      = [];
        $attributes = $open->meta['attributes'] ?? [];

        foreach (array_map('strval', array_keys($attributes)) as $name) {
            $value = $attributes[$name];

            if (str_starts_with($name, ':') || $value === null) {
                $props[str_starts_with($name, ':') ? $name : ':' . $name] = $value ?? 'true';

                continue;
            }

            if (str_contains($value, '{{') || str_contains($value, '{%')) {
                throw SyntaxException::propInterpolated(expression: $value, line: $open->line);
            }

            $props[$name] = $value;
        }

        return $props;
    }

    private function parseDirective(): DirectiveNode
    {
        $open = $this->current();
        $line = $open->line;
        ++$this->pos;

        $directives       = $this->directiveExpressions($open, $line);
        $markup           = new SourceText($open->meta['markup'] ?? '', $open->meta['lines'] ?? [0 => $line]);
        [$markup, $class] = isset($directives['class']) ? $this->extractClassAttribute($markup) : [$markup, []];
        $selfClosing = ($open->meta['selfClosing'] ?? false) === true;
        $body        = $selfClosing || ($open->meta['void'] ?? false) === true ? [] : $this->directiveBody($open, $line);

        return new DirectiveNode(
            tag: $open->meta['name'] ?? $open->value,
            directives: $directives,
            attributes: $this->parseFragment($markup),
            body: $body,
            classAttribute: $class,
            selfClosing: $selfClosing,
            line: $line,
            void: $open->meta['void'] ?? null,
        );
    }

    /**
     * The t:* expressions of a directive element, each checked; t:foreach is
     * expanded into its collection, key and value.
     *
     * @return array<string, string>
     */
    private function directiveExpressions(Token $open, int $line): array
    {
        $directives = [];

        foreach ($open->meta['directives'] ?? [] as $name => $expression) {
            $this->requireExpression(expression: $expression, tag: 't:' . $name, line: $line);
            $directives[$name] = $expression;
        }

        if (isset($directives['foreach'])) {
            [$collection, $key, $value]  = $this->parseLoopHeader(header: $directives['foreach'], line: $line, allowAs: true);
            $directives['foreach']       = $collection;
            $directives['foreach.key']   = $key ?? '';
            $directives['foreach.value'] = $value;
        }

        return $directives;
    }

    /**
     * Takes the class attribute that t:class merges with out of the markup and
     * parses its value.
     *
     * @return array{0: SourceText, 1: list<Node>} markup without it, parsed value
     */
    private function extractClassAttribute(SourceText $markup): array
    {
        foreach ((new TagReader($markup->text))->attributes() as $attribute) {
            if (strcasecmp($attribute->name, 'class') === 0 && $this->isClassOfElement($attribute, $markup->text)) {
                $value = $attribute->value ?? '';
                $line  = $markup->lineAt($attribute->end) - substr_count($value, "\n");

                return [$markup->without($attribute->start, $attribute->end), $this->parseFragment(new SourceText($value, [0 => $line]))];
            }
        }

        return [$markup, []];
    }

    /**
     * Whether an element has a class attribute whatever the conditions of its tag say. As in 5.2.0, one with quotes and
     * spaces around it counts for the element in any place.
     */
    private function isClassOfElement(TagAttribute $attribute, string $markup): bool
    {
        // Right after a statement, as in {% if a %}class="b", it belongs to that statement.
        if ($attribute->start + strspn($markup, TagReader::SPACE . '/', $attribute->start) !== $attribute->at) {
            return false;
        }

        return ($attribute->quoted && strspn($markup, TagReader::SPACE, $attribute->end) > 0)
            || ($this->isWhole(substr($markup, 0, $attribute->start)) && $this->isWhole($attribute->value ?? ''));
    }

    /** Whether each block that starts in a part of a tag also ends in it, and the other way round. */
    private function isWhole(string $markup): bool
    {
        try {
            $this->parseFragment(new SourceText($markup));
        } catch (CompilationException) {
            return false; // An error of another kind is found again in the whole tag.
        }

        return true;
    }

    /** @return list<Node> the statements up to the element's closing tag, which is consumed */
    private function directiveBody(Token $open, int $line): array
    {
        $body = [];

        while ($this->current()->type !== TokenType::DirectiveClose) {
            if ($this->atEnd()) {
                throw SyntaxException::unclosedBlock('<' . $open->value . '>', $line);
            }

            $body[] = $this->parseStatement();
        }

        ++$this->pos;

        return $body;
    }

    /** @return list<Node> */
    private function parseFragment(SourceText $markup): array
    {
        if ($markup->text === '') {
            return [];
        }

        $tokens = $this->lexer->tokenize($markup->text, $markup->lines);

        return (new self($this->lexer, $this->expressionLexer))->template($tokens, $this->origin)->body;
    }

    /**
     * Parse `k, v in items` (for tag) or `items as k => v` / `$items as $v` (t:foreach).
     *
     * @return array{0: string, 1: ?string, 2: string} collection, key, value
     */
    private function parseLoopHeader(string $header, int $line, bool $allowAs): array
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);
        $as     = $allowAs ? array_key_first($this->topLevelKeywords($tokens, ['as'])) : null;

        [$collection, $key, $value] = $as !== null
            ? $this->asLoopHeader(tokens: $tokens, as: $as, header: $header, line: $line)
            : $this->inLoopHeader(tokens: $tokens, header: $header, line: $line);

        if ($collection === '') {
            throw SyntaxException::loopWithoutCollection(expression: $header, line: $line);
        }

        return [$collection, $key, $value];
    }

    /**
     * `items as item` or `items as key => item`, `as` at token index $as.
     *
     * @param list<Token> $tokens
     *
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function asLoopHeader(array $tokens, int $as, string $header, int $line): array
    {
        $collection = trim(substr($header, 0, $tokens[$as]->offset));
        $first      = $tokens[$as + 1] ?? null;
        $arrow      = $tokens[$as + 2] ?? null;

        if ($first?->type === TokenType::Name && $arrow?->is(TokenType::Operator, '=>')
            && ($tokens[$as + 3] ?? null)?->type === TokenType::Name && $tokens[$as + 4]->type === TokenType::End
        ) {
            return [$collection, $first->value, $tokens[$as + 3]->value];
        }

        if ($first?->type === TokenType::Name && $arrow?->type === TokenType::End) {
            return [$collection, null, $first->value];
        }

        throw SyntaxException::foreachMalformed(expression: $header, line: $line);
    }

    /**
     * `item in items` or `key, item in items`.
     *
     * @param list<Token> $tokens
     *
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function inLoopHeader(array $tokens, string $header, int $line): array
    {
        $names = [];
        $index = 0;

        while ($tokens[$index]->type === TokenType::Name && $tokens[$index]->value !== 'in') {
            $names[] = $tokens[$index]->value;
            $index  += $tokens[$index + 1]->is(TokenType::Punctuation, ',') ? 2 : 1;
        }

        if (!$tokens[$index]->is(TokenType::Name, 'in') || $names === [] || count($names) > 2) {
            throw SyntaxException::forInMalformed(expression: $header, line: $line);
        }

        return [
            trim(substr($header, $tokens[$index]->offset + 2)),
            count($names) === 2 ? $names[0] : null,
            $names[count($names) - 1],
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * @param list<string> $until
     *
     * @return list<Node>
     */
    private function parseBody(array $until, string $opener, int $line): array
    {
        $body = [];

        while (true) {
            $token = $this->current();

            if ($token->type === TokenType::Eof) {
                throw SyntaxException::unclosedBlock($opener, $line);
            }

            if ($token->type === TokenType::Tag && in_array($this->splitTag($token)[0], $until, true)) {
                return $body;
            }

            $body[] = $this->parseStatement();
        }
    }

    private function expectEnd(string $word, string $opener, int $line): void
    {
        $token = $this->current();

        if ($token->type !== TokenType::Tag || $this->splitTag($token)[0] !== $word) {
            throw SyntaxException::unclosedBlock($opener, $line);
        }

        ++$this->pos;
    }

    /** @return array{0: string, 1: string} lower-cased tag word and the remaining header */
    private function splitTag(Token $token): array
    {
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*(.*)$/s', $token->value, $m) !== 1) {
            throw SyntaxException::tagUnexpected($token->value, $token->line);
        }

        return [strtolower($m[1]), trim($m[2])];
    }

    private function stringLiteral(string $source, int $line, string $tag): string
    {
        $source = trim($source);

        if ($source === '_self') {
            return '_self';
        }

        $tokens = $this->expressionLexer->tokenize($source, $line);

        if (count($tokens) !== 2 || $tokens[0]->type !== TokenType::String) {
            throw SyntaxException::stringLiteralRequired(expression: $source, line: $line);
        }

        return $tokens[0]->value;
    }

    private function requireExpression(string $expression, string $tag, int $line): void
    {
        if (trim($expression) === '') {
            throw SyntaxException::expressionRequired(expression: '', line: $line);
        }
    }

    /**
     * @param list<Token>  $tokens
     * @param list<string> $keywords
     *
     * @return array<int, string> token index → keyword, top level only; a member or a filter with such a name is none
     */
    private function topLevelKeywords(array $tokens, array $keywords): array
    {
        $found    = [];
        $depth    = 0;
        $isMember = false;

        foreach ($tokens as $index => $token) {
            $depth += self::depthDelta($token);

            if ($depth === 0 && !$isMember && $token->type === TokenType::Name && in_array($token->value, $keywords, true)) {
                $found[$index] = $token->value;
            }

            $isMember = $token->is(TokenType::Punctuation, '.') || $token->is(TokenType::Punctuation, '|');
        }

        return $found;
    }

    /** @return list<string> top-level comma-separated sources */
    private function splitArguments(string $source, int $line): array
    {
        if (trim($source) === '') {
            return [];
        }

        $tokens    = $this->expressionLexer->tokenize($source, $line);
        $arguments = [];
        $depth     = 0;
        $start     = 0;

        foreach ($tokens as $token) {
            $depth += self::depthDelta($token);

            if (($depth === 0 && $token->is(TokenType::Punctuation, ',')) || $token->type === TokenType::End) {
                $argument = trim(substr($source, $start, $token->offset - $start));

                if ($argument === '') {
                    throw SyntaxException::argumentEmpty(expression: $source, line: $line);
                }

                $arguments[] = $argument;
                $start       = $token->offset + 1;
            }
        }

        return $arguments;
    }

    /** @param list<Token> $tokens */
    private function matchingClose(array $tokens, int $open, string $source, int $line): int
    {
        $depth = 0;

        for ($i = $open, $count = count($tokens); $i < $count; ++$i) {
            $depth += self::depthDelta($tokens[$i]);

            if ($depth === 0) {
                return $i;
            }
        }

        throw SyntaxException::parenthesesUnbalanced(expression: $source, line: $line);
    }

    /** @param list<Token> $tokens */
    private function nextTopLevelPipe(array $tokens, int $from): int
    {
        $depth = 0;

        for ($i = $from, $count = count($tokens); $i < $count; ++$i) {
            $depth += self::depthDelta($tokens[$i]);

            if ($tokens[$i]->type === TokenType::End || ($depth === 0 && $tokens[$i]->is(TokenType::Punctuation, '|'))) {
                return $i;
            }
        }

        return $count - 1;
    }

    private static function depthDelta(Token $token): int
    {
        if ($token->type !== TokenType::Punctuation) {
            return 0;
        }

        return match ($token->value) {
            '(', '[', '{' => 1,
            ')', ']', '}' => -1,
            default       => 0,
        };
    }

    private function describe(Token $token): string
    {
        return match ($token->type) {
            TokenType::ComponentClose => '</x-' . $token->value . '>',
            TokenType::SlotOpen       => '<x-slot>',
            TokenType::SlotClose      => '</x-slot>',
            TokenType::DirectiveClose => '</' . $token->value . '>',
            default                   => $token->value,
        };
    }

    private function current(): Token
    {
        return $this->tokens[$this->pos] ?? new Token(type: TokenType::Eof, value: '', line: 0, offset: 0);
    }

    private function atEnd(): bool
    {
        return $this->current()->type === TokenType::Eof;
    }
}
