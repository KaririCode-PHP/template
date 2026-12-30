<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Lexer;

use KaririCode\Template\Core\Lexer\ElementTags;
use KaririCode\Template\Core\Lexer\TagOutline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElementTags::class)]
#[Group('fail-closed')]
final class ElementTagsTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: ?string, 2: int, 3: string}> source, and the kind, the offset and the text of the first tag of a `<div>` in it */
    public static function tags(): iterable
    {
        yield 'none'                             => ['a<p>b</p>', null, PHP_INT_MAX, ''];
        yield 'opening tag'                      => ['a<div id="b">', 'nestedOpen', 1, '<div'];
        yield 'opening tag alone'                => ['<div>', 'nestedOpen', 0, '<div'];
        yield 'one that closes itself'           => ['<div/>', 'nestedOpen', 0, '<div'];
        yield 'upper case'                       => ['<DIV>', 'nestedOpen', 0, '<DIV'];
        yield 'over lines'                       => ["<div\n>", 'nestedOpen', 0, '<div'];
        yield 'longer name'                      => ['<divs></divs><div-a></div:b><div>', 'nestedOpen', 28, '<div'];
        yield 'shorter name'                     => ['<di></di>', null, PHP_INT_MAX, ''];
        yield 'closing tag'                      => ['a</div>b', 'nestedClose', 1, '</div>'];
        yield 'closing tag in upper case'        => ['</DIV>', 'nestedClose', 0, '</DIV>'];
        yield 'closing tag with a space'         => ["</div\t>", 'nestedClose', 0, "</div\t>"];
        yield 'closing tag with an attribute'    => ['</div class="a">', 'nestedClose', 0, '</div class="x">'];
        yield 'closing tag with a slash'         => ['</div/>', 'nestedClose', 0, '</div/>'];
        yield 'closing tag that another cuts'    => ['</div <p></div>', 'nestedClose', 9, '</div>'];
        yield 'comment in the closing tag'       => ['</div{# a #}>', 'nestedClose', 0, '</div xxxxxx>'];
        yield 'syntax behind the name'           => ['<div{% if a %} id="b"{% endif %}>', 'nestedOpen', 0, '<div'];
        yield 'syntax in the name'               => ['<d{# a #}iv>', 'unclear', 0, "<d\0\0\0\0\0\0\0iv\0"];
        yield 'syntax in the closing name'       => ['</d{# a #}iv>', 'unclear', 0, ''];
        yield 'syntax before the name'           => ['<{# a #}div>', 'unclear', 0, ''];
        yield 'name that may go on'              => ['<div{% if a %}s{% endif %}>', 'unclear', 0, ''];
        yield 'other name that goes on'          => ['<p{# a #}re><div>', 'nestedOpen', 12, '<div'];
        yield 'text element that may go on'      => ['<script{% if a %}s{% endif %}>', 'unclear', 0, ''];
        yield 'text element in two parts'        => ['<scr{# a #}ipt>', 'unclear', 0, ''];
        yield 'tag in a comment'                 => ['<!-- <div> --><div>', 'nestedOpen', 14, '<div'];
    }

    #[Test]
    #[DataProvider('tags')]
    public function theNextTagOfAnElementHasAKind(string $source, ?string $kind, int $offset, string $text): void
    {
        $tag = ElementTags::after(offset: 0, element: 'div', markup: TagOutline::of($source));

        self::assertSame([$kind, $offset], [$tag[0], $tag[1]]);

        if ($kind !== 'unclear') {
            self::assertSame($text, $tag[2]);
        }
    }

    #[Test]
    public function theSearchStartsAtTheOffset(): void
    {
        self::assertSame(['nestedClose', 6, '</div>'], ElementTags::after(offset: 1, element: 'div', markup: '<div>a</div>'));
        self::assertSame([null, PHP_INT_MAX, ''], ElementTags::after(offset: 7, element: 'div', markup: '<div>a</div>'));
    }

    #[Test]
    public function aNameIsNoPattern(): void
    {
        self::assertSame(['nestedClose', 6, '</a.b>'], ElementTags::after(offset: 0, element: 'a.b', markup: '</acb></a.b>'));
    }
}
