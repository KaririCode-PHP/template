<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Contract\Component;
use KaririCode\Template\Core\Component\ComponentDefinition;
use KaririCode\Template\Core\Console\CompileCommand;
use KaririCode\Template\Core\Context\ContextSchema;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Loader\ChainLoader;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\CacheStrategy;
use KaririCode\Template\Enum\RenderMode;
use KaririCode\Template\Event\TemplateRenderStarted;
use KaririCode\Template\Exception\ComponentException;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\SecurityException;
use KaririCode\Template\ValueObject\TemplateName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;

/** A name made of digits is a name like any other, although PHP makes an integer of it when it is an array key. */
final class NumericNamesTest extends EngineTestCase
{
    /** @return iterable<string, array{0: string, 1: array<int|string, mixed>}> template, props */
    public static function props(): iterable
    {
        yield 'without a value' => ['<x-tag 1/>', ['1' => true]];
        yield 'text'            => ['<x-tag 1="b" c="d"/>', ['1' => 'b', 'c' => 'd']];
        yield 'expression'      => ['<x-tag :1="v" 2="b"/>', ['1' => 'x', '2' => 'b']];
    }

    /** @param array<int|string, mixed> $expected */
    #[Test]
    #[DataProvider('props')]
    public function aComponentGetsAPropWhoseNameIsANumber(string $template, array $expected): void
    {
        $engine = $this->engine(['page' => $template]);
        $engine->addComponent($this->component([]));

        self::assertSame(json_encode($expected), $engine->render('page', ['v' => 'x'])->output);
    }

    #[Test]
    public function aPropWhoseNameIsANumberIsValidated(): void
    {
        $engine = $this->engine(['none' => '<x-tag/>', 'other' => '<x-tag 1="b"/>']);
        $engine->addComponent($this->component(['1' => ['type' => 'int', 'required' => true]]));

        foreach (['none' => null, 'other' => 'string'] as $page => $given) {
            try {
                $engine->render($page);
                self::fail("{$page} was rendered");
            } catch (ComponentException $refusal) {
                self::assertSame(7051, $refusal->getCode());
                self::assertSame('1', $refusal->prop);
                self::assertSame($given, $refusal->givenType);
            }
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: bool}> template, the other one, whether partials are inlined */
    public static function templatesThatUseAnother(): iterable
    {
        yield 'inlined include' => ['{% include "404" %}', '%s', true];
        yield 'include'         => ['{% include "404" %}', '%s', false];
        yield 'parent'          => ['{% extends "404" %}', '%s', true];
        yield 'import'          => ['{% from "404" import m %}{{ m() }}', '{%% macro m() %%}%s{%% endmacro %%}', true];
    }

    #[Test]
    #[DataProvider('templatesThatUseAnother')]
    public function theSmartCacheFollowsATemplateWhoseNameIsANumber(string $template, string $other, bool $optimize): void
    {
        $loader = new ArrayLoader(['page' => $template, '404' => sprintf($other, 'a')]);
        $engine = new TemplateEngine($loader, new EngineOptions(cache: CacheStrategy::Smart, optimize: $optimize));

        self::assertSame(['404'], $engine->compiler->compile($loader->load(TemplateName::of('page')))->dependencies);
        self::assertSame('a', $engine->render('page')->output);
        self::assertTrue($engine->render('page')->fromCache);

        $loader->set('404', sprintf($other, 'b'));

        self::assertSame('b', $engine->render('page')->output);
    }

    #[Test]
    public function theTemplateCheckReadsATemplateWhoseNameIsANumber(): void
    {
        $lines  = [];
        $loader = new ChainLoader([new ArrayLoader(['404' => 'a', 'page' => 'b']), new ArrayLoader(['404' => 'c'])]);
        $engine = new TemplateEngine($loader);
        $check  = new CompileCommand($engine->compiler, $loader, static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        self::assertSame(['404', 'page'], $loader->names());
        self::assertSame(0, $check->run([]));
        self::assertContains('Compiled: 2  Errors: 0', $lines);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theSandboxRefusesAMethodWhoseNameIsANumber(): void
    {
        $engine = $this->engine(['page' => '{{ a.1() }}'], options: new EngineOptions(mode: RenderMode::Sandbox));

        try {
            $engine->render('page', ['a' => new \ArrayObject()]);
            self::fail('The method was called');
        } catch (SecurityException $refusal) {
            self::assertSame(7034, $refusal->getCode());
            self::assertSame('1', $refusal->subject);
        }
    }

    #[Test]
    public function aContextKeepsAndChecksAVariableWhoseNameIsANumber(): void
    {
        $schema  = new ContextSchema(types: ['404' => 'int'], defaults: ['500' => 'b']);
        $context = TemplateContext::of(['404' => 1], $schema)->with('a', 2)->merge(['7' => 3]);

        self::assertSame([1, 'b', 2, 3], [$context->get('404'), $context->get('500'), $context->get('a'), $context->get('7')]);

        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7021);

        $context->with('404', 'text');
    }

    #[Test]
    public function anEventNamesAVariableWhoseNameIsANumber(): void
    {
        $dispatcher = new class implements EventDispatcherInterface {
            /** @var list<string> */
            public array $names = [];

            public function dispatch(object $event): object
            {
                $this->names = $event instanceof TemplateRenderStarted ? $event->contextKeys : $this->names;

                return $event;
            }
        };

        $this->engine(['page' => 'a'], options: new EngineOptions(events: $dispatcher))->render('page', ['404' => 1, 'b' => 2]);

        self::assertSame(['404', 'b'], $dispatcher->names);
    }

    /** @param array<array{type?: string, required?: bool, default?: mixed}> $props */
    private function component(array $props): Component
    {
        return new class (new ComponentDefinition('tag', $props)) implements Component {
            public function __construct(public readonly ComponentDefinition $definition) {}

            public function render(TemplateContext $context, array $props, array $slots): string
            {
                return (string) json_encode($props);
            }
        };
    }
}
