<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** A generator or another iterator gives a template all of its items, also where an array could not hold them. */
final class IteratorsTest extends EngineTestCase
{
    /** @return iterable<string, array{0: string, 1: string}> template, output for items that share the key 0 */
    public static function placesThatReadItems(): iterable
    {
        yield 'loop'            => ['{% for item in items %}{{ item }}{% endfor %}', 'abc'];
        yield 'loop with keys'  => ['{% for key, item in items %}{{ key }}{{ item }}{% endfor %}', '0a0b1c'];
        yield 'loop variables'  => ['{% for item in items %}{{ loop.index }}/{{ loop.length }}{{ loop.last ? "." : " " }}{% endfor %}', '1/3 2/3 3/3.'];
        yield 'loop else'       => ['{% for item in items %}{{ item }}{% else %}none{% endfor %}', 'abc'];
        yield 't:foreach'       => ['<i t:foreach="items as item">{{ item }}</i>', '<i>a</i><i>b</i><i>c</i>'];
        yield 'join'            => ['{{ items|join("-") }}', 'a-b-c'];
        yield 'join after sort' => ['{{ items|rsort|join }}', 'cba'];
        yield 'first'           => ['{{ items|first }}', 'a'];
        yield 'last'            => ['{{ items|last }}', 'c'];
        yield 'keys'            => ['{{ items|keys|join }}', '012'];
        yield 'in'              => ['{{ "a" in items ? "yes" : "no" }}', 'yes'];
        yield 'max'             => ['{{ max(items) }}', 'c'];
    }

    #[Test]
    #[DataProvider('placesThatReadItems')]
    public function itemsThatShareAKeyAreAllRead(string $template, string $output): void
    {
        $items = (static function (): \Generator {
            yield from ['a'];
            yield from ['b', 'c'];
        })();

        self::assertSame($output, $this->render($template, ['items' => $items]));
    }

    #[Test]
    public function aKeyThatNoArrayCanHoldStaysWithItsItemInALoop(): void
    {
        $totals = static function (): \Generator {
            yield (object) ['name' => 'Ana'] => 3;
            yield [1, 2] => 4;
            yield 1.5 => 5;
        };

        self::assertSame('Ana3 2:4 1.55 ', $this->render(
            '{% for key, total in totals %}{{ key.name ?? key.1 ?? key }}{{ key.1 is defined ? ":" : "" }}{{ total }} {% endfor %}',
            ['totals' => $totals()],
        ));
        self::assertSame('3,4,5', $this->render('{{ totals|join(",") }}', ['totals' => $totals()]));
    }

    #[Test]
    public function aFilterKeepsTheKeysThatAnArrayCanHold(): void
    {
        $prices = static function (): \Generator {
            yield 'tea' => 2;
            yield 'milk' => 1;
            yield 7 => 3;
        };

        self::assertSame('tea,milk,7', $this->render('{{ prices|keys|join(",") }}', ['prices' => $prices()]));
        self::assertSame('7=3;milk=1;tea=2;', $this->render('{% for k, v in prices|reverse %}{{ k }}={{ v }};{% endfor %}', ['prices' => $prices()]));
    }

    #[Test]
    public function anIteratorWithoutItemsIsAnEmptyLoop(): void
    {
        self::assertSame('none', $this->render('{% for item in items %}{{ item }}{% else %}none{% endfor %}', ['items' => new \EmptyIterator()]));
        self::assertSame('[][]', $this->render('[{{ items|first }}][{{ items|last }}]', ['items' => new \EmptyIterator()]));
    }

    /** @return iterable<string, array{0: string, 1: string}> template, output */
    public static function readingsBeforeALoop(): iterable
    {
        yield 'first item' => ['{{ items|first }}:{% for item in items %}{{ item }}{% endfor %}', '1:123'];
        yield 'length'     => ['{{ items|length }}:{% for item in items %}{{ item }}{% endfor %}', '0:123'];
        yield 'test'       => ['{{ items is empty ? "none" : "some" }}:{% for item in items %}{{ item }}{% endfor %}', 'some:123'];
    }

    /** A generator can be read once, so what comes before the loop must not use it up: its length stays unknown, 0. */
    #[Test]
    #[DataProvider('readingsBeforeALoop')]
    public function aLoopStillGetsEveryItemOfAGenerator(string $template, string $output): void
    {
        self::assertSame($output, $this->render($template, ['items' => (static fn(): \Generator => yield from [1, 2, 3])()]));
    }

    #[Test]
    public function theFirstItemOfAnEndlessGeneratorIsRead(): void
    {
        $numbers = (static function (): \Generator {
            for ($number = 5;; ++$number) {
                yield $number;
            }
        })();

        self::assertSame('5', $this->render('{{ numbers|first }}', ['numbers' => $numbers]));
    }

    /** @return iterable<string, array{0: iterable<array-key, string>}> */
    public static function collectionsThatStartWithTea(): iterable
    {
        $items = ['x' => 'tea', 'y' => 'milk'];
        $used  = new \ArrayIterator($items);
        $used->next();

        yield 'array'                          => [$items];
        yield 'collection'                     => [new \ArrayObject($items)];
        yield 'collection around a collection' => [new class (new \ArrayObject($items)) implements \IteratorAggregate {
            /** @param \ArrayObject<string, string> $items */
            public function __construct(private readonly \ArrayObject $items) {}

            public function getIterator(): \Traversable
            {
                return $this->items;
            }
        }];
        yield 'iterator that is past its first item' => [$used];
        yield 'collection that fails after it'       => [new class implements \IteratorAggregate {
            public function getIterator(): \Traversable
            {
                yield 'tea';
                throw new \LogicException('Nobody asked for a second item');
            }
        }];
    }

    /** @param iterable<array-key, string> $items */
    #[Test]
    #[DataProvider('collectionsThatStartWithTea')]
    public function theFirstItemOfACollectionIsTheOneThatALoopStartsWith(iterable $items): void
    {
        self::assertSame('tea', $this->render('{{ items|first }}', ['items' => $items]));
    }
}
