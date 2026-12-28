<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Compiler;

use KaririCode\Template\Core\Compiler\Optimizer\NumericExpression;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(NumericExpression::class)]
final class NumericExpressionTest extends TestCase
{
    /** @return iterable<string, array{string, int|float}> */
    public static function results(): iterable
    {
        yield 'integers give an integer' => ['2 * 3 + 1', 7];
        yield 'an exact division gives an integer' => ['6 / 2', 3];
        yield 'a division with a rest gives a float' => ['7 / 2', 3.5];
        yield 'a whole decimal is a float' => ['1.0', 1.0];
        yield 'a decimal makes the result a float' => ['1.5 + 1.5', 3.0];
        yield 'a remainder is an integer' => ['7.0 % 4', 3];
        yield 'a remainder drops the fractions' => ['7.9 % 4.2', 3];
        yield 'float sum' => ['0.5 + 1', 1.5];
        yield 'float difference' => ['1 - 0.5', 0.5];
        yield 'float product' => ['0.5 * 4', 2.0];
        yield 'float quotient' => ['1 / 0.5', 2.0];
        yield 'float power' => ['4 ** 0.5', 2.0];
        yield 'an integer power' => ['2 ** 3', 8];
        yield 'a negative exponent gives a float' => ['2 ** -1', 0.5];
        yield 'the largest integer' => ['9223372036854775807', PHP_INT_MAX];
        yield 'a literal beyond the integers is a float' => ['9223372036854775808', 9223372036854775808.0];
        yield 'a sum beyond the integers is a float' => ['9223372036854775807 + 1', 9223372036854775808.0];
        yield 'an octal' => ['0777', 511];
    }

    #[Test]
    #[DataProvider('results')]
    public function theResultHasTheTypeOfPhp(string $expression, int|float $result): void
    {
        self::assertSame($result, NumericExpression::evaluate($expression));
    }

    /** @return iterable<string, array{string}> */
    public static function codeInsteadOfNumbers(): iterable
    {
        yield 'a call' => ['phpinfo()'];
        yield 'a statement after a number' => ['1; exit'];
        yield 'a comment' => ['1 /* */ + 1'];
        yield 'a line comment' => ['1 # 2'];
        yield 'a closing tag' => ['1 ?> <b>'];
        yield 'a variable' => ['$x + 1'];
        yield 'a shell command' => ['`id`'];
        yield 'texts joined into a number' => ['(1 . 5) * 2'];
        yield 'a line break at the end' => ["1 + 1\n;"];
        yield 'a remainder by less than one' => ['5 % 0.5'];
        yield 'nothing' => [''];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('codeInsteadOfNumbers')]
    public function textThatIsNotArithmeticHasNoValue(string $expression): void
    {
        self::assertNull(NumericExpression::evaluate($expression));
    }
}
