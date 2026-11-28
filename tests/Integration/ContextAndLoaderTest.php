<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Attribute\TemplateVar;
use KaririCode\Template\Context\ContextSchema;
use KaririCode\Template\Context\DpoContextAdapter;
use KaririCode\Template\Context\TemplateContext;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Exception\InvalidTemplateNameException;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\Loader\FileLoader;
use KaririCode\Template\ValueObject\SafeString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(TemplateContext::class)]
#[CoversClass(DpoContextAdapter::class)]
#[CoversClass(FileLoader::class)]
final class ContextAndLoaderTest extends EngineTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kc-template-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/emails', 0o777, true);
        file_put_contents($this->dir . '/layout.html', '<body>{% block content %}{% endblock %}</body>');
        file_put_contents($this->dir . '/emails/welcome.html', '{% extends "layout" %}{% block content %}Hi {{ name }}{% include "emails/footer" %}{% endblock %}');
        file_put_contents($this->dir . '/emails/footer.html', '<footer>KaririCode</footer>');
    }

    protected function tearDown(): void
    {
        foreach (['emails/welcome.html', 'emails/footer.html', 'layout.html'] as $file) {
            @unlink($this->dir . '/' . $file);
        }

        @rmdir($this->dir . '/emails');
        @rmdir($this->dir);
    }

    // ── File loader ───────────────────────────────────────────────────

    #[Test]
    public function fileLoaderResolvesNestedLogicalNames(): void
    {
        $engine = new TemplateEngine(new FileLoader([$this->dir]));

        self::assertSame('<body>Hi Ana<footer>KaririCode</footer></body>', $engine->render('emails/welcome', ['name' => 'Ana'])->output);
        self::assertTrue($engine->exists('emails/footer'));
        self::assertFalse($engine->exists('emails/nope'));
    }

    #[Test]
    public function fileLoaderRejectsTraversal(): void
    {
        $this->expectException(InvalidTemplateNameException::class);

        (new TemplateEngine(new FileLoader([$this->dir . '/emails'])))->render('../layout');
    }

    #[Test]
    public function missingFilesRaise7001(): void
    {
        $this->expectException(TemplateNotFoundException::class);
        $this->expectExceptionCode(7001);

        (new TemplateEngine(new FileLoader([$this->dir])))->render('nope');
    }

    // ── Context ───────────────────────────────────────────────────────

    #[Test]
    public function schemaDefaultsAreApplied(): void
    {
        $schema  = new ContextSchema(required: ['name'], types: ['name' => 'string', 'page' => 'int'], defaults: ['page' => 1]);
        $context = TemplateContext::of(['name' => 'Ana'], $schema);

        self::assertSame(1, $context->get('page'));
    }

    #[Test]
    public function missingRequiredVariableFailsWith7021(): void
    {
        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7021);

        TemplateContext::of([], new ContextSchema(required: ['name']));
    }

    #[Test]
    public function typeMismatchFailsWith7021(): void
    {
        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7021);

        TemplateContext::of(['page' => 'one'], new ContextSchema(types: ['page' => 'int']));
    }

    #[Test]
    public function derivedContextsAreRevalidated(): void
    {
        $context = TemplateContext::of(['page' => 1], new ContextSchema(required: ['page'], types: ['page' => 'int']));

        self::assertSame(2, $context->with('page', 2)->get('page'));

        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7021);

        $context->with('page', 'two');
    }

    #[Test]
    public function dposMergeWithNestingAliasesAndRawFlag(): void
    {
        $address = new class {
            public string $city = 'Crato';
        };
        $user = new class ($address) {
            #[TemplateVar(alias: 'fullName')]
            public string $name = 'Ana';

            #[TemplateVar(raw: true)]
            public string $bio = '<em>dev</em>';

            #[TemplateVar]
            public object $address;

            public string $password = 'hidden';

            public function __construct(object $address)
            {
                $this->address = $address;
            }
        };

        $context = DpoContextAdapter::merge($user, TemplateContext::of([]), 'user');
        $vars    = $context->get('user');

        self::assertSame('Ana', $vars['fullName']);
        self::assertInstanceOf(SafeString::class, $vars['bio']);
        self::assertSame(['city' => 'Crato'], $vars['address']);
        self::assertArrayNotHasKey('password', $vars);

        self::assertSame(
            'Ana <em>dev</em> Crato',
            $this->render('{{ user.fullName }} {{ user.bio }} {{ user.address.city }}', $context->variables),
        );
    }
}
