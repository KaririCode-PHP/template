<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Loader;

use KaririCode\Template\Core\Loader\FileLoader;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileLoader::class)]
final class FileLoaderTest extends TestCase
{
    private string $theme = '';
    private string $defaults = '';

    protected function setUp(): void
    {
        $root           = sys_get_temp_dir() . '/kc-file-loader-' . bin2hex(random_bytes(4));
        $this->theme    = $root . '/theme';
        $this->defaults = $root . '/defaults';

        mkdir($this->theme . '/emails', 0o700, true);
        mkdir($this->defaults, 0o700, true);
        file_put_contents($this->theme . '/header.html', 'Holiday sale');
        file_put_contents($this->theme . '/emails/welcome.html', 'Hi {{ name }}');
        file_put_contents($this->theme . '/emails/welcome.txt', 'Hi, {{ name }}');
        file_put_contents($this->defaults . '/header.html', 'Acme Store');
        file_put_contents($this->defaults . '/footer.html', 'Thanks');
    }

    protected function tearDown(): void
    {
        $root  = dirname($this->theme);
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($root);
    }

    /** @return list<string> the names a loader lists, sorted: the order of a directory is not defined */
    private static function names(FileLoader $loader): array
    {
        $names = iterator_to_array($loader->names(), false);
        sort($names);

        return $names;
    }

    #[Test]
    public function theFirstPathThatHasTheFileServesIt(): void
    {
        $loader = new FileLoader([$this->theme . '/', $this->defaults]);
        $header = $loader->load(TemplateName::of('header'));

        self::assertSame('Holiday sale', $header->content);
        self::assertSame($this->theme . '/header.html', $header->path);
        self::assertSame('header', $header->name->value);
        self::assertSame('Thanks', $loader->load(TemplateName::of('footer'))->content);
    }

    #[Test]
    public function aFileInALaterPathExists(): void
    {
        $loader = new FileLoader([$this->theme, $this->defaults . '/']);

        self::assertTrue($loader->exists(TemplateName::of('footer')));
        self::assertFalse($loader->exists(TemplateName::of('sidebar')));
    }

    #[Test]
    public function aFileThatNoPathHasFailsWith7001(): void
    {
        foreach (['load', 'cacheKey'] as $method) {
            try {
                (new FileLoader([$this->theme, $this->defaults]))->{$method}(TemplateName::of('emails/goodbye'));
                self::fail("{$method}() found a file that is not there.");
            } catch (TemplateNotFoundException $exception) {
                self::assertSame(TmCode::TemplateNotFound, $exception->errorCode, $method);
                self::assertSame('emails/goodbye', $exception->subject, $method);
            }
        }
    }

    #[Test]
    public function theExtensionAndTheFormatAreThoseOfTheLoader(): void
    {
        $loader  = new FileLoader([$this->theme], '.txt', FormatType::Text);
        $welcome = $loader->load(TemplateName::of('emails/welcome'));

        self::assertSame('Hi, {{ name }}', $welcome->content);
        self::assertSame(FormatType::Text, $welcome->format);
        self::assertFalse($loader->exists(TemplateName::of('header')));
    }

    #[Test]
    public function theCacheKeyFollowsTheContentOfTheFile(): void
    {
        $loader = new FileLoader([$this->theme]);
        $name   = TemplateName::of('header');
        $before = $loader->cacheKey($name);

        self::assertSame(TemplateSource::fromString('header', 'Holiday sale')->cacheKey, $before);

        file_put_contents($this->theme . '/header.html', 'Back to school');

        self::assertSame(TemplateSource::fromString('header', 'Back to school')->cacheKey, $loader->cacheKey($name));
        self::assertNotSame($before, $loader->cacheKey($name));
    }

    #[Test]
    public function namesAreTheFilesWithTheExtensionInEveryDirectory(): void
    {
        self::assertSame(['emails/welcome', 'header'], self::names(new FileLoader([$this->theme])));
        self::assertSame(['emails/welcome'], self::names(new FileLoader([$this->theme . '/'], '.txt')));
    }

    #[Test]
    public function aPathThatIsNoDirectoryListsNoName(): void
    {
        $loader = new FileLoader([$this->theme . '/missing', $this->theme . '/header.html', $this->defaults]);

        self::assertSame(['footer', 'header'], self::names($loader));
    }

    #[Test]
    public function aLinkToAFileThatIsGoneIsNoTemplate(): void
    {
        symlink($this->defaults . '/removed.html', $this->defaults . '/link.html');

        $loader = new FileLoader([$this->defaults]);

        self::assertSame(['footer', 'header'], self::names($loader));
        self::assertFalse($loader->exists(TemplateName::of('link')));
    }
}
