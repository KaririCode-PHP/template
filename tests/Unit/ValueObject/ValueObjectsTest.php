<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\ValueObject;

use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\InvalidTemplateNameException;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\RenderResult;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TemplateName::class)]
#[CoversClass(TemplateSource::class)]
#[CoversClass(RenderResult::class)]
final class ValueObjectsTest extends TestCase
{
    /** @return iterable<string, array{0: string}> */
    public static function invalidNames(): iterable
    {
        yield 'empty'        => [''];
        yield 'traversal'    => ['../etc/passwd'];
        yield 'inner parent' => ['a/../b'];
        yield 'dot segment'  => ['a/./b'];
        yield 'absolute'     => ['/etc/passwd'];
        yield 'double slash' => ['a//b'];
        yield 'nul byte'     => ["a\0b"];
        yield 'space'        => ['a b'];
        yield 'windows up'   => ['..\\secret'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidNames')]
    public function templateNamesRejectTraversal(string $name): void
    {
        $this->expectException(InvalidTemplateNameException::class);
        $this->expectExceptionCode(7002);

        TemplateName::of($name);
    }

    #[Test]
    public function templateNameNormalisesSeparators(): void
    {
        $name = TemplateName::of('emails\\welcome.v2');

        self::assertSame('emails/welcome.v2', $name->value);
        self::assertSame('emails', $name->namespace());
        self::assertSame('emails/welcome.v2', (string) $name);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function namespaces(): iterable
    {
        yield 'no directory'      => ['welcome', ''];
        yield 'one directory'     => ['emails/welcome', 'emails'];
        yield 'nested directory'  => ['shop/emails/welcome', 'shop/emails'];
        yield 'spaces around it'  => [' emails/welcome ', 'emails'];
    }

    #[Test]
    #[DataProvider('namespaces')]
    public function theNamespaceOfATemplateIsItsDirectory(string $name, string $namespace): void
    {
        self::assertSame($namespace, TemplateName::of($name)->namespace());
    }

    #[Test]
    public function aSuffixMakesAnotherName(): void
    {
        $name = TemplateName::of('emails/welcome');

        self::assertSame('emails/welcome.text', $name->withSuffix('.text')->value);
        self::assertSame('emails/welcome', $name->value);
    }

    /** @return iterable<string, array{0: string}> */
    public static function invalidSuffixes(): iterable
    {
        yield 'parent directory' => ['/../../secret'];
        yield 'empty segment'    => ['//text'];
        yield 'open directory'   => ['/'];
        yield 'nul byte'         => ["\0.text"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidSuffixes')]
    public function aSuffixIsCheckedLikeAName(string $suffix): void
    {
        $this->expectException(InvalidTemplateNameException::class);
        $this->expectExceptionCode(7002);

        TemplateName::of('emails/welcome')->withSuffix($suffix);
    }

    #[Test]
    public function cacheKeyIsAHashOfTheContentAndTheFormat(): void
    {
        $a = TemplateSource::fromString('a', 'same');
        $b = TemplateSource::fromString('b', 'same');

        self::assertSame($a->cacheKey, $b->cacheKey);
        self::assertSame(hash('xxh128', "html\0same"), $a->cacheKey);
        self::assertNotSame($a->cacheKey, TemplateSource::fromString('a', 'other')->cacheKey);
        self::assertNotSame($a->cacheKey, TemplateSource::fromString('a', 'same', FormatType::Text)->cacheKey);
    }

    #[Test]
    public function hookedPropertiesAreReadOnly(): void
    {
        $source = TemplateSource::fromString('a', 'x');

        $this->expectException(\Error::class);

        /** @phpstan-ignore-next-line intentional write to a get-only hook */
        $source->cacheKey = 'forged';
    }

    #[Test]
    public function storedPropertiesAreReadOnly(): void
    {
        $source = TemplateSource::fromString('a', 'x');

        $this->expectException(\Error::class);

        /** @phpstan-ignore-next-line intentional write to a readonly property */
        $source->content = 'changed';
    }

    #[Test]
    public function fileSourcesKeepTheirLogicalName(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($file, 'content');

        try {
            self::assertSame('emails/welcome', TemplateSource::fromFile($file, FormatType::Html, 'emails/welcome')->name->value);
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function aFileWithoutALogicalNameIsNamedAfterItself(): void
    {
        $dir = sys_get_temp_dir() . '/kc-source-' . bin2hex(random_bytes(4));
        mkdir($dir, 0o700);
        file_put_contents($dir . '/welcome.html', 'Hi {{ name }}');

        try {
            $source = TemplateSource::fromFile($dir . '/welcome.html');

            self::assertSame('welcome', $source->name->value);
            self::assertSame('Hi {{ name }}', $source->content);
            self::assertSame($dir . '/welcome.html', $source->path);
            self::assertSame(FormatType::Html, $source->format);
        } finally {
            unlink($dir . '/welcome.html');
            rmdir($dir);
        }
    }

    /** @return iterable<string, array{0: string, 1: ?string, 2: string}> path, logical name, name in the exception */
    public static function unreadableFiles(): iterable
    {
        $missing = sys_get_temp_dir() . '/kc-no-such-directory/welcome.html';

        yield 'missing, no name'      => [$missing, null, 'welcome'];
        yield 'missing, logical name' => [$missing, 'emails/welcome', 'emails/welcome'];
        yield 'a directory'           => [sys_get_temp_dir(), 'emails/welcome', 'emails/welcome'];
    }

    #[Test]
    #[DataProvider('unreadableFiles')]
    public function aFileThatCannotBeReadFailsWith7001(string $path, ?string $name, string $subject): void
    {
        try {
            TemplateSource::fromFile($path, FormatType::Html, $name);
            self::fail("Read {$path}.");
        } catch (TemplateNotFoundException $exception) {
            self::assertSame(TmCode::TemplateNotFound, $exception->errorCode);
            self::assertSame($subject, $exception->subject);
        }
    }

    /** @return iterable<string, array{0: FormatType, 1: string}> */
    public static function mimeTypes(): iterable
    {
        yield 'html'     => [FormatType::Html, 'text/html'];
        yield 'email'    => [FormatType::Email, 'text/html'];
        yield 'json'     => [FormatType::Json, 'application/json'];
        yield 'text'     => [FormatType::Text, 'text/plain'];
        yield 'markdown' => [FormatType::Markdown, 'text/markdown'];
        yield 'rss'      => [FormatType::Rss, 'application/rss+xml'];
        yield 'atom'     => [FormatType::Atom, 'application/atom+xml'];
    }

    #[Test]
    #[DataProvider('mimeTypes')]
    public function everyFormatHasItsMimeType(FormatType $format, string $mimeType): void
    {
        self::assertSame($mimeType, RenderResult::create('x', $format, microtime(true))->mimeType);
    }

    #[Test]
    public function aResultCanBeMarkedAsRenderedFromTheCache(): void
    {
        $fresh  = RenderResult::create('x', FormatType::Text, microtime(true));
        $cached = $fresh->withFromCache(true);

        self::assertFalse($fresh->fromCache);
        self::assertTrue($cached->fromCache);
        self::assertSame(
            [$fresh->output, $fresh->format, $fresh->renderTimeMs, $fresh->peakMemoryBytes],
            [$cached->output, $cached->format, $cached->renderTimeMs, $cached->peakMemoryBytes],
        );
    }

    #[Test]
    public function renderResultExposesMimeTypeAndString(): void
    {
        $result = RenderResult::create('{"a":1}', FormatType::Json, microtime(true));

        self::assertSame('application/json', $result->mimeType);
        self::assertSame('{"a":1}', (string) $result);
        self::assertGreaterThanOrEqual(0.0, $result->renderTimeMs);
    }
}
