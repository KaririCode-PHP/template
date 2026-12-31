<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Context;

use KaririCode\Template\Attribute\TemplateVar;
use KaririCode\Template\Core\Context\ContextSchema;
use KaririCode\Template\Core\Context\DpoContextAdapter;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DpoContextAdapter::class)]
final class DpoContextAdapterTest extends TestCase
{
    #[Test]
    public function withoutAPrefixThePropertiesAreVariables(): void
    {
        $page = new class {
            public string $title = 'Orders';
            public int $number = 2;
            protected string $internal = 'x';
        };

        $context = DpoContextAdapter::merge($page, TemplateContext::of(['title' => 'Home', 'user' => 'Ana']));

        self::assertSame(['title' => 'Orders', 'user' => 'Ana', 'number' => 2], $context->variables);
    }

    #[Test]
    public function aPropertyThatWasNeverSetIsLeftOut(): void
    {
        $order = new class {
            public string $status = 'open';
            public string $trackingCode;
        };

        self::assertSame(['status' => 'open'], DpoContextAdapter::merge($order, TemplateContext::empty())->variables);
    }

    #[Test]
    public function aComputedPropertyIsExported(): void
    {
        $user = new class {
            public string $first = 'Ana';
            public string $fullName {
                get => $this->first . ' Souza';
            }
        };

        self::assertSame(['first' => 'Ana', 'fullName' => 'Ana Souza'], DpoContextAdapter::merge($user, TemplateContext::empty())->variables);
    }

    #[Test]
    public function countableTraversablesPreserveKeysAndExportAnnotatedItems(): void
    {
        $item = new class {
            #[TemplateVar(alias: 'label')]
            public string $name = 'Ana';
            public string $internal = 'not exported';
        };
        $list = new \ArrayObject([2 => $item, 'second' => new \ArrayIterator([5 => 'Rui'])]);
        $view = new class ($list, $item) {
            public function __construct(public \ArrayObject $list, public object $item) {}

            public array $plain = [];
        };
        $view->plain = [$item];

        $context = DpoContextAdapter::merge($view, TemplateContext::empty());

        self::assertSame([2 => ['label' => 'Ana'], 'second' => [5 => 'Rui']], $context->variables['list']);
        self::assertSame([$item], $context->variables['plain']);
    }

    #[Test]
    public function aListThatContainsItselfIsExportedAsNullAtTheCycle(): void
    {
        $list = new \ArrayObject();
        $list[] = $list;
        $view = new class ($list) {
            public function __construct(public \ArrayObject $list) {}
        };

        self::assertSame(['list' => [null]], DpoContextAdapter::merge($view, TemplateContext::empty())->variables);
    }

    #[Test]
    public function datesAndTextObjectsStayObjects(): void
    {
        $date  = new \DateTimeImmutable('2026-01-02');
        $text  = new SafeString('<b>x</b>');
        $order = new class ($date, $text) {
            public function __construct(public \DateTimeImmutable $date, public SafeString $note) {}
        };

        self::assertSame(['date' => $date, 'note' => $text], DpoContextAdapter::merge($order, TemplateContext::empty())->variables);
    }

    #[Test]
    public function anObjectInsideItselfIsNull(): void
    {
        $manager = new class ('Ana') {
            public ?object $assistant = null;
            public ?object $deputy = null;

            public function __construct(public string $name, public ?object $manager = null) {}
        };
        $manager->assistant = new $manager('Rui', $manager);
        $manager->deputy    = $manager;

        self::assertSame([
            'assistant' => ['assistant' => null, 'deputy' => null, 'name' => 'Rui', 'manager' => null],
            'deputy'    => null,
            'name'      => 'Ana',
            'manager'   => null,
        ], DpoContextAdapter::merge($manager, TemplateContext::empty())->variables);
    }

    #[Test]
    public function anObjectReachedTwiceIsExportedTwice(): void
    {
        $address = new class {
            public string $city = 'Recife';
        };
        $order = new class ($address, $address) {
            public function __construct(public object $billing, public object $delivery) {}
        };

        self::assertSame(
            ['billing' => ['city' => 'Recife'], 'delivery' => ['city' => 'Recife']],
            DpoContextAdapter::merge($order, TemplateContext::empty())->variables,
        );
    }

    #[Test]
    public function onlyTextIsMarkedAsRaw(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return '<i>x</i>';
            }
        };
        $post = new class ($stringable) {
            #[TemplateVar(raw: true)]
            public int $views = 3;

            #[TemplateVar]
            public string $title = '<b>';

            public function __construct(
                #[TemplateVar(raw: true)]
                public \Stringable $body,
            ) {}
        };

        $variables = DpoContextAdapter::merge($post, TemplateContext::empty())->variables;

        self::assertSame(3, $variables['views']);
        self::assertSame('<b>', $variables['title']);
        self::assertInstanceOf(SafeString::class, $variables['body']);
        self::assertSame('<i>x</i>', $variables['body']->value);
    }

    #[Test]
    public function theExportedValuesAreCheckedByTheSchemaOfTheContext(): void
    {
        $page = new class {
            public string $number = 'two';
        };

        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7021);

        DpoContextAdapter::merge($page, TemplateContext::of([], new ContextSchema(types: ['number' => 'int'])));
    }
}
