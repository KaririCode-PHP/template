<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Component;

use KaririCode\Template\Core\Component\ComponentDefinition;
use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Component\TemplateBackedComponent;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Exception\ComponentException;
use KaririCode\Template\Exception\TmCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ComponentRegistry::class)]
#[CoversClass(ComponentDefinition::class)]
#[CoversClass(TemplateBackedComponent::class)]
final class ComponentRegistryTest extends TestCase
{
    /** A component that prints what it receives: context, props and slots. */
    private static function echoing(ComponentDefinition $definition): TemplateBackedComponent
    {
        return new TemplateBackedComponent(
            $definition,
            static fn(TemplateContext $context, array $props, array $slots): string
                => (string) json_encode([$context->variables, $props, $slots]),
        );
    }

    private static function alert(): ComponentDefinition
    {
        return new ComponentDefinition('alert', [
            'message' => ['type' => 'string', 'required' => true],
            'level'   => ['type' => 'string', 'default' => 'info'],
            'icon'    => ['type' => 'string'],
            'data'    => [],
        ]);
    }

    #[Test]
    public function aNamedDefinitionTakesAnyProp(): void
    {
        $badge = ComponentDefinition::named('badge');

        self::assertSame('badge', $badge->name);
        self::assertSame(['default'], $badge->slotNames);
        self::assertSame(['label' => 3], $badge->resolveProps(['label' => 3]));
    }

    #[Test]
    public function aComponentRendersWithTheContextThePropsAndTheSlots(): void
    {
        $registry = new ComponentRegistry();
        $registry->register(self::echoing(ComponentDefinition::named('badge')));

        self::assertTrue($registry->has('badge'));
        self::assertFalse($registry->has('alert'));
        self::assertSame(1, $registry->count);

        $expected = '[{"user":"Ana"},{"label":"new"},{"default":"<b>x<\/b>"}]';

        self::assertSame($expected, $registry->render('badge', ['user' => 'Ana'], ['label' => 'new'], ['default' => '<b>x</b>']));
        self::assertSame($expected, $registry->render('badge', TemplateContext::of(['user' => 'Ana']), ['label' => 'new'], ['default' => '<b>x</b>']));
    }

    #[Test]
    public function propsThatAreLeftOutGetTheirDefault(): void
    {
        self::assertSame(
            ['message' => 'Saved', 'level' => 'info', 'icon' => null, 'data' => null],
            self::alert()->resolveProps(['message' => 'Saved']),
        );
        self::assertSame(
            ['message' => 'Saved', 'level' => 'high', 'data' => [1], 'extra' => true, 'icon' => null],
            self::alert()->resolveProps(['message' => 'Saved', 'level' => 'high', 'data' => [1], 'extra' => true]),
        );
    }

    #[Test]
    public function aRequiredPropThatIsLeftOutFailsWith7051(): void
    {
        $registry = new ComponentRegistry();
        $registry->register(self::echoing(self::alert()));

        try {
            $registry->render('alert', [], ['level' => 'high'], []);
            self::fail('The component rendered without its required prop.');
        } catch (ComponentException $exception) {
            self::assertSame(TmCode::InvalidComponentProps, $exception->errorCode);
            self::assertSame(['alert', 'message'], [$exception->subject, $exception->prop]);
        }
    }

    #[Test]
    public function aPropOfAnotherTypeFailsWith7051(): void
    {
        $registry = new ComponentRegistry();
        $registry->register(self::echoing(self::alert()));

        try {
            $registry->render('alert', [], ['message' => 'Saved', 'level' => 3], []);
            self::fail('The component rendered with a number as its level.');
        } catch (ComponentException $exception) {
            self::assertSame(TmCode::InvalidComponentProps, $exception->errorCode);
            self::assertSame(['level', 'string', 'int'], [$exception->prop, $exception->expectedType, $exception->givenType]);
        }
    }

    #[Test]
    public function aNameIsRegisteredOnce(): void
    {
        $registry = new ComponentRegistry();
        $registry->register(self::echoing(ComponentDefinition::named('badge')));

        try {
            $registry->register(self::echoing(self::alert()));
            $registry->register(self::echoing(ComponentDefinition::named('badge')));
            self::fail('The same component name was registered twice.');
        } catch (ComponentException $exception) {
            self::assertSame(TmCode::ComponentAlreadyRegistered, $exception->errorCode);
            self::assertSame('badge', $exception->subject);
            self::assertSame(2, $registry->count);
        }
    }

    #[Test]
    public function aComponentThatIsNotThereFailsWith7050(): void
    {
        try {
            (new ComponentRegistry())->render('badge', [], [], []);
            self::fail('Rendered a component that was never registered.');
        } catch (ComponentException $exception) {
            self::assertSame(TmCode::ComponentNotFound, $exception->errorCode);
            self::assertSame('badge', $exception->subject);
        }
    }
}
