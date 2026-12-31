<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Enum\FormatType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** An array has no text: where a template needs one, it is empty and PHP reports no warning. */
final class ArraysAsTextTest extends EngineTestCase
{
    /** @return iterable<string, array{0: FormatType, 1: string, 2: string}> format, template, output */
    public static function placesOfAText(): iterable
    {
        yield 'text'                 => [FormatType::Html, '[{{ list }}]', '[]'];
        yield 'comment'              => [FormatType::Html, '<!--{{ list }}-->', '<!---->'];
        yield 'attribute'            => [FormatType::Html, '<p title="{{ list }}">', '<p title="">'];
        yield 'unquoted attribute'   => [FormatType::Html, '<p title=a{{ list }}>', '<p title=a>'];
        yield 'link'                 => [FormatType::Html, '<a href="{{ list }}">', '<a href="">'];
        yield 'unquoted link'        => [FormatType::Html, '<a href={{ list }}>', '<a href=>'];
        yield 'rest of a link'       => [FormatType::Html, '<a href="/?q={{ list }}">', '<a href="/?q=">'];
        yield 'style'                => [FormatType::Html, '<p style="color:{{ list }}">', '<p style="color:">'];
        yield 'srcdoc'               => [FormatType::Html, '<iframe srcdoc="{{ list }}">', '<iframe srcdoc="">'];
        yield 'raw output'           => [FormatType::Html, '[{!! list !!}]', '[]'];
        yield 'e-mail'               => [FormatType::Email, '[{{ list }}]', '[]'];
        yield 'plain text'           => [FormatType::Text, '[{{ list }}{!! list !!}]', '[]'];
        yield 'markdown'             => [FormatType::Markdown, '[{{ list }}]', '[]'];
        yield 'feed'                 => [FormatType::Rss, '<title>{{ list }}{!! list !!}</title>', '<title></title>'];
        yield 'raw output in JSON'   => [FormatType::Json, '[{!! list !!}]', '[]'];
        yield 'result of a filter'   => [FormatType::Html, '[{{ missing|reverse }}]', '[]'];
        yield 'before a join'        => [FormatType::Html, '{{ list ~ "a" ~ "b" }}', 'ab'];
        yield 'after a join'         => [FormatType::Html, '{{ "a" ~ list ~ 1 }}', 'a1'];
        yield 'join of arrays'       => [FormatType::Html, '[{{ list ~ list }}]', '[]'];
        yield 'left of in'           => [FormatType::Html, '{{ list in "Array" ? "yes" : "no" }}', 'no'];
        yield 'left of not in'       => [FormatType::Html, '{{ list not in "Array" ? "yes" : "no" }}', 'yes'];
        yield 'class of a directive' => [FormatType::Html, '<p t:class="[\'a\', list, \'b\']">x</p>', '<p class="a b">x</p>'];
    }

    #[Test]
    #[DataProvider('placesOfAText')]
    public function anArrayIsEmptyWhereATextIsNeeded(FormatType $format, string $template, string $output): void
    {
        self::assertSame($output, $this->render($template, ['list' => ['secret']], format: $format));
    }

    #[Test]
    public function anArrayIsPrintedByTheFiltersThatWriteIt(): void
    {
        self::assertSame('a-b ["a","b"]', $this->render('{{ list|join("-") }} {!! list|json !!}', ['list' => ['a', 'b']]));
    }
}
