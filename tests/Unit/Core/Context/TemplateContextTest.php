<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Context;

use KaririCode\Template\Core\Context\ContextSchema;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\TmCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TemplateContext::class)]
final class TemplateContextTest extends TestCase
{
    #[Test]
    public function anEmptyContextHasNoVariable(): void
    {
        $context = TemplateContext::empty();

        self::assertSame([], $context->variables);
        self::assertFalse($context->has('name'));
        self::assertNull($context->get('name'));
        self::assertSame('guest', $context->get('name', 'guest'));
    }

    #[Test]
    public function aVariableThatIsNullIsThereButReadsAsTheDefault(): void
    {
        $context = TemplateContext::of(['name' => null]);

        self::assertTrue($context->has('name'));
        self::assertSame('guest', $context->get('name', 'guest'));
    }

    #[Test]
    public function aDerivedContextLeavesTheFirstOneAsItWas(): void
    {
        $first = TemplateContext::of(['name' => 'Ana', 'page' => 1]);

        self::assertSame(['name' => 'Ana', 'page' => 2], $first->with('page', 2)->variables);
        self::assertSame(['name' => 'Eva', 'page' => 1, 'size' => 20], $first->merge(['name' => 'Eva', 'size' => 20])->variables);
        self::assertSame(['page' => 1], $first->without('name')->variables);
        self::assertSame(['name' => 'Ana', 'page' => 1], $first->variables);
    }

    #[Test]
    public function severalVariablesAreTakenOutAtOnce(): void
    {
        $context = TemplateContext::of(['name' => 'Ana', 'page' => 1, 'size' => 20]);

        self::assertSame(['page' => 1], $context->without('name', 'size', 'missing')->variables);
        self::assertSame($context->variables, $context->without()->variables);
    }

    #[Test]
    public function aRequiredVariableCannotBeTakenOut(): void
    {
        $context = TemplateContext::of(['name' => 'Ana', 'page' => 1], ContextSchema::require('name'));

        self::assertSame(['name' => 'Ana'], $context->without('page')->variables);

        try {
            $context->without('name');
            self::fail('The required variable was taken out.');
        } catch (RenderException $exception) {
            self::assertSame(TmCode::ContextValidationFailed, $exception->errorCode);
            self::assertSame('name', $exception->variable);
        }
    }

    #[Test]
    public function mergedVariablesAreCheckedAgain(): void
    {
        $context = TemplateContext::of(['page' => 1], new ContextSchema(types: ['page' => 'int', 'size' => 'int']));

        self::assertSame(20, $context->merge(['size' => 20])->get('size'));

        try {
            $context->merge(['size' => 'large']);
            self::fail('A string was accepted as a size.');
        } catch (RenderException $exception) {
            self::assertSame(TmCode::ContextValidationFailed, $exception->errorCode);
            self::assertSame(['size', 'int', 'string'], [$exception->variable, $exception->expectedType, $exception->givenType]);
        }
    }
}
