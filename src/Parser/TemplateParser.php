<?php

declare(strict_types=1);

namespace KaririCode\Template\Parser;

use KaririCode\Template\AST\Node;
use KaririCode\Template\AST\Node\BlockNode;
use KaririCode\Template\AST\Node\CommentNode;
use KaririCode\Template\AST\Node\ComponentNode;
use KaririCode\Template\AST\Node\DirectiveNode;
use KaririCode\Template\AST\Node\FilterNode;
use KaririCode\Template\AST\Node\ForNode;
use KaririCode\Template\AST\Node\IfNode;
use KaririCode\Template\AST\Node\ImportNode;
use KaririCode\Template\AST\Node\IncludeNode;
use KaririCode\Template\AST\Node\MacroNode;
use KaririCode\Template\AST\Node\NullsafeFilterNode;
use KaririCode\Template\AST\Node\SetNode;
use KaririCode\Template\AST\Node\SlotNode;
use KaririCode\Template\AST\Node\SpacelessNode;
use KaririCode\Template\AST\Node\TemplateNode;
use KaririCode\Template\AST\Node\TextNode;
use KaririCode\Template\AST\Node\VariableNode;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Expression\ExpressionLexer;
use KaririCode\Template\Lexer\TemplateLexer;
use KaririCode\Template\Lexer\Token;
use KaririCode\Template\Lexer\TokenType;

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
 * Side effects: none.
 *
 * Example:
 *
 *     $ast = (new TemplateParser())->parse('{% if user %}Hi{% endif %}');
 *
 * ARFA 1.3 P1: Immutable State Transformation — tokens in, immutable AST out.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): every failure is a coded, line-accurate exception.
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

    public function __construct(
        private readonly TemplateLexer $lexer = new TemplateLexer(),
        private readonly ExpressionLexer $expressionLexer = new ExpressionLexer(),
    ) {}

    /** @throws SyntaxException on grammar errors */
    public function parse(string $source): TemplateNode
    {
        $this->tokens = $this->lexer->tokenize($source);
        $this->pos    = 0;
        $parent       = null;
        $body         = [];

        while (!$this->atEnd()) {
            $token = $this->current();

            if ($token->type === TokenType::Tag && $this->splitTag($token)[0] === 'extends') {
                if ($parent !== null || !self::isInert($body)) {
                    throw SyntaxException::unexpectedTag('extends', $token->line, 'extends must be the first tag, used once');
                }

                ++$this->pos;
                $parent = $this->stringLiteral($this->splitTag($token)[1], $token->line, 'extends');

                continue;
            }

            $body[] = $this->parseStatement();
        }

        return new TemplateNode($body, $parent, 1);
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

    private function parseStatement(): Node
    {
        $token = $this->current();

        switch ($token->type) {
            case TokenType::Text:
                ++$this->pos;

                return new TextNode($token->value, $token->line);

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
                throw SyntaxException::unexpectedTag($this->describe($token), $token->line);
        }
    }

    private function parseOutput(Token $token): Node
    {
        if ($token->value === '') {
            throw SyntaxException::invalidExpression('', $token->line, 'empty output tag');
        }

        if (preg_match('/^slot\(\s*(["\'])([a-zA-Z0-9_.:-]+)\1\s*\)$/', $token->value, $m) === 1) {
            return new SlotNode($m[2], null, $token->line);
        }

        $escape = $token->type === TokenType::RawOutput ? EscapeStrategy::None : EscapeStrategy::Html;

        return $this->outputNode($token->value, $escape, $token->line);
    }

    private function outputNode(string $source, EscapeStrategy $escape, int $line): VariableNode|NullsafeFilterNode
    {
        $tokens = $this->expressionLexer->tokenize($source, $line);
        $depth  = 0;

        foreach ($tokens as $index => $token) {
            $depth += self::depthDelta($token);

            $isPipe     = $depth === 0 && $token->is(TokenType::Punctuation, '|');
            $isNullsafe = $depth === 0 && $token->is(TokenType::Operator, '?|');

            if (!$isPipe && !$isNullsafe) {
                continue;
            }

            $expression = trim(substr($source, 0, $token->offset));

            if ($expression === '') {
                throw SyntaxException::invalidExpression($source, $line, 'missing expression before filter');
            }

            $filters = $this->parseFilterChain($tokens, $index, $source, $line);

            return $isNullsafe
                ? new NullsafeFilterNode($expression, $filters, $line)
                : new VariableNode($expression, $filters, $escape, $line);
        }

        return new VariableNode($source, [], $escape, $line);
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
                throw SyntaxException::invalidExpression($source, $line, 'malformed filter chain');
            }

            $index    += 2;
            $arguments = [];
            $opener    = $tokens[$index];

            if ($opener->is(TokenType::Punctuation, '(')) {
                $close     = $this->matchingClose($tokens, $index, $source, $line);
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

            $filters[] = new FilterNode($name->value, $arguments, $line);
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
            default     => throw SyntaxException::unexpectedTag(
                $word,
                $line,
                'expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim',
            ),
        };
    }

    private function parseIf(string $condition, int $line): IfNode
    {
        $this->requireExpression($condition, 'if', $line);
        $branches = [['condition' => $condition, 'body' => $this->parseBody(['elseif', 'else', 'endif'], 'if', $line)]];
        $else     = null;

        while (true) {
            [$word, $rest] = $this->splitTag($this->current());
            ++$this->pos;

            if ($word === 'elseif') {
                $this->requireExpression($rest, 'elseif', $line);
                $branches[] = ['condition' => $rest, 'body' => $this->parseBody(['elseif', 'else', 'endif'], 'if', $line)];

                continue;
            }

            if ($word === 'else') {
                $else = $this->parseBody(['endif'], 'if', $line);
                $this->expectEnd('endif', 'if', $line);
            }

            return new IfNode($branches, $else, $line);
        }
    }

    private function parseFor(string $header, int $line): ForNode
    {
        [$collection, $key, $value] = $this->parseLoopHeader($header, $line, allowAs: false);
        $body                       = $this->parseBody(['else', 'endfor'], 'for', $line);
        $word                       = $this->splitTag($this->current())[0];
        ++$this->pos;
        $else = null;

        if ($word === 'else') {
            $else = $this->parseBody(['endfor'], 'for', $line);
            $this->expectEnd('endfor', 'for', $line);
        }

        return new ForNode($value, $key, $collection, $body, $else, $line);
    }

    private function parseSet(string $header, int $line): SetNode
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);

        if ($tokens[0]->type !== TokenType::Name) {
            throw SyntaxException::invalidExpression($header, $line, 'set expects a variable name');
        }

        $name = $tokens[0]->value;

        if ($tokens[1]->is(TokenType::Operator, '=')) {
            $expression = trim(substr($header, $tokens[1]->offset + 1));
            $this->requireExpression($expression, 'set', $line);

            return new SetNode($name, $expression, null, $line);
        }

        if ($tokens[1]->type !== TokenType::End) {
            throw SyntaxException::invalidExpression($header, $line, 'expected "=" or end of set tag');
        }

        $body = $this->parseBody(['endset'], 'set', $line);
        $this->expectEnd('endset', 'set', $line);

        return new SetNode($name, null, $body, $line);
    }

    private function parseBlock(string $header, int $line): BlockNode
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);

        if ($tokens[0]->type !== TokenType::Name) {
            throw SyntaxException::invalidExpression($header, $line, 'block expects a name');
        }

        if ($tokens[1]->type !== TokenType::End) {
            $shorthand = trim(substr($header, $tokens[1]->offset));

            return new BlockNode($tokens[0]->value, [$this->outputNode($shorthand, EscapeStrategy::Html, $line)], $line);
        }

        $body = $this->parseBody(['endblock'], 'block', $line);
        $this->expectEnd('endblock', 'block', $line);

        return new BlockNode($tokens[0]->value, $body, $line);
    }

    private function parseInclude(string $header, int $line): IncludeNode
    {
        $tokens   = $this->expressionLexer->tokenize($header, $line);
        $keywords = $this->topLevelKeywords($tokens, ['ignore', 'with', 'only']);
        $first    = $keywords === [] ? null : min(array_keys($keywords));
        $template = trim($first === null ? $header : substr($header, 0, $tokens[$first]->offset));
        $with     = null;
        $only     = false;
        $ignore   = false;

        $this->requireExpression($template, 'include', $line);

        foreach ($keywords as $index => $keyword) {
            if ($keyword === 'ignore') {
                if (!($tokens[$index + 1] ?? null)?->is(TokenType::Name, 'missing')) {
                    throw SyntaxException::invalidExpression($header, $line, 'expected "ignore missing"');
                }

                $ignore = true;
            } elseif ($keyword === 'with') {
                $end  = array_search('only', $keywords, true);
                $stop = $end === false ? strlen($header) : $tokens[$end]->offset;
                $with = trim(substr($header, $tokens[$index]->offset + 4, $stop - $tokens[$index]->offset - 4));
                $this->requireExpression($with, 'include … with', $line);
            } else {
                $only = true;
            }
        }

        return new IncludeNode($template, $with, $only, $ignore, null, $line);
    }

    private function parseMacro(string $header, int $line): MacroNode
    {
        $tokens = $this->expressionLexer->tokenize($header, $line);

        if ($tokens[0]->type !== TokenType::Name || !$tokens[1]->is(TokenType::Punctuation, '(')) {
            throw SyntaxException::invalidExpression($header, $line, 'macro expects name(parameters)');
        }

        $close      = $this->matchingClose($tokens, 1, $header, $line);
        $parameters = [];

        foreach ($this->splitArguments(substr($header, $tokens[1]->offset + 1, $tokens[$close]->offset - $tokens[1]->offset - 1), $line) as $parameter) {
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*(?:=\s*(.+))?$/s', $parameter, $m) !== 1) {
                throw SyntaxException::invalidExpression($parameter, $line, 'invalid macro parameter');
            }

            $parameters[$m[1]] = isset($m[2]) ? trim($m[2]) : null;
        }

        $body = $this->parseBody(['endmacro'], 'macro', $line);
        $this->expectEnd('endmacro', 'macro', $line);

        return new MacroNode($tokens[0]->value, $parameters, $body, $line);
    }

    private function parseImport(string $header, int $line): ImportNode
    {
        $tokens   = $this->expressionLexer->tokenize($header, $line);
        $keywords = $this->topLevelKeywords($tokens, ['as']);
        $as       = array_key_first($keywords);

        if ($as === null || ($tokens[$as + 1] ?? null)?->type !== TokenType::Name) {
            throw SyntaxException::invalidExpression($header, $line, 'expected import "template" as alias');
        }

        $template = $this->stringLiteral(substr($header, 0, $tokens[$as]->offset), $line, 'import');

        return new ImportNode($template, $tokens[$as + 1]->value, [], $line);
    }

    private function parseFrom(string $header, int $line): ImportNode
    {
        $tokens   = $this->expressionLexer->tokenize($header, $line);
        $keywords = $this->topLevelKeywords($tokens, ['import']);
        $import   = array_key_first($keywords);

        if ($import === null) {
            throw SyntaxException::invalidExpression($header, $line, 'expected from "template" import names');
        }

        $template = $this->stringLiteral(substr($header, 0, $tokens[$import]->offset), $line, 'from');
        $names    = [];

        foreach ($this->splitArguments(substr($header, $tokens[$import]->offset + 6), $line) as $entry) {
            if (preg_match('/^([a-zA-Z_]\w*)(?:\s+as\s+([a-zA-Z_]\w*))?$/', $entry, $m) !== 1) {
                throw SyntaxException::invalidExpression($entry, $line, 'invalid imported macro name');
            }

            $names[$m[1]] = $m[2] ?? $m[1];
        }

        return new ImportNode($template, '', $names, $line);
    }

    private function parseSpaceless(string $header, int $line): SpacelessNode
    {
        if ($header !== '') {
            throw SyntaxException::invalidExpression($header, $line, 'spaceless takes no arguments');
        }

        $body = $this->parseBody(['endspaceless'], 'spaceless', $line);
        $this->expectEnd('endspaceless', 'spaceless', $line);

        return new SpacelessNode($body, $line);
    }

    private function parseSlot(string $header, int $line): SlotNode
    {
        $name = preg_match('/^[a-zA-Z_][\w.:-]*$/', $header) === 1
            ? $header
            : $this->stringLiteral($header, $line, 'slot');

        $body = $this->parseBody(['endslot'], 'slot', $line);
        $this->expectEnd('endslot', 'slot', $line);

        return new SlotNode($name, $body, $line);
    }

    // ── Components & directives ──────────────────────────────────────────

    private function parseComponent(): ComponentNode
    {
        $open  = $this->current();
        $props = $this->componentProps($open);
        ++$this->pos;

        if (($open->meta['selfClosing'] ?? false) === true) {
            return new ComponentNode($open->value, $props, [], $open->line);
        }

        $slots = ['default' => []];

        while (true) {
            $token = $this->current();

            if ($token->type === TokenType::Eof) {
                throw SyntaxException::unclosedBlock('<x-' . $open->value . '>', $open->line);
            }

            if ($token->type === TokenType::ComponentClose) {
                if ($token->value !== $open->value) {
                    throw SyntaxException::unexpectedTag('</x-' . $token->value . '>', $token->line);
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

        return new ComponentNode($open->value, $props, $slots, $open->line);
    }

    /** @return array{0: string, 1: list<Node>} */
    private function parseSlotContent(Token $open): array
    {
        $name = $open->meta['attributes']['name'] ?? null;

        if (!is_string($name) || $name === '') {
            throw SyntaxException::invalidExpression('<x-slot>', $open->line, 'slot requires a name attribute');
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
        $props = [];

        foreach ($open->meta['attributes'] ?? [] as $name => $value) {

            if (str_starts_with($name, ':') || $value === null) {
                $props[str_starts_with($name, ':') ? $name : ':' . $name] = $value ?? 'true';

                continue;
            }

            if (str_contains($value, '{{') || str_contains($value, '{%')) {
                throw SyntaxException::invalidExpression(
                    $value,
                    $open->line,
                    'use :prop="expression" for dynamic component props',
                );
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

        $directives = $this->directiveExpressions($open, $line);
        [$markup, $class] = isset($directives['class'])
            ? $this->extractClassAttribute($open->meta['markup'] ?? '')
            : [$open->meta['markup'] ?? '', []];
        $selfClosing = ($open->meta['selfClosing'] ?? false) === true;
        $body        = $selfClosing || ($open->meta['void'] ?? false) === true ? [] : $this->directiveBody($open, $line);

        return new DirectiveNode(
            $open->value,
            $directives,
            $this->parseFragment($markup),
            $body,
            $class,
            $selfClosing,
            $line,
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
            $this->requireExpression($expression, 't:' . $name, $line);
            $directives[$name] = $expression;
        }

        if (isset($directives['foreach'])) {
            [$collection, $key, $value]  = $this->parseLoopHeader($directives['foreach'], $line, allowAs: true);
            $directives['foreach']       = $collection;
            $directives['foreach.key']   = $key ?? '';
            $directives['foreach.value'] = $value;
        }

        return $directives;
    }

    /**
     * Removes the first static class="…" attribute from the markup and parses
     * its value, which t:class merges with.
     *
     * @return array{0: string, 1: list<Node>} markup without it, parsed value
     */
    private function extractClassAttribute(string $markup): array
    {
        $class  = [];
        $markup = (string) preg_replace_callback(
            '/\s+class\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i',
            function (array $m) use (&$class): string {
                $class = $this->parseFragment($m[1] ?? $m[2] ?? '');

                return '';
            },
            $markup,
            1,
            flags: PREG_UNMATCHED_AS_NULL,
        );

        return [$markup, $class];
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
    private function parseFragment(string $markup): array
    {
        if ($markup === '') {
            return [];
        }

        return (new self($this->lexer, $this->expressionLexer))->parse($markup)->body;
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
            ? $this->asLoopHeader($tokens, $as, $header, $line)
            : $this->inLoopHeader($tokens, $header, $line);

        if ($collection === '') {
            throw SyntaxException::invalidExpression($header, $line, 'missing loop collection');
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

        throw SyntaxException::invalidExpression($header, $line, 'expected "items as item" or "items as key => item"');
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
            throw SyntaxException::invalidExpression($header, $line, 'expected "item in items" or "key, item in items"');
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
            throw SyntaxException::unexpectedTag($token->value, $token->line);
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
            throw SyntaxException::invalidExpression($source, $line, 'a string literal is required');
        }

        return $tokens[0]->value;
    }

    private function requireExpression(string $expression, string $tag, int $line): void
    {
        if (trim($expression) === '') {
            throw SyntaxException::invalidExpression('', $line, 'an expression is required');
        }
    }

    /**
     * @param list<Token>  $tokens
     * @param list<string> $keywords
     *
     * @return array<int, string> token index → keyword, top level only
     */
    private function topLevelKeywords(array $tokens, array $keywords): array
    {
        $found = [];
        $depth = 0;

        foreach ($tokens as $index => $token) {
            $depth += self::depthDelta($token);

            if ($depth === 0 && $token->type === TokenType::Name && in_array($token->value, $keywords, true)) {
                $found[$index] = $token->value;
            }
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
                    throw SyntaxException::invalidExpression($source, $line, 'empty argument');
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

        throw SyntaxException::invalidExpression($source, $line, 'unbalanced parentheses');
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
        return $this->tokens[$this->pos] ?? new Token(TokenType::Eof, '', 0, 0);
    }

    private function atEnd(): bool
    {
        return $this->current()->type === TokenType::Eof;
    }
}
