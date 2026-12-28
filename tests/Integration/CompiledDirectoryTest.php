<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Context\TemplateContext;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Renderer\SandboxRenderer;
use KaririCode\Template\Core\Renderer\StreamRenderer;
use KaririCode\Template\Core\Renderer\SyncRenderer;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Enum\RenderMode;
use KaririCode\Template\Exception\CompiledFileException;
use KaririCode\Template\ValueObject\CompilationResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/** EngineOptions::$compiledDirectory, through every renderer (ADR-013). */
final class CompiledDirectoryTest extends EngineTestCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kc-compiled-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700);
    }

    #[\Override]
    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    /** @return iterable<string, array{RenderMode, bool}> */
    public static function renderers(): iterable
    {
        yield 'render' => [RenderMode::Sync, false];
        yield 'stream' => [RenderMode::Sync, true];
        yield 'render in the sandbox' => [RenderMode::Sandbox, false];
        yield 'stream in the sandbox' => [RenderMode::Sandbox, true];
    }

    #[Test]
    #[DataProvider('renderers')]
    public function theConfiguredDirectoryHoldsTheCompiledTemplate(RenderMode $mode, bool $stream): void
    {
        self::assertSame('Hi Ana', $this->rendered(mode: $mode, stream: $stream));
        self::assertCount(1, glob($this->directory . '/*.php') ?: []);
        self::assertCount(1, glob($this->directory . '/*') ?: []);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('renderers')]
    public function aDirectoryThatOthersCanWriteStopsTheRender(RenderMode $mode, bool $stream): void
    {
        chmod($this->directory, 0o777);
        $level = ob_get_level();

        try {
            $this->rendered(mode: $mode, stream: $stream);
            self::fail('The template rendered.');
        } catch (CompiledFileException $exception) {
            self::assertSame(7061, $exception->getCode());
            self::assertSame($this->directory, $exception->subject);
            self::assertStringNotContainsString($this->directory, $exception->getMessage());
        }

        self::assertSame($level, ob_get_level());
        self::assertSame([], glob($this->directory . '/*'));
    }

    #[Test]
    public function choosingADirectoryLeavesTheOriginalAsItWas(): void
    {
        $extensions = new ExtensionRegistry();
        $components = new ComponentRegistry();
        $compiled   = new CompilationResult(compiledCode: "<?php\necho 'x';", sourceHash: '', format: FormatType::Html);

        foreach ([new SyncRenderer($extensions, $components), new StreamRenderer($extensions, $components), new SandboxRenderer($extensions, $components)] as $renderer) {
            $inDirectory = $renderer->withCompiledDirectory($this->directory);

            self::assertSame('x', $renderer->render($compiled, TemplateContext::of([]))->output);
            self::assertSame([], glob($this->directory . '/*'));
            self::assertSame('x', $inDirectory->render($compiled, TemplateContext::of([]))->output);
            self::assertCount(1, glob($this->directory . '/*') ?: []);

            array_map(unlink(...), glob($this->directory . '/*') ?: []);
        }
    }

    #[Test]
    public function filledIntegrationsKeepTheConfiguredDirectory(): void
    {
        self::assertSame('/var/templates', (new EngineOptions(compiledDirectory: '/var/templates'))->withIntegrations(null, null)->compiledDirectory);
    }

    private function rendered(RenderMode $mode, bool $stream): string
    {
        $engine = $this->engine(['main' => 'Hi {{ name }}'], options: new EngineOptions(mode: $mode, compiledDirectory: $this->directory));

        return $stream ? implode('', iterator_to_array($engine->stream('main', ['name' => 'Ana']))) : $engine->render('main', ['name' => 'Ana'])->output;
    }
}
