<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\Optimizer;

/**
 * Calculates an expression made of numbers only, with the value and the type
 * that PHP gives it: `2 * 3 + 1` is the integer 7 and `7 / 2` the float 3.5.
 *
 * The grammar is integers (decimal and octal), decimals, `+ - * / % **`,
 * signs and parentheses, with the precedence and the association of PHP. The
 * whole expression is checked against it before anything is calculated, and
 * PHP's own operators do the arithmetic, so overflow, rounding and the choice
 * between integer and float are those of PHP.
 *
 * Preconditions: none: text outside the grammar has no value and gives null,
 * and so does text longer than 4,096 bytes, which bounds the recursion.
 *
 * Thread-safety: evaluate() shares nothing between calls.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $value = NumericExpression::evaluate('2 ** 3 / 16'); // 0.5
 *
 * ARFA 1.3 P1: Immutable State Transformation — text in, a number out.
 *
 * Spec V4.3.3 §23 (Injection): no text is run as code.
 *
 * @see https://www.php.net/manual/en/language.operators.precedence.php
 *
 * @internal
 */
final class NumericExpression
{
    private const int MAX_LENGTH = 4096;

    private const string NUMBER = '\d++\.\d*+|\.\d++|0[0-7]*+|[1-9]\d*+';

    /** Signs, a number or a group, then any number of operators with their right side. `++` and `--` are other operators in PHP. */
    private const string GRAMMAR = '~\A(?<sum>(?<value>[ \t\r\n]*+(?:(?:\+(?!\+)|-(?!-))[ \t\r\n]*+)*+(?:' . self::NUMBER
        . '|\((?&sum)\))[ \t\r\n]*+)(?:(?:\*\*|[*/%]|\+(?!\+)|-(?!-))(?&value))*+)\z~';

    private const string TOKENS = '~' . self::NUMBER . '|\*\*|[-+*/%()]~';

    private const array PRECEDENCE = ['+' => 1, '-' => 1, '*' => 2, '/' => 2, '%' => 2, '**' => 3];

    private int $position = 0;

    /** @param list<string> $tokens */
    private function __construct(private readonly array $tokens) {}

    /** The value, or null when the text is outside the grammar, is too long, or PHP has no result for it, as for a division by zero. */
    public static function evaluate(string $expression): int|float|null
    {
        if (strlen($expression) > self::MAX_LENGTH || preg_match(self::GRAMMAR, $expression) !== 1) {
            return null;
        }

        preg_match_all(self::TOKENS, $expression, $tokens);

        try {
            return (new self($tokens[0]))->operation(1);
        } catch (\ArithmeticError) {
            return null;
        }
    }

    /** A value and every operator after it that binds at least as tightly as $minimum. */
    private function operation(int $minimum): int|float
    {
        $left = $this->value();

        while (true) {
            $operator   = $this->tokens[$this->position] ?? '';
            $precedence = self::PRECEDENCE[$operator] ?? 0;

            if ($precedence < $minimum) {
                return $left;
            }

            ++$this->position;
            // `**` associates to the right, the others to the left.
            $left = self::apply(operator: $operator, left: $left, right: $this->operation($operator === '**' ? $precedence : $precedence + 1));
        }
    }

    private function value(): int|float
    {
        $token = $this->tokens[$this->position++] ?? '';

        return match ($token) {
            // A sign takes the power after it: -2 ** 2 is -4.
            '-'     => -$this->operation(self::PRECEDENCE['**']),
            '+'     => $this->operation(self::PRECEDENCE['**']),
            '('     => $this->group(),
            default => self::number($token),
        };
    }

    private function group(): int|float
    {
        $value = $this->operation(1);
        ++$this->position;

        return $value;
    }

    private static function number(string $literal): int|float
    {
        return match (true) {
            preg_match('/\A0[0-7]+\z/', $literal) === 1 => octdec($literal),
            (string) (int) $literal === $literal        => (int) $literal,
            default                                     => (float) $literal,
        };
    }

    /** One integer beside a float is converted to a float first, as PHP does; the remainder converts both to integers. */
    private static function apply(string $operator, int|float $left, int|float $right): int|float
    {
        return match (true) {
            $operator === '%'                  => (int) $left % (int) $right,
            is_int($left) && is_int($right)    => self::integers(operator: $operator, left: $left, right: $right),
            default                            => self::floats(operator: $operator, left: (float) $left, right: (float) $right),
        };
    }

    private static function integers(string $operator, int $left, int $right): int|float
    {
        return match ($operator) {
            '+'     => $left + $right,
            '-'     => $left - $right,
            '*'     => $left * $right,
            '/'     => $left / $right,
            default => $left ** $right,
        };
    }

    private static function floats(string $operator, float $left, float $right): float
    {
        return match ($operator) {
            '+'     => $left + $right,
            '-'     => $left - $right,
            '*'     => $left * $right,
            '/'     => $left / $right,
            default => $left ** $right,
        };
    }
}
