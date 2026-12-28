<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\ValueObject;

use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\InvalidTemplateNameException;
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
    public function renderResultExposesMimeTypeAndString(): void
    {
        $result = RenderResult::create('{"a":1}', FormatType::Json, microtime(true));

        self::assertSame('application/json', $result->mimeType);
        self::assertSame('{"a":1}', (string) $result);
        self::assertGreaterThanOrEqual(0.0, $result->renderTimeMs);
    }
}
