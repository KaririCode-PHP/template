<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Core\Security\JsonLiteral;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every value has a JSON literal: a part that JSON has no form for is null, as JSON.stringify() writes it. */
#[CoversClass(JsonLiteral::class)]
final class JsonLiteralTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: string}> */
    public static function values(): iterable
    {
        $closed = fopen('php://memory', 'r');
        self::assertIsResource($closed);
        fclose($closed);

        yield 'text'                    => ["a\"b", '"a\"b"'];
        yield 'zero'                    => [0, '0'];
        yield 'text object'             => [new SafeString('<b>'), '"<b>"'];
        yield 'not a number'            => [NAN, 'null'];
        yield 'infinity'                => [-INF, 'null'];
        yield 'resource'                => [STDERR, 'null'];
        yield 'closed resource'         => [$closed, 'null'];
        yield 'enum without values'     => [EscapeStrategy::Html, 'null'];
        yield 'inside a list'           => [[1, NAN, 'a'], '[1,null,"a"]'];
        yield 'inside a map'            => [['a' => INF, 'b' => ['c' => NAN, 'd' => []]], '{"a":null,"b":{"c":null,"d":[]}}'];
        yield 'broken UTF-8 beside it'  => [["\xE9", NAN], "[\"\u{FFFD}\",null]"];
        yield 'inside an object'        => [(object) ['price' => NAN, 'date' => new \DateTimeImmutable('2026-01-02', new \DateTimeZone('UTC'))], '{"price":null,"date":{"date":"2026-01-02 00:00:00.000000","timezone_type":3,"timezone":"UTC"}}'];
        yield 'numbers as names'        => [(object) ['0' => NAN, '1' => 2], '{"0":null,"1":2}'];
        yield 'object without anything' => [[NAN, new \stdClass()], '[null,{}]'];
        yield 'array object'            => [new \ArrayObject(['a' => NAN, 'b' => 2]), '{"a":null,"b":2}'];
    }

    #[Test]
    #[DataProvider('values')]
    public function everyValueHasALiteral(mixed $value, string $literal): void
    {
        self::assertSame($literal, JsonLiteral::of($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    #[Test]
    public function anObjectThatChoosesItsJsonKeepsItsChoice(): void
    {
        $order = new class implements \JsonSerializable {
            public string $secret = 's';

            /** @return array<string, float> */
            public function jsonSerialize(): array
            {
                return ['total' => NAN];
            }
        };

        self::assertSame('{"order":{"total":null}}', JsonLiteral::of(['order' => $order], 0));
    }

    #[Test]
    public function anObjectMetTwiceIsWrittenTwice(): void
    {
        $address = (object) ['distance' => INF, 'city' => 'Recife'];

        self::assertSame(
            '[{"distance":null,"city":"Recife"},{"distance":null,"city":"Recife"}]',
            JsonLiteral::of([$address, $address], 0),
        );
    }

    /** @return iterable<string, array{0: mixed}> */
    public static function valuesWithoutAnEnd(): iterable
    {
        $parent           = new \stdClass();
        $parent->children = [(object) ['parent' => $parent]];

        yield 'object inside itself' => [$parent];

        $rated           = (object) ['rating' => NAN];
        $rated->children = [(object) ['rating' => NAN, 'parent' => $rated]];

        yield 'object inside itself, after another part without a form' => [$rated];

        $people = array_map(static fn(int $id): object => (object) ['id' => $id, 'rating' => NAN], range(1, 40));

        foreach ($people as $person) {
            $person->friends = $people;
        }

        yield 'objects that all know each other' => [$people];

        $list   = [1];
        $list[] = &$list;

        yield 'list inside itself' => [$list];

        $rates   = [NAN];
        $rates[] = &$rates;
        $rates[] = &$rates;

        yield 'list twice inside itself, after another part without a form' => [$rates];

        yield 'object that gives itself, with another part without a form' => [new class implements \JsonSerializable {
            public float $rating = NAN;

            public function jsonSerialize(): self
            {
                return $this;
            }
        }];

        $deep = 'a';

        for ($level = 0; $level < 600; ++$level) {
            $deep = [$deep];
        }

        yield 'more levels than JSON allows' => [$deep];
    }

    #[Test]
    #[DataProvider('valuesWithoutAnEnd')]
    public function aValueThatContainsItselfOrIsTooDeepIsNull(mixed $value): void
    {
        self::assertSame('null', JsonLiteral::of($value, 0));
    }
}
