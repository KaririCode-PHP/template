<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Expression;

use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Lexer\Token;
use KaririCode\Template\Core\Lexer\TokenType;
use KaririCode\Template\Core\Security\ValueText;
use KaririCode\Template\Exception\SyntaxException;

/**
 * Compiles template expressions into PHP expressions.
 *
 * The language is closed: generated PHP is assembled only from validated
 * names, `var_export`ed literals and a fixed operator table. Variables
 * resolve through `$__ctx`, member access through `$__access`, filters and
 * functions through `$__filters` / `$__fns`, macros through `$__macros`.
 * Template authors can never inject raw PHP — the property the sandbox and
 * the context-aware escaper both rely on.
 *
 * Precedence (low → high): ternary, or, and, comparison/in, `..`, `~`,
 * `+ -`, `* / // %`, `is`, `**`, `??`; unary `not` 50, `- +` 500; postfix
 * `.`, `[]`, `()` and `|filter` bind tightest. Concatenation binds looser
 * than `+`/`-` (`"n=" ~ 1 + 1` is "n=2"), as in PHP 8 and Twig 4.
 *
 * Preconditions: with an ExtensionRegistry, filter and function names are validated at
 * compile time (TM_7017, TM_7018).
 *
 * Thread-safety: mutable while compiling; one instance per thread.
 *
 * Side effects: records the names it compiles as metadata for the security policy.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Expression\ExpressionCompiler;
 * use KaririCode\Template\Core\Extension\CoreExtension;
 * use KaririCode\Template\Core\Extension\ExtensionRegistry;
 *
 * $extensions = new ExtensionRegistry();
 * $extensions->register(new CoreExtension());
 * $compiler = new ExpressionCompiler($extensions);
 *
 * $php = $compiler->compile('customer.name|upper', line: 3);
 *
 * assert(str_contains($php, "\$__filters['upper']"));
 * assert($compiler->usedFilters === ['upper']);
 * assert($compiler->literalString('"footer"') === 'footer');
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — generated PHP is a pure function of the source.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): invalid expressions fail at compile time with line info.
 *
 * References: ADR-008; SPEC-001 §4.2.
 *
 * @see https://twig.symfony.com/doc/3.x/templates.html#expressions
 *
 * @api
 */
final class ExpressionCompiler
{
    /** @var array<string, array{0: int, 1: bool}> operator → [precedence, rightAssociative] */
    private const array BINARY = [
        'or'  => [10, false], '||' => [10, false],
        'and' => [15, false], '&&' => [15, false],
        '=='  => [20, false], '!=' => [20, false], '===' => [20, false], '!==' => [20, false],
        '<'   => [20, false], '>'  => [20, false], '<='  => [20, false], '>='  => [20, false],
        'in'  => [20, false], 'not in' => [20, false],
        '..'  => [25, false],
        '~'   => [27, false],
        '+'   => [30, false], '-'  => [30, false],
        '*'   => [60, false], '/'  => [60, false], '//' => [60, false], '%' => [60, false],
        'is'  => [100, false], 'is not' => [100, false],
        '**'  => [200, true],
        '??'  => [300, true],
    ];

    private const string IN_HELPER = '(static fn(mixed $needle, mixed $haystack): bool => is_array($haystack)'
        . ' ? in_array($needle, $haystack) : (is_string($haystack) ? !is_array($needle) && str_contains($haystack, (string) $needle)'
        . ' : ($haystack instanceof \Traversable && in_array($needle, iterator_to_array($haystack, false)))))';

    private const string NUMBER_HELPER = '(static fn(mixed $v): bool => is_int($v) || is_float($v))';

    private const string EMPTY_HELPER = '(static fn(mixed $v): bool => $v === null || $v === \'\''
        . ' || $v === false || $v === [] || ($v instanceof \Countable && count($v) === 0))';

    /** @var list<Token> */
    private array $tokens = [];
    private int $pos = 0;
    private string $source = '';
    private int $line = 0;

    /** @var array<string, true> */
    private array $macros = [];
    /** @var array<string, true> */
    private array $aliases = [];
    /** @var array<string, true> */
    private array $functionNames = [];
    /** @var array<string, true> */
    private array $filterNames = [];
    /** @var array<string, true> */
    private array $methodNames = [];
    /** @var array<string, string> compiled lookup → variable name (for `is defined`) */
    private array $plainLookups = [];
    private string $namespace = '';
    /** @var array<string, string> macros of the partial being compiled → their keys in `$__macros` */
    private array $ownMacros = [];

    /** @var list<string> functions referenced so far */
    public array $usedFunctions {
        get => array_keys($this->functionNames);
    }

    /** @var list<string> filters referenced so far */
    public array $usedFilters {
        get => array_keys($this->filterNames);
    }

    /** @var list<string> explicitly called method names */
    public array $usedMethods {
        get => array_map('strval', array_keys($this->methodNames));
    }

    /**
     * @param list<string> $macros macro names callable from this template ("input", "forms.input")
     */
    public function __construct(
        private readonly ?ExtensionRegistry $extensions = null,
        array $macros = [],
        private readonly ExpressionLexer $lexer = new ExpressionLexer(),
    ) {
        foreach ($macros as $macro) {
            $this->macros[$macro] = true;
            $segments = explode('.', $macro);
            array_pop($segments);

            while ($segments !== []) {
                $this->aliases[implode('.', $segments)] = true;
                array_pop($segments);
            }
        }
    }

    /** @throws SyntaxException on invalid syntax, nesting deeper than NestingLimit::LEVELS, unknown filters or unknown functions */
    public function compile(string $expression, int $line = 0): string
    {
        $this->source = $expression;
        $this->line   = $line;
        $this->tokens = $this->lexer->tokenize($expression, $line);
        $this->pos    = 0;

        NestingLimit::check(tokens: $this->tokens, expression: $expression, line: $line);

        if ($this->current()->type === TokenType::End) {
            throw SyntaxException::expressionEmpty(expression: $expression, line: $line);
        }

        $code = $this->parseExpression();

        if ($this->current()->type !== TokenType::End) {
            throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $this->current()->type);
        }

        return $code;
    }

    /**
     * Apply an output filter to an already compiled subject.
     *
     * @param list<string> $arguments argument expression sources
     */
    public function compileFilter(string $name, string $subject, array $arguments, int $line = 0): string
    {
        $compiled = [];
        $named    = false;

        foreach ($arguments as $argument) {
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*=(?!=)\s*(.+)$/s', $argument, $m) === 1) {
                $compiled[] = [$m[1], $this->compile($m[2], $line)];
                $named      = true;

                continue;
            }

            if ($named) {
                throw SyntaxException::positionalAfterNamed(expression: $argument, line: $line);
            }

            $compiled[] = [null, $this->compile($argument, $line)];
        }

        $this->line = $line;

        return $this->filterCall(name: $name, subject: $subject, arguments: $compiled);
    }

    /** Decoded value when the expression is a single string literal, null otherwise. */
    public function literalString(string $expression): ?string
    {
        $tokens = $this->lexer->tokenize($expression);

        return count($tokens) === 2 && $tokens[0]->type === TokenType::String ? $tokens[0]->value : null;
    }

    /** Resolve macro calls relative to $namespace, until the one before, which is returned, is entered again. */
    public function enterNamespace(string $namespace): string
    {
        $outer           = $this->namespace;
        $this->namespace = $namespace;

        return $outer;
    }

    /**
     * From here on the macros of a partial come before all others with the same name, until those before, which
     * are returned, are entered again.
     *
     * @param array<string, string> $macros name → key in `$__macros`
     *
     * @return array<string, string>
     */
    public function enterPartial(array $macros): array
    {
        $outer           = $this->ownMacros;
        $this->ownMacros = $macros;

        return $outer;
    }

    /** The key in `$__macros` of a macro that is defined here. */
    public function macroKey(string $name): string
    {
        return $this->ownMacros[$name] ?? $name;
    }

    // ── Precedence climbing ──────────────────────────────────────────────

    private function parseExpression(int $minPrecedence = 0): string
    {
        $left = $this->parseUnary();

        while (($operator = $this->peekBinary()) !== null) {
            [$symbol, $width]      = $operator;
            [$precedence, $right] = self::BINARY[$symbol];

            if ($precedence < $minPrecedence) {
                break;
            }

            $this->pos += $width;

            if ($symbol === 'is' || $symbol === 'is not') {
                $left = $this->parseTest($left, $symbol === 'is not');

                continue;
            }

            $operand = $this->parseExpression($right ? $precedence : $precedence + 1);
            $left    = $this->binary(symbol: $symbol, left: $left, right: $operand);
        }

        if ($minPrecedence === 0) {
            if ($this->isPunct('?')) {
                ++$this->pos;
                $then = $this->parseExpression();
                $this->expectPunct(':');
                $else = $this->parseExpression();

                return "(({$left}) ? ({$then}) : ({$else}))";
            }

            if ($this->isOperator('?:')) {
                ++$this->pos;

                return "(({$left}) ?: ({$this->parseExpression()}))";
            }
        }

        return $left;
    }

    /** @return array{0: string, 1: int}|null */
    private function peekBinary(): ?array
    {
        $token = $this->current();

        if ($token->type === TokenType::Operator && isset(self::BINARY[$token->value])) {
            return [$token->value, 1];
        }

        if ($token->type !== TokenType::Name) {
            return null;
        }

        $word = strtolower($token->value);
        $next = $this->peek(1);
        $pair = $next->type === TokenType::Name ? $word . ' ' . strtolower($next->value) : '';

        if ($pair === 'not in' || $pair === 'is not') {
            return [$pair, 2];
        }

        return in_array($word, ['or', 'and', 'in', 'is'], true) ? [$word, 1] : null;
    }

    private function binary(string $symbol, string $left, string $right): string
    {
        return match ($symbol) {
            'or', '||'  => "({$left} || {$right})",
            'and', '&&' => "({$left} && {$right})",
            '~'         => '(' . self::text($left) . ' . ' . self::text($right) . ')',
            '//'        => "((int) floor(({$left}) / ({$right})))",
            '..'        => "range({$left}, {$right})",
            'in'        => self::IN_HELPER . "({$left}, {$right})",
            'not in'    => '!' . self::IN_HELPER . "({$left}, {$right})",
            default     => "({$left} {$symbol} {$right})",
        };
    }

    /** PHP for the text of an operand. The code of a string literal, the only one that starts with a quote, is that text. */
    private static function text(string $operand): string
    {
        return str_starts_with($operand, "'") ? $operand : ValueText::expression($operand);
    }

    private function parseUnary(): string
    {
        $token = $this->current();

        if (($token->type === TokenType::Name && strtolower($token->value) === 'not')
            || ($token->type === TokenType::Operator && $token->value === '!')
        ) {
            ++$this->pos;

            return '!(' . $this->parseExpression(50) . ')';
        }

        if ($token->type === TokenType::Operator && ($token->value === '-' || $token->value === '+')) {
            ++$this->pos;

            return $token->value . '(' . $this->parseExpression(500) . ')';
        }

        return $this->parsePostfix($this->parsePrimary());
    }

    // ── Primary expressions ──────────────────────────────────────────────

    private function parsePrimary(): string
    {
        $token = $this->current();

        switch ($token->type) {
            case TokenType::Number:
                ++$this->pos;

                return $this->number($token->value);

            case TokenType::String:
                ++$this->pos;

                return var_export($token->value, true);

            case TokenType::Name:
                return $this->parseName();

            case TokenType::Punctuation:
                if ($token->value === '(') {
                    ++$this->pos;
                    $inner = $this->parseExpression();
                    $this->expectPunct(')');

                    return "({$inner})";
                }

                if ($token->value === '[' || $token->value === '{') {
                    return $this->parseArrayLiteral($token->value === '[' ? ']' : '}');
                }

                throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $this->current()->type);

            default:
                throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $this->current()->type);
        }
    }

    /** The literal as PHP reads it. After a leading 0 that is octal, and PHP cannot parse a file that has `08` in it. */
    private function number(string $literal): string
    {
        if ($literal[0] === '0' && ctype_digit($literal) && strpbrk($literal, '89') !== false) {
            throw SyntaxException::numberNotOctal(expression: $this->source, line: $this->line);
        }

        return $literal;
    }

    private function parseName(): string
    {
        $name  = $this->current()->value;
        $lower = strtolower($name);
        ++$this->pos;

        if ($this->isPunct('(')) {
            return $this->functionCall($name, $this->parseArguments());
        }

        if (in_array($lower, ['true', 'false', 'null', 'none'], true)) {
            return $lower === 'none' ? 'null' : $lower;
        }

        $macroCall = $this->macroCall($name);

        if ($macroCall !== null) {
            return $macroCall;
        }

        $code                      = '($__ctx[' . var_export($name, true) . '] ?? null)';
        $this->plainLookups[$code] = $name;

        return $code;
    }

    /** `_self.name(...)` or `alias.name(...)`: the compiled macro call, or null when $name starts none. */
    private function macroCall(string $name): ?string
    {
        if (!($name === '_self' || $this->isAlias($name))
            || !$this->isPunct('.')
            || $this->peek(1)->type !== TokenType::Name
            || !$this->peek(2)->is(TokenType::Punctuation, '(')
        ) {
            return null;
        }

        $macro = $this->peek(1)->value;
        $this->pos += 2;
        $key = $this->resolveMacro($name === '_self' ? $macro : $name . '.' . $macro)
            ?? throw SyntaxException::unknownFunction($name . '.' . $macro, $this->line);

        return '$__macros[' . var_export($key, true) . '](' . $this->callArguments($this->parseArguments()) . ')';
    }

    private function parsePostfix(string $code): string
    {
        $segments = [];
        $calls = [];

        while (true) {
            if ($this->atDottedNumber()) {
                $code     = $this->dottedNumber($this->flushAccess(code: $code, segments: $segments, calls: $calls));
                $segments = [];
                $calls    = [];

                continue;
            }

            if ($this->isPunct('.')) {
                $this->parseMemberAccess($segments, $calls);

                continue;
            }

            if ($this->isPunct('[')) {
                ++$this->pos;
                $segments[] = $this->parseExpression();
                $this->expectPunct(']');

                continue;
            }

            if ($this->isPunct('|')) {
                $code     = $this->parseFilter($this->flushAccess(code: $code, segments: $segments, calls: $calls));
                $segments = [];
                $calls    = [];

                continue;
            }

            return $this->flushAccess(code: $code, segments: $segments, calls: $calls);
        }
    }

    private function parseFilter(string $subject): string
    {
        ++$this->pos;
        $filter = $this->current();

        if ($filter->type !== TokenType::Name) {
            throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $filter->type);
        }

        ++$this->pos;

        return $this->filterCall(name: $filter->value, subject: $subject, arguments: $this->isPunct('(') ? $this->parseArguments() : []);
    }

    /** Whether the members `.0.1` come next, which the lexer reads as the number 0.1. What is called has a name. */
    private function atDottedNumber(): bool
    {
        return $this->isPunct('.')
            && $this->peek(1)->type === TokenType::Number
            && str_contains($this->peek(1)->value, '.')
            && $this->peek(2)->value !== '(';
    }

    /** `.0.1` is the item 1 of the item 0. An array that has the key "0.1" gives that one. */
    private function dottedNumber(string $code): string
    {
        $number     = $this->peek(1)->value;
        $items      = implode(', ', array_map(static fn(string $key): string => var_export($key, true), explode('.', $number)));
        $this->pos += 2;

        return "(\$__access(\$__m = {$code}, [" . var_export($number, true) . "]) ?? \$__access(\$__m, [{$items}]))";
    }

    /**
     * @param list<string>       $segments
     * @param array<int, string> $calls
     */
    private function parseMemberAccess(array &$segments, array &$calls): void
    {
        ++$this->pos;
        $member = $this->current();

        if ($member->type !== TokenType::Name && $member->type !== TokenType::Number) {
            throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $this->current()->type);
        }

        ++$this->pos;

        if ($this->isPunct('(')) {
            $this->methodNames[$member->value] = true;
            $calls[count($segments)]           = $this->arrayArguments($this->parseArguments());
        }

        $segments[] = var_export($member->value, true);
    }

    /**
     * @param list<string>       $segments
     * @param array<int, string> $calls
     */
    private function flushAccess(string $code, array $segments, array $calls): string
    {
        if ($segments === []) {
            return $code;
        }

        $path = '[' . implode(', ', $segments) . ']';

        if ($calls === []) {
            return "\$__access({$code}, {$path})";
        }

        $callMap = [];

        foreach ($calls as $index => $arguments) {
            $callMap[] = "{$index} => {$arguments}";
        }

        return "\$__access({$code}, {$path}, [" . implode(', ', $callMap) . '])';
    }

    /**
     * @param ']'|'}' $close
     */
    private function parseArrayLiteral(string $close): string
    {
        ++$this->pos;
        $isHash = $close === '}' || $this->looksLikeHashEntry();
        $items  = [];

        while (!$this->isPunct($close)) {
            if ($isHash) {
                [$key, $value] = $this->parseHashEntry($close);
                $items[]       = "{$key} => {$value}";
            } else {
                $items[] = $this->parseExpression();
            }

            if (!$this->consumePunct(',')) {
                break;
            }
        }

        $this->expectPunct($close);

        return '[' . implode(', ', $items) . ']';
    }

    private function looksLikeHashEntry(): bool
    {
        $type = $this->current()->type;

        return in_array($type, [TokenType::Name, TokenType::String, TokenType::Number], true)
            && $this->peek(1)->is(TokenType::Punctuation, ':');
    }

    /** @return array{0: string, 1: string} */
    private function parseHashEntry(string $close): array
    {
        $token = $this->current();

        if ($token->type === TokenType::Name
            && ($this->peek(1)->is(TokenType::Punctuation, ',') || $this->peek(1)->is(TokenType::Punctuation, $close))
        ) {
            ++$this->pos;
            $key = var_export($token->value, true);

            return [$key, "(\$__ctx[{$key}] ?? null)"];
        }

        if (in_array($token->type, [TokenType::Name, TokenType::String, TokenType::Number], true)) {
            ++$this->pos;
            $key = var_export($token->value, true);
        } elseif ($this->isPunct('(')) {
            // Through a call: PHP reads a constant key while it compiles the file, and an array
            // there is a fatal error that nothing can catch.
            ++$this->pos;
            $key = '(static fn(mixed $key): mixed => $key)(' . $this->parseExpression() . ')';
            $this->expectPunct(')');
        } else {
            throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $this->current()->type);
        }

        $this->expectPunct(':');

        return [$key, $this->parseExpression()];
    }

    // ── Calls, filters, tests ────────────────────────────────────────────

    /** @return list<array{0: ?string, 1: string}> [named-argument name, compiled value] */
    private function parseArguments(): array
    {
        $this->expectPunct('(');
        $arguments = [];
        $named     = false;

        while (!$this->isPunct(')')) {
            $name = null;

            if ($this->current()->type === TokenType::Name && $this->peek(1)->is(TokenType::Operator, '=')) {
                $name       = $this->current()->value;
                $this->pos += 2;
                $named      = true;
            } elseif ($named) {
                throw SyntaxException::positionalAfterNamed(expression: $this->source, line: $this->line);
            }

            $arguments[] = [$name, $this->parseExpression()];

            if (!$this->consumePunct(',')) {
                break;
            }
        }

        $this->expectPunct(')');

        return $arguments;
    }

    /** @param list<array{0: ?string, 1: string}> $arguments */
    private function callArguments(array $arguments): string
    {
        return implode(', ', array_map(
            static fn(array $arg): string => $arg[0] === null ? $arg[1] : "{$arg[0]}: {$arg[1]}",
            $arguments,
        ));
    }

    /** @param list<array{0: ?string, 1: string}> $arguments */
    private function arrayArguments(array $arguments): string
    {
        return '[' . implode(', ', array_map(
            static fn(array $arg): string => $arg[0] === null ? $arg[1] : var_export($arg[0], true) . " => {$arg[1]}",
            $arguments,
        )) . ']';
    }

    /** @param list<array{0: ?string, 1: string}> $arguments */
    private function functionCall(string $name, array $arguments): string
    {
        $macro = $this->resolveMacro($name);

        if ($macro !== null) {
            return '$__macros[' . var_export($macro, true) . '](' . $this->callArguments($arguments) . ')';
        }

        if ($name === 'parent') {
            throw SyntaxException::parentOutsideBlock(expression: $this->source, line: $this->line);
        }

        if ($this->extensions !== null && !$this->extensions->hasFunction($name)) {
            throw SyntaxException::unknownFunction($name, $this->line);
        }

        $this->functionNames[$name] = true;

        return '$__fns[' . var_export($name, true) . '](' . $this->callArguments($arguments) . ')';
    }

    /** @param list<array{0: ?string, 1: string}> $arguments */
    private function filterCall(string $name, string $subject, array $arguments): string
    {
        if ($this->extensions !== null && !$this->extensions->hasFilter($name)) {
            throw SyntaxException::unknownFilter($name, $this->line);
        }

        $this->filterNames[$name] = true;
        $rest                     = $this->callArguments($arguments);

        return '$__filters[' . var_export($name, true) . "]({$subject}" . ($rest !== '' ? ", {$rest}" : '') . ')';
    }

    private function parseTest(string $subject, bool $negate): string
    {
        $token = $this->current();

        if ($token->type !== TokenType::Name) {
            throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $this->current()->type);
        }

        ++$this->pos;
        [$test, $argument] = $this->testNameAndArgument(strtolower($token->value));

        $code = match ($test) {
            'defined'      => isset($this->plainLookups[$subject])
                ? 'array_key_exists(' . var_export($this->plainLookups[$subject], true) . ', $__ctx)'
                : "({$subject} !== null)",
            'null', 'none' => "({$subject} === null)",
            'empty'        => self::EMPTY_HELPER . "({$subject})",
            'even'         => "(((int) {$subject}) % 2 === 0)",
            'odd'          => "(((int) {$subject}) % 2 !== 0)",
            'iterable'     => "is_iterable({$subject})",
            'string'       => "is_string({$subject})",
            'number'       => self::NUMBER_HELPER . "({$subject})",
            'divisible by' => "(((int) {$subject}) % ((int) {$argument}) === 0)",
            'same as'      => "({$subject} === {$argument})",
            default        => throw SyntaxException::testUnknown(expression: $this->source, line: $this->line),
        };

        return $negate ? "!{$code}" : $code;
    }

    /**
     * Completes the two-word tests (`divisible by`, `same as`) and reads their
     * argument; other tests take none.
     *
     * @return array{0: string, 1: string} test name, compiled argument or ''
     */
    private function testNameAndArgument(string $test): array
    {
        if (($test === 'divisible' || $test === 'same') && $this->current()->type === TokenType::Name) {
            $test .= ' ' . strtolower($this->current()->value);
            ++$this->pos;
        }

        if ($test !== 'divisible by' && $test !== 'same as') {
            return [$test, ''];
        }

        $arguments = $this->parseArguments();

        return [$test, $arguments[0][1] ?? throw SyntaxException::tokenUnexpected(expression: $this->source, line: $this->line, found: $this->current()->type)];
    }

    private function resolveMacro(string $key): ?string
    {
        if (isset($this->ownMacros[$key])) {
            return $this->ownMacros[$key];
        }

        if ($this->namespace !== '' && isset($this->macros[$this->namespace . '.' . $key])) {
            return $this->namespace . '.' . $key;
        }

        return isset($this->macros[$key]) ? $key : null;
    }

    private function isAlias(string $name): bool
    {
        return isset($this->aliases[$name])
            || ($this->namespace !== '' && isset($this->aliases[$this->namespace . '.' . $name]));
    }

    // ── Token helpers ────────────────────────────────────────────────────

    /** @phpstan-impure the cursor moves between calls */
    private function current(): Token
    {
        return $this->tokens[$this->pos] ?? $this->endToken();
    }

    /** @phpstan-impure the cursor moves between calls */
    private function peek(int $distance): Token
    {
        return $this->tokens[$this->pos + $distance] ?? $this->endToken();
    }

    private function endToken(): Token
    {
        return new Token(type: TokenType::End, value: '', line: $this->line, offset: strlen($this->source));
    }

    private function isPunct(string $value): bool
    {
        return $this->current()->is(TokenType::Punctuation, $value);
    }

    private function isOperator(string $value): bool
    {
        return $this->current()->is(TokenType::Operator, $value);
    }

    private function consumePunct(string $value): bool
    {
        if (!$this->isPunct($value)) {
            return false;
        }

        ++$this->pos;

        return true;
    }

    /**
     * @param '('|')'|']'|'}'|':' $value the punctuation the grammar needs here
     */
    private function expectPunct(string $value): void
    {
        if ($this->consumePunct($value)) {
            return;
        }

        $found = $this->current()->type;

        throw match ($value) {
            '(' => SyntaxException::openingParenthesisMissing(expression: $this->source, line: $this->line, found: $found),
            ')' => SyntaxException::closingParenthesisMissing(expression: $this->source, line: $this->line, found: $found),
            ']' => SyntaxException::closingBracketMissing(expression: $this->source, line: $this->line, found: $found),
            '}' => SyntaxException::closingBraceMissing(expression: $this->source, line: $this->line, found: $found),
            ':' => SyntaxException::colonMissing(expression: $this->source, line: $this->line, found: $found),
        };
    }
}
