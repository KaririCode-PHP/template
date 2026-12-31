<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Context;

use KaririCode\Template\Core\Context\ContextSchema;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\TmCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContextSchema::class)]
#[CoversClass(TemplateContext::class)]
final class ContextSchemaTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: list<mixed>, 2: list<mixed>}> type, values it takes, values it refuses */
    public static function types(): iterable
    {
        $closure = static fn(): string => 'x';
        $date    = new \DateTimeImmutable('2026-01-02');

        yield 'string'      => ['string', ['', 'Ana'], [1, null, ['Ana'], $date]];
        yield 'int'         => ['int', [0, -3], ['3', 3.0, null, true]];
        yield 'float'       => ['float', [1.5, 2], ['1.5', null, false]];
        yield 'bool'        => ['bool', [true, false], [0, 'true', null]];
        yield 'array'       => ['array', [[], ['a' => 1]], [new \ArrayObject(), 'a', null]];
        yield 'object'      => ['object', [$date, $closure], [[], 'stdClass', null]];
        yield 'null'        => ['null', [null], [0, '', false, []]];
        yield 'callable'    => ['callable', [$closure, 'strlen'], ['no_such_function', 1, null]];
        yield 'iterable'    => ['iterable', [[1], new \ArrayIterator([1])], ['abc', $date, null]];
        yield 'mixed'       => ['mixed', [null, 1, 'x', $date], []];
        yield 'a class'     => [\DateTimeImmutable::class, [$date], [new \DateTime('2026-01-02'), '2026-01-02', null]];
        yield 'an interface' => [\DateTimeInterface::class, [$date, new \DateTime('2026-01-02')], [new \stdClass(), null]];
        yield 'no such type' => ['No\Such\Type', [], [$date, 'x', null]];
    }

    /**
     * @param list<mixed> $accepted
     * @param list<mixed> $refused
     */
    #[Test]
    #[DataProvider('types')]
    public function aTypeTakesItsOwnValuesOnly(string $type, array $accepted, array $refused): void
    {
        foreach ($accepted as $value) {
            self::assertTrue(ContextSchema::matches($value, $type), $type . ' takes ' . get_debug_type($value));
        }

        foreach ($refused as $value) {
            self::assertFalse(ContextSchema::matches($value, $type), $type . ' takes ' . get_debug_type($value));
        }
    }

    #[Test]
    public function requireNamesTheVariablesThatMustBeThere(): void
    {
        $schema = ContextSchema::require('customer', 'total');

        self::assertSame(['customer', 'total'], $schema->requiredKeys());
        self::assertSame(3, TemplateContext::of(['customer' => 'Ana', 'total' => 3], $schema)->get('total'));

        try {
            TemplateContext::of(['customer' => 'Ana'], $schema);
            self::fail('A context without "total" was accepted.');
        } catch (RenderException $exception) {
            self::assertSame(TmCode::ContextValidationFailed, $exception->errorCode);
            self::assertSame('total', $exception->variable);
        }
    }

    #[Test]
    public function aValueOfAnotherTypeIsReportedWithBothTypes(): void
    {
        try {
            TemplateContext::of(['since' => '2026-01-02'], new ContextSchema(types: ['since' => \DateTimeInterface::class]));
            self::fail('A string was accepted as a date.');
        } catch (RenderException $exception) {
            self::assertSame(TmCode::ContextValidationFailed, $exception->errorCode);
            self::assertSame(['since', \DateTimeInterface::class, 'string'], [$exception->variable, $exception->expectedType, $exception->givenType]);
        }
    }

    #[Test]
    public function aTypedVariableThatIsLeftOutIsNoFailure(): void
    {
        $context = TemplateContext::of([], new ContextSchema(types: ['page' => 'int']));

        self::assertFalse($context->has('page'));
    }

    #[Test]
    public function aGivenValueWinsOverTheDefault(): void
    {
        $schema = new ContextSchema(required: ['page'], defaults: ['page' => 1, 'size' => 20]);

        self::assertSame(['page' => 4, 'size' => 20], TemplateContext::of(['page' => 4], $schema)->variables);
        self::assertSame(['page' => 1, 'size' => 20], $schema->defaults());
    }
}
