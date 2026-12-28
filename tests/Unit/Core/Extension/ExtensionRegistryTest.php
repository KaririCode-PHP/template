<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Extension;

use KaririCode\Template\Contract\Extension;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Exception\ExtensionException;
use KaririCode\Template\Exception\TmCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExtensionRegistry::class)]
final class ExtensionRegistryTest extends TestCase
{
    /** An extension with one filter, one function and one global, each of them named and answered by $name. */
    private static function extension(string $name, string $member): Extension
    {
        return new class ($name, $member) implements Extension {
            /** @var array<string, callable> */
            public array $filters;

            /** @var array<string, callable> */
            public array $functions;

            /** @var array<string, mixed> */
            public array $globals;

            public function __construct(public string $name, string $member)
            {
                $this->filters   = [$member => static fn(): string => $name];
                $this->functions = [$member => static fn(): string => $name];
                $this->globals   = [$member => $name];
            }
        };
    }

    #[Test]
    public function aRegisteredExtensionBringsItsFiltersFunctionsAndGlobals(): void
    {
        $registry = new ExtensionRegistry();
        $registry->register(self::extension('money', 'brl'));

        self::assertTrue($registry->hasFilter('brl'));
        self::assertTrue($registry->hasFunction('brl'));
        self::assertSame('money', $registry->filter('brl')());
        self::assertSame('money', $registry->fn('brl')());
        self::assertSame(['brl' => 'money'], $registry->globals);
    }

    #[Test]
    public function theExtensionRegisteredLastWinsAName(): void
    {
        $registry = new ExtensionRegistry();
        $registry->register(self::extension('first', 'price'));
        $registry->register(self::extension('second', 'price'));

        self::assertSame('second', $registry->filter('price')());
        self::assertSame('second', $registry->fn('price')());
        self::assertSame(['price' => 'second'], $registry->globals);
    }

    #[Test]
    public function anExtensionIsRegisteredOnce(): void
    {
        $registry = new ExtensionRegistry();
        $registry->register(self::extension('money', 'brl'));

        try {
            $registry->register(self::extension('money', 'usd'));
            self::fail('The same extension name was registered twice.');
        } catch (ExtensionException $exception) {
            self::assertSame(TmCode::ExtensionAlreadyRegistered, $exception->errorCode);
            self::assertSame('money', $exception->subject);
            self::assertFalse($registry->hasFilter('usd'));
        }
    }

    #[Test]
    public function singleFiltersAndFunctionsCanBeAdded(): void
    {
        $registry = new ExtensionRegistry();
        $registry->addFilter('shout', static fn(string $value): string => $value . '!');
        $registry->addFunction('answer', static fn(): int => 42);

        self::assertSame('hi!', $registry->filter('shout')('hi'));
        self::assertSame(42, $registry->fn('answer')());
        self::assertFalse($registry->hasFilter('answer'));
        self::assertFalse($registry->hasFunction('shout'));
    }

    #[Test]
    public function aFilterThatIsNotThereFailsWith7041(): void
    {
        try {
            (new ExtensionRegistry())->filter('brl');
            self::fail('Got a filter that was never registered.');
        } catch (ExtensionException $exception) {
            self::assertSame(TmCode::FilterNotFound, $exception->errorCode);
            self::assertSame('brl', $exception->subject);
        }
    }

    #[Test]
    public function aFunctionThatIsNotThereFailsWith7042(): void
    {
        try {
            (new ExtensionRegistry())->fn('route');
            self::fail('Got a function that was never registered.');
        } catch (ExtensionException $exception) {
            self::assertSame(TmCode::FunctionNotFound, $exception->errorCode);
            self::assertSame('route', $exception->subject);
        }
    }
}
