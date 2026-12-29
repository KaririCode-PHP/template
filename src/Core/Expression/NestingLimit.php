<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Expression;

use KaririCode\Template\Core\Lexer\Token;
use KaririCode\Template\Core\Lexer\TokenType;
use KaririCode\Template\Exception\SyntaxException;

/**
 * How deep a template may nest: LEVELS for the expressions, and LEVELS again
 * for the blocks, elements and components around them.
 *
 * PHP compiles nested code with recursion of its own, and ends the process
 * when the stack runs out. The limit is far below that depth, and check()
 * measures an expression in one loop, before anything recurses over it.
 *
 * Each operator, bracket and filter is one level above what it applies to.
 * Operators in one chain are nested too: `a + b + c` is `((a + b) + c)`. A
 * comma inside brackets starts again. Access to members is flat, but for a
 * pair of numbers such as `.0.1`, which is read in two ways.
 *
 * Preconditions: the tokens come from ExpressionLexer.
 *
 * Thread-safety: check() shares nothing between calls.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     NestingLimit::check(tokens: $lexer->tokenize($expression, $line), expression: $expression, line: $line);
 *
 * ARFA 1.3 P1: Immutable State Transformation — tokens in, a refusal or nothing out.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): refused before the first recursion.
 *
 * @see https://owasp.org/www-community/attacks/Denial_of_Service
 *
 * @internal
 */
final class NestingLimit
{
    public const int LEVELS = 256;

    private const array WORDS = ['not', 'and', 'or', 'in', 'is'];

    /** Operators so far in the part being read: an expression, or one item between brackets. */
    private int $operators = 0;

    /** Levels of the deepest bracket so far in that part. */
    private int $brackets = 0;

    /** Levels of the deepest part before it, between the same brackets. */
    private int $parts = 0;

    /** @var list<array{int, int, int}> the three numbers above for each bracket still open */
    private array $open = [];

    private function __construct() {}

    /**
     * @param list<Token> $tokens
     *
     * @throws SyntaxException when the expression nests deeper than LEVELS (TM_7014)
     */
    public static function check(array $tokens, string $expression, int $line): void
    {
        if ((new self())->levels($tokens) > self::LEVELS) {
            throw SyntaxException::expressionTooDeep(expression: $expression, line: $line);
        }
    }

    /** @param list<Token> $tokens */
    private function levels(array $tokens): int
    {
        $previous = '';

        foreach ($tokens as $token) {
            $value = $token->type === TokenType::Name ? strtolower($token->value) : $token->value;

            if ($token->type === TokenType::Punctuation) {
                $this->punctuation($value);
            } elseif (self::isOperator(type: $token->type, value: $value, previous: $previous)) {
                ++$this->operators;
            }

            $previous = $value;
        }

        while ($this->open !== []) {
            $this->close();
        }

        return $this->deepest();
    }

    private function punctuation(string $value): void
    {
        match ($value) {
            '(', '[', '{' => $this->open(),
            ')', ']', '}' => $this->close(),
            '|', '?'      => ++$this->operators,
            ','           => $this->nextPart(),
            default       => null,
        };
    }

    /** `is not` and `not in` are one operator each. The members `.0.1` count as one: the lexer reads the number 0.1. */
    private static function isOperator(TokenType $type, string $value, string $previous): bool
    {
        return match ($type) {
            TokenType::Operator => $value !== '=' && $value !== '=>',
            TokenType::Name     => in_array($value, self::WORDS, true) && !in_array("{$previous} {$value}", ['is not', 'not in'], true),
            TokenType::Number   => $previous === '.' && str_contains($value, '.'),
            default             => false,
        };
    }

    private function open(): void
    {
        $this->open[]    = [$this->operators, $this->brackets, $this->parts];
        $this->operators = 0;
        $this->brackets  = 0;
        $this->parts     = 0;
    }

    private function close(): void
    {
        $levels = 1 + $this->deepest();
        $outer  = array_pop($this->open);

        // A bracket that closes nothing is an error of the grammar, which the compiler reports.
        if ($outer !== null) {
            [$this->operators, $this->brackets, $this->parts] = $outer;
            $this->brackets                                   = max($this->brackets, $levels);
        }
    }

    /** Outside brackets a comma separates the arguments of `|filter: a, b`, and the chain of filters goes on after them. */
    private function nextPart(): void
    {
        if ($this->open !== []) {
            $this->parts     = $this->deepest();
            $this->operators = 0;
            $this->brackets  = 0;
        }
    }

    private function deepest(): int
    {
        return max($this->parts, $this->operators + $this->brackets);
    }
}
