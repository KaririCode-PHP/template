<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Loader;

use KaririCode\Template\Contract\Loader;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Loader\ChainLoader;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\TemplateName;
use KaririCode\Template\ValueObject\TemplateSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChainLoader::class)]
final class ChainLoaderTest extends TestCase
{
    /** A theme over the defaults: `header` is in both, the others in one. */
    private static function themed(): ChainLoader
    {
        return new ChainLoader([
            new ArrayLoader(['header' => 'Holiday sale', 'banner' => 'New'], FormatType::Text),
            new ArrayLoader(['header' => 'Acme Store', 'footer' => 'Thanks']),
        ]);
    }

    #[Test]
    public function theFirstLoaderThatHasTheTemplateServesIt(): void
    {
        $header = self::themed()->load(TemplateName::of('header'));

        self::assertSame('Holiday sale', $header->content);
        self::assertSame(FormatType::Text, $header->format);
    }

    #[Test]
    public function aLaterLoaderServesWhatTheFirstOnesDoNotHave(): void
    {
        $footer = self::themed()->load(TemplateName::of('footer'));

        self::assertSame('Thanks', $footer->content);
        self::assertSame(FormatType::Html, $footer->format);
    }

    #[Test]
    public function aTemplateThatNoLoaderHasFailsWith7001(): void
    {
        try {
            self::themed()->load(TemplateName::of('sidebar'));
            self::fail('Loaded a template that no loader has.');
        } catch (TemplateNotFoundException $exception) {
            self::assertSame(TmCode::TemplateNotFound, $exception->errorCode);
            self::assertSame('sidebar', $exception->subject);
        }
    }

    #[Test]
    public function anEmptyChainHasNoTemplate(): void
    {
        $chain = new ChainLoader([]);

        self::assertFalse($chain->exists(TemplateName::of('header')));
        self::assertSame([], $chain->names());

        $this->expectException(TemplateNotFoundException::class);
        $this->expectExceptionCode(7001);

        $chain->load(TemplateName::of('header'));
    }

    #[Test]
    public function aTemplateExistsWhenAnyLoaderHasIt(): void
    {
        $chain = self::themed();

        self::assertTrue($chain->exists(TemplateName::of('banner')));
        self::assertTrue($chain->exists(TemplateName::of('footer')));
        self::assertFalse($chain->exists(TemplateName::of('sidebar')));
    }

    #[Test]
    public function theCacheKeyIsTheOneOfTheSourceThatIsServed(): void
    {
        $chain = self::themed();

        foreach (['header', 'footer'] as $name) {
            self::assertSame($chain->load(TemplateName::of($name))->cacheKey, $chain->cacheKey(TemplateName::of($name)), $name);
        }
    }

    #[Test]
    public function aTemplateAddedToAnEarlierLoaderChangesTheCacheKey(): void
    {
        $theme = new ArrayLoader();
        $chain = new ChainLoader([$theme, new ArrayLoader(['footer' => 'Thanks'])]);

        foreach (['footer' => 'See you', 'sidebar' => 'in no loader before'] as $name => $content) {
            $before = $chain->cacheKey(TemplateName::of($name));

            $theme->set($name, $content);

            self::assertNotSame($before, $chain->cacheKey(TemplateName::of($name)), $name);
            self::assertSame($content, $chain->load(TemplateName::of($name))->content);
        }
    }

    #[Test]
    public function namesAreListedOnceInTheOrderOfTheLoaders(): void
    {
        self::assertSame(['header', 'banner', 'footer'], self::themed()->names());
    }

    #[Test]
    public function aLoaderWithoutACatalogServesTemplatesButListsNoName(): void
    {
        $remote = new class implements Loader {
            public function load(TemplateName $name): TemplateSource
            {
                return new TemplateSource(name: $name, content: 'remote');
            }

            public function exists(TemplateName $name): bool
            {
                return $name->value === 'news';
            }

            public function cacheKey(TemplateName $name): string
            {
                return 'remote-key';
            }
        };
        $chain = new ChainLoader([$remote, new ArrayLoader(['footer' => 'Thanks'])]);

        self::assertSame(['footer'], $chain->names());
        self::assertSame('remote', $chain->load(TemplateName::of('news'))->content);
        self::assertSame('remote-key', $chain->cacheKey(TemplateName::of('news')));
    }
}
