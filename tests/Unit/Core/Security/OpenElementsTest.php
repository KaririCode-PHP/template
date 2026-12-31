<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Core\Security\OpenElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A closing tag ends an element only when what started in it has ended, and nothing else has. */
#[CoversClass(OpenElements::class)]
#[Group('fail-closed')]
final class OpenElementsTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: bool}> the tags in a `<div>`; whether the `</div>` after them ends it */
    public static function contents(): iterable
    {
        yield 'nothing'                        => ['', true];
        yield 'element of its name'            => ['<div> </div>', true];
        yield 'two of them'                    => ['<div> <div> </div> </div>', true];
        yield 'one without an end'             => ['<div>', false];
        yield 'end of the element itself'      => ['</div>', false];
        yield 'element that starts anew'       => ['</div> <div>', false];
        yield 'element without content'        => ['<div/>', true];
        yield 'one that may have content'      => ['<div?>', true];
        yield 'one that has it'                => ['<div?> </div>', true];
        yield 'one that has it, and an end'    => ['<div?> </div> </div>', false];
        yield 'other element'                  => ['<p>', true];
        yield 'end of another element'         => ['</p> </p>', true];
    }

    #[Test]
    #[DataProvider('contents')]
    public function theEndIsThatOfTheElement(string $tags, bool $isEnd): void
    {
        $elements = self::in('div');
        self::read($elements, $tags);

        self::assertSame($isEnd, $elements->end(''));
    }

    #[Test]
    public function theEndHasToStandWhereTheElementStarted(): void
    {
        foreach ([['', 'comment'], ['script', ''], ['value ', 'value comment']] as [$start, $end]) {
            self::assertFalse(self::in('div', $start)->end($end));
            self::assertTrue(self::in('div', $start)->end($start));
        }
    }

    #[Test]
    public function anInnerElementAlsoClosesWhatItOpensOfTheOnesAroundIt(): void
    {
        foreach (['<div>' => false, '</div>' => false, '</div> <div>' => false, '<div> </div>' => true, '<b>' => true] as $tags => $isEnd) {
            $elements = self::in('div');
            $elements->start(name: 'p', cover: '');
            self::read($elements, $tags);

            self::assertSame($isEnd, $elements->end(''), $tags);
        }
    }

    #[Test]
    public function whatAnInnerElementLeavesOpenOrClosesCountsForTheOneAroundIt(): void
    {
        foreach (['<div>' => false, '</div>' => false, '</div> <div>' => false, '<div> </div>' => true] as $tags => $isEnd) {
            $elements = self::in('div');
            $elements->start(name: 'p', cover: '');
            self::read($elements, $tags);
            $elements->end('');

            self::assertSame($isEnd, $elements->end(''), $tags);
        }
    }

    #[Test]
    public function anInnerElementMayCloseItselfWithoutClosingTheOneAroundIt(): void
    {
        foreach (['</div> <div>' => true, '</div> </div> <div> <div>' => false] as $tags => $isEnd) {
            $elements = self::in('div');
            self::read($elements, '<div>');
            $elements->start(name: 'div', cover: '');
            self::read($elements, $tags);

            self::assertFalse($elements->end(''));
            self::read($elements, '</div>');
            self::assertSame($isEnd, $elements->end(''), $tags);
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: bool, 3: bool}> the tags on each of two ways; whether both are the end when a render takes each way, and when it may take one of them only */
    public static function ways(): iterable
    {
        yield 'the same'                         => ['<div> </div>', '<div> </div>', true, true];
        yield 'both open one'                    => ['<div>', '<div>', false, false];
        yield 'one opens it'                     => ['<div>', '', true, true];
        yield 'one opens two, the other one'     => ['<div> <div>', '<div>', false, false];
        yield 'one closes the element'           => ['</div>', '', false, true];
        yield 'one starts it anew'               => ['</div> <div>', '', false, true];
        yield 'the other one starts it anew'     => ['', '</div> <div>', false, true];
        yield 'both close it'                    => ['</div>', '</div> <div>', false, false];
    }

    #[Test]
    #[DataProvider('ways')]
    public function twoWaysCountTogether(string $one, string $other, bool $isEndOfBoth, bool $isEndOfOne): void
    {
        foreach ([[true, $isEndOfBoth], [false, $isEndOfOne]] as [$areBothTaken, $isEnd]) {
            $elements = self::in('div');
            $second   = clone $elements;
            self::read($elements, $one);
            self::read($second, $other);
            $elements->join($second, $areBothTaken);

            self::assertSame($isEnd, $elements->end(''));
        }
    }

    #[Test]
    public function anElementThatStartsOnTwoWaysMayEndAtThePlaceOfEach(): void
    {
        foreach (['' => true, 'script' => true, 'comment' => false] as $cover => $isEnd) {
            $elements = self::in('div');
            $elements->join(self::in('div', 'script'), areBothTaken: true);

            self::assertSame($isEnd, $elements->end($cover));
        }
    }

    #[Test]
    public function everyEndCountsOnceNobodyCanTell(): void
    {
        $elements = self::in('div');
        $elements->start(name: 'p', cover: '');
        self::read($elements, '<div>');
        $second = clone $elements;
        $second->giveUp();

        foreach ([[$second, $elements], [$elements, $second]] as [$one, $other]) {
            $joined = clone $one;
            $joined->join($other, areBothTaken: true);

            self::assertTrue($joined->end('comment'));
            self::assertTrue($joined->end('comment'));
        }

        self::assertFalse($elements->end(''));
    }

    #[Test]
    public function withoutAnElementThereIsNothingToTell(): void
    {
        $elements = new OpenElements();
        self::read($elements, '</div>');
        $elements->join(new OpenElements(), areBothTaken: true);

        self::assertTrue($elements->end(''));

        $elements->start(name: 'div', cover: '');

        self::assertTrue($elements->end(''));
    }

    private static function in(string $name, string $cover = ''): OpenElements
    {
        $elements = new OpenElements();
        $elements->start(name: $name, cover: $cover);

        return $elements;
    }

    /** @param string $tags with a `?` before the `>` of one whose `/` may be a part of a value */
    private static function read(OpenElements $elements, string $tags): void
    {
        foreach (array_filter(explode(' ', $tags)) as $tag) {
            $elements->read(
                name: trim($tag, '</?>'),
                closing: str_starts_with($tag, '</'),
                empty: str_ends_with($tag, '?>') ? null : str_ends_with($tag, '/>'),
            );
        }
    }
}
