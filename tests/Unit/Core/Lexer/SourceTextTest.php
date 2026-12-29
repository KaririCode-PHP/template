<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use KaririCode\Template\Core\Lexer\SourceText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Whatever is cut out of a text, each character that stays keeps the line it had. */
final class SourceTextTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: list<array{int, int}>, 2: string}> text, cuts one after the other, rest */
    public static function cuts(): iterable
    {
        yield 'none'                                 => ["ab\ncd", [], "ab\ncd"];
        yield 'inside a line'                        => ["ab\ncd\nef", [[3, 4]], "ab\nd\nef"];
        yield 'a line break'                         => ["ab\ncd\nef", [[2, 3]], "abcd\nef"];
        yield 'at the start'                         => ["\n\nab\ncd", [[0, 2]], "ab\ncd"];
        yield 'at the end'                           => ["ab\ncd\n\n", [[5, 7]], "ab\ncd"];
        yield 'all'                                  => ["\nab\n", [[0, 4]], ''];
        yield 'the later part first'                 => ["a\nb\nc\nd\ne", [[5, 7], [1, 3]], "a\nc\ne"];
        yield 'the earlier part first'               => ["a\nb\nc\nd\ne", [[1, 3], [3, 5]], "a\nc\ne"];
        yield 'two parts that touch'                 => ["a\nb\nc\nd\ne", [[3, 5], [1, 3]], "a\nd\ne"];
        yield 'a part around an earlier cut'         => ["a\nb\nc\nd\ne", [[4, 5], [2, 6]], "a\n\ne"];
        yield 'inside a line, at an earlier cut'     => ["a\nbcd\ne", [[1, 2], [1, 2]], "acd\ne"];
        yield 'inside a line, before an earlier cut' => ["abc\nd\ne", [[3, 4], [0, 2]], "cd\ne"];
        yield 'nothing, at an earlier cut'           => ["a\nb\nc", [[1, 2], [1, 1]], "ab\nc"];
    }

    /** @param list<array{int, int}> $cuts */
    #[Test]
    #[DataProvider('cuts')]
    public function aCutKeepsTheLineOfEachCharacterThatStays(string $text, array $cuts, string $rest): void
    {
        $source   = new SourceText($text, [0 => 7]);
        $expected = array_map(static fn(int $at): int => 7 + substr_count($text, "\n", 0, $at), range(0, strlen($text)));

        foreach ($cuts as [$start, $end]) {
            $source = $source->without($start, $end);
            array_splice($expected, $start, $end - $start);
        }

        self::assertSame($rest, $source->text);
        self::assertSame($expected, array_map(static fn(int $at): int => $source->lineAt($at), range(0, strlen($rest))));
    }

    #[Test]
    public function aLineIsCountedFromAnOffsetWhoseLineIsKnown(): void
    {
        $source = (new SourceText("a\nb\nc\nd\ne", [0 => 3]))->without(3, 5);

        self::assertSame(4, $source->lineAt(2, from: 0, line: 3));
        self::assertSame(6, $source->lineAt(4, from: 2, line: 4));
        self::assertSame(6, $source->lineAt(4, from: 4, line: 6));
    }

    #[Test]
    public function aCutInsideALineLeavesNothingToRemember(): void
    {
        self::assertSame([0 => 7], (new SourceText("ab\ncd", [0 => 7]))->without(3, 4)->lines);
        self::assertSame([0 => 7, 2 => 8], (new SourceText("ab\ncd", [0 => 7]))->without(2, 3)->lines);
    }

    #[Test]
    public function theTextBeforeACutStaysAsItWas(): void
    {
        $source = new SourceText("a\nb");
        $source->without(1, 2);

        self::assertSame("a\nb", $source->text);
        self::assertSame([1, 1, 2], [$source->lineAt(0), $source->lineAt(1), $source->lineAt(2)]);
    }
}
