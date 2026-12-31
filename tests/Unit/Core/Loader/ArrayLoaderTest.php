<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Loader;

use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\TemplateName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArrayLoader::class)]
final class ArrayLoaderTest extends TestCase
{
    #[Test]
    public function everyTemplateIsServedInTheFormatOfTheLoader(): void
    {
        $source = (new ArrayLoader(['feed' => '<item/>'], FormatType::Rss))->load(TemplateName::of('feed'));

        self::assertSame(['feed', '<item/>', FormatType::Rss], [$source->name->value, $source->content, $source->format]);
    }

    #[Test]
    public function aNameThatWasNeverSetFailsWith7001(): void
    {
        $loader = new ArrayLoader(['feed' => 'x']);

        self::assertFalse($loader->exists(TemplateName::of('news')));

        try {
            $loader->load(TemplateName::of('news'));
            self::fail('Loaded a template that was never set.');
        } catch (TemplateNotFoundException $exception) {
            self::assertSame(TmCode::TemplateNotFound, $exception->errorCode);
            self::assertSame('news', $exception->subject);
        }
    }

    #[Test]
    public function namesAreTextEvenWhenTheyAreDigits(): void
    {
        self::assertSame(['home', '404'], (new ArrayLoader(['home' => 'x', '404' => 'y']))->names());
    }

    #[Test]
    public function aTemplateSetLaterIsServedAndChangesItsKey(): void
    {
        $loader = new ArrayLoader(['home' => 'old']);
        $name   = TemplateName::of('home');
        $before = $loader->cacheKey($name);

        $loader->set('home', 'new');
        $loader->set('about', 'us');

        self::assertSame('new', $loader->load($name)->content);
        self::assertNotSame($before, $loader->cacheKey($name));
        self::assertSame(['home', 'about'], $loader->names());
    }

    #[Test]
    public function theKeyReadBeforeATemplateIsSetIsNotItsKey(): void
    {
        $loader = new ArrayLoader();
        $name   = TemplateName::of('home');
        $before = $loader->cacheKey($name);

        $loader->set('home', 'new');

        self::assertNotSame($before, $loader->cacheKey($name));
        self::assertSame($loader->load($name)->cacheKey, $loader->cacheKey($name));
    }
}
