<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\ValueObject;

use KaririCode\Template\ValueObject\SourcePosition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourcePosition::class)]
final class SourcePositionTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: int, 2: string, 3: string}> source, offset, line:column, excerpt */
    public static function offsets(): iterable
    {
        $receipt = "Hi {{ name }},\nyour total is {{ total }}.\n";

        yield 'start of the source'         => [$receipt, 0, '1:1', 'Hi {{ name }},'];
        yield 'inside the first line'       => [$receipt, 3, '1:4', 'Hi {{ name }},'];
        yield 'on a line break'             => [$receipt, 14, '1:15', 'Hi {{ name }},'];
        yield 'start of the second line'    => [$receipt, 15, '2:1', 'your total is {{ total }}.'];
        yield 'inside the second line'      => [$receipt, 32, '2:18', 'your total is {{ total }}.'];
        yield 'after the last line break'   => [$receipt, 42, '3:1', ''];
        yield 'past the end of the source'  => [$receipt, 900, '3:1', ''];
        yield 'before the start'            => [$receipt, -5, '1:1', 'Hi {{ name }},'];
        yield 'empty source'                => ['', 0, '1:1', ''];
        yield 'line of 120 characters'      => [str_repeat('a', 120), 119, '1:120', str_repeat('a', 120)];
        yield '120 letters with an accent'  => [str_repeat('é', 120), 238, '1:239', str_repeat('é', 120)];
    }

    #[Test]
    #[DataProvider('offsets')]
    public function anOffsetBecomesALineAColumnAndTheTextOfTheLine(string $source, int $offset, string $place, string $excerpt): void
    {
        $position = SourcePosition::fromOffset($source, $offset, 'emails/receipt');

        self::assertSame("emails/receipt:{$place}", $position->toString());
        self::assertSame($excerpt, $position->excerpt);
    }

    #[Test]
    public function aLongLineIsCutAroundTheColumn(): void
    {
        $before = str_repeat('a', 100);
        $after  = str_repeat('b', 100);

        $inside = SourcePosition::fromOffset("{$before}X{$after}", 100);
        $start  = SourcePosition::fromOffset("X{$before}{$after}", 0);

        self::assertSame(str_repeat('a', 39) . 'X' . str_repeat('b', 40) . '…', $inside->excerpt);
        self::assertSame('X' . str_repeat('a', 79) . '…', $start->excerpt);
    }

    #[Test]
    public function aLongLineOfAccentedLettersIsCutAroundTheSamePlace(): void
    {
        $line = str_repeat('á', 100) . 'X' . str_repeat('ü', 100);

        self::assertSame(str_repeat('á', 39) . 'X' . str_repeat('ü', 40) . '…', SourcePosition::fromOffset("é\n{$line}", 203)->excerpt);
        self::assertSame(str_repeat('á', 44) . '…', SourcePosition::fromOffset(str_repeat('á', 130), 250)->excerpt);
    }

    #[Test]
    public function aPositionWithoutAFileNamesTheTemplateMark(): void
    {
        self::assertSame('<template>:1:2', (string) SourcePosition::fromOffset('ab', 1));
    }

    #[Test]
    public function thePositionReadsAsFileLineAndColumn(): void
    {
        $position = new SourcePosition('layout', 12, 7);

        self::assertSame('layout:12:7', $position->toString());
        self::assertSame('layout:12:7', (string) $position);
        self::assertSame('', $position->excerpt);
    }
}
