<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Security\DefaultSecurityPolicy;
use KaririCode\Template\Enum\RenderMode;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/** What `.name`, `[key]` and `.method()` read from a value of the context (SPEC-001 §4.3). */
final class MemberAccessTest extends EngineTestCase
{
    private static function account(): object
    {
        return new class {
            public string $city = 'Crato';

            public function total(): int
            {
                return 7;
            }

            public function getName(): string
            {
                return 'Ana';
            }

            public function isOpen(): bool
            {
                return true;
            }

            public function hasOrders(): bool
            {
                return true;
            }

            public function add(int $a, int $b = 1): int
            {
                return $a + $b;
            }

            private function token(): string
            {
                return 'secret';
            }
        };
    }

    /** @return iterable<string, array{string, mixed, string}> template, the value `v`, output */
    public static function members(): iterable
    {
        yield 'key of an ArrayAccess' => ['{{ v.sku }}', new \ArrayObject(['sku' => 'A1']), 'A1'];
        yield 'index of an ArrayAccess' => ['{{ v[1] }}', new \ArrayObject(['a', 'b']), 'b'];
        yield 'missing key of an ArrayAccess' => ['{{ v.sku }}', new \ArrayObject(), ''];
        yield 'property' => ['{{ v.city }}', self::account(), 'Crato'];
        yield 'property named in brackets' => ['{{ v["city"] }}', self::account(), 'Crato'];
        yield 'method of the same name' => ['{{ v.total }}', self::account(), '7'];
        yield 'getName' => ['{{ v.name }}', self::account(), 'Ana'];
        yield 'isOpen' => ['{{ v.open }}', self::account(), '1'];
        yield 'hasOrders' => ['{{ v.orders }}', self::account(), '1'];
        yield 'private method' => ['{{ v.token }}', self::account(), ''];
        yield 'nothing of that name' => ['{{ v.nope }}', self::account(), ''];
        yield 'member of a number' => ['{{ v.x }}', 5, ''];
        yield 'member of a text' => ['{{ v.x }}', 'abc', ''];
        yield 'character of a text' => ['{{ v[0] }}', 'abc', ''];
        yield 'member of null' => ['{{ v.x }}', null, ''];
        yield 'members below a missing one' => ['{{ v.a.b.c }}', ['a' => []], ''];
        yield 'object inside an array inside an object' => ['{{ v.list[0].city }}', (object) ['list' => [self::account()]], 'Crato'];
    }

    #[Test]
    #[DataProvider('members')]
    public function aMemberIsReadFromWhateverHoldsIt(string $template, mixed $value, string $output): void
    {
        self::assertSame("[{$output}]", $this->render("[{$template}]", ['v' => $value]));
    }

    /** @return iterable<string, array{mixed, string}> the key `k`, output */
    public static function keys(): iterable
    {
        yield 'integer' => [1, 'one'];
        yield 'digits' => ['1', 'one'];
        yield 'float' => [1.0, 'one'];
        yield 'true' => [true, 'one'];
        yield 'text' => ['b', 'two'];
        yield 'stringable' => [new SafeString('b'), 'two'];
        yield 'missing text' => ['z', ''];
        yield 'null' => [null, ''];
        yield 'list' => [[1], ''];
        yield 'object without a text' => [new \stdClass(), ''];
    }

    #[Test]
    #[DataProvider('keys')]
    public function aKeyInBracketsMayBeAnyValue(mixed $key, string $output): void
    {
        self::assertSame("[{$output}]", $this->render('[{{ m[k] }}]', ['m' => [1 => 'one', 'b' => 'two'], 'k' => $key]));
    }

    /** @return iterable<string, array{string, mixed, string}> template, the value `v`, output */
    public static function calls(): iterable
    {
        yield 'one argument' => ['{{ v.add(2) }}', self::account(), '3'];
        yield 'two arguments' => ['{{ v.add(2, 3) }}', self::account(), '5'];
        yield 'arguments from the context' => ['{{ v.add(v.total, v.total()) }}', self::account(), '14'];
        yield 'method that does not exist' => ['{{ v.nope() }}', self::account(), ''];
        yield 'private method' => ['{{ v.token() }}', self::account(), ''];
        yield 'method of a text' => ['{{ v.strtoupper() }}', 'abc', ''];
        yield 'method of an array' => ['{{ v.count() }}', [1, 2], ''];
        yield 'method of null' => ['{{ v.total() }}', null, ''];
        yield 'member of what a call returns' => ['{{ v.getArrayCopy().sku }}', new \ArrayObject(['sku' => 'A1']), 'A1'];
    }

    #[Test]
    #[DataProvider('calls')]
    public function onlyAPublicMethodOfAnObjectIsCalled(string $template, mixed $value, string $output): void
    {
        self::assertSame("[{$output}]", $this->render("[{$template}]", ['v' => $value]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theSandboxReadsMembersAndCallsOnlyWhatThePolicyNames(): void
    {
        $policy = new DefaultSecurityPolicy(allowedMethods: ['total']);
        $engine = $this->engine(
            ['main' => '[{{ v.city }}|{{ v.total() }}|{{ v.total }}|{{ v.name }}|{{ a.sku }}|{{ a.total() }}|{{ s.total() }}]'],
            options: new EngineOptions(mode: RenderMode::Sandbox, securityPolicy: $policy),
        );

        self::assertSame(
            '[Crato|7|||A1||]',
            $engine->render('main', ['v' => self::account(), 'a' => new \ArrayObject(['sku' => 'A1']), 's' => 'text'])->output,
        );
    }
}
