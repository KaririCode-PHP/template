<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Console\CompileCommand;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Loader\FileLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CompileCommand::class)]
final class ConsoleCommandsTest extends TestCase
{
    private string $dir = '';

    /** @var list<string> */
    private array $lines = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/kc-cli-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/layout.json', '{"page": {% block body %}null{% endblock %}}');
        file_put_contents($this->dir . '/page.json', '{% extends "layout" %}{% block body %}{{ title }}{% endblock %}');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    private function command(): CompileCommand
    {
        $engine = new TemplateEngine(new FileLoader([$this->dir], '.json', FormatType::Json));

        return new CompileCommand($engine->compiler, $engine->loader, function (string $line, bool $isError): void {
            $this->lines[] = ($isError ? 'ERR ' : '') . $line;
        });
    }

    #[Test]
    public function compileSucceedsUsingEachTemplatesOwnFormat(): void
    {
        self::assertSame(0, $this->command()->run(['--verbose' => true]));
        self::assertContains('Compiled: 2  Errors: 0', $this->lines);
    }

    #[Test]
    public function compileFailsTheBuildWithCodedErrors(): void
    {
        file_put_contents($this->dir . '/broken.json', '{{ title|nosuchfilter }}');

        self::assertSame(1, $this->command()->run());
        self::assertNotEmpty(array_filter($this->lines, static fn(string $l): bool => str_starts_with($l, 'ERR') && str_contains($l, 'TM_7017')));
    }

    #[Test]
    public function anUnsupportedFormatOptionFailsWithoutEchoingIt(): void
    {
        self::assertSame(1, $this->command()->run(['--format' => 'yaml<script>']));
        self::assertNotEmpty(array_filter($this->lines, static fn(string $l): bool => str_contains($l, 'unsupported --format')));
        self::assertEmpty(array_filter($this->lines, static fn(string $l): bool => str_contains($l, 'yaml')));
    }
}
