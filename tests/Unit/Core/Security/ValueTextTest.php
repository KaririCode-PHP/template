<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Core\Security\ValueText;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every value has the text that PHP gives it, but for an array, which has none. */
#[CoversClass(ValueText::class)]
final class ValueTextTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: string}> */
    public static function values(): iterable
    {
        yield 'text'          => ["a'b", "a'b"];
        yield 'number'        => [1.5, '1.5'];
        yield 'zero'          => [0, '0'];
        yield 'yes'           => [true, '1'];
        yield 'no'            => [false, ''];
        yield 'nothing'       => [null, ''];
        yield 'safe string'   => [new SafeString('<b>'), '<b>'];
        yield 'empty array'   => [[], ''];
        yield 'array'         => [['a', 'b'], ''];
        yield 'array of keys' => [['a' => 1], ''];
    }

    #[Test]
    #[DataProvider('values')]
    public function onlyAnArrayHasNoText(mixed $value, string $text): void
    {
        self::assertSame($text, eval('return ' . ValueText::expression('$value') . ';'));
    }

    #[Test]
    public function theExpressionIsEvaluatedOnce(): void
    {
        $calls = 0;
        $next  = static function () use (&$calls): string {
            return 'call ' . ++$calls;
        };

        self::assertSame('call 1', eval('return ' . ValueText::expression('$next()') . ';'));
        self::assertSame(1, $calls);
    }

    #[Test]
    #[DataProvider('values')]
    public function aValueInTheScratchVariableIsReadThere(mixed $value, string $text): void
    {
        $__v = $value;

        self::assertSame($text, eval('return ' . ValueText::expression('$__v') . ';'));
    }
}
