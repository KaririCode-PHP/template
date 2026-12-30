<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Enum\CacheStrategy;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Enum\RenderMode;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\SecurityException;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\Security\DefaultSecurityPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

final class FormatsSandboxCacheTest extends EngineTestCase
{
    private static function sandbox(DefaultSecurityPolicy $policy = new DefaultSecurityPolicy()): EngineOptions
    {
        return new EngineOptions(mode: RenderMode::Sandbox, securityPolicy: $policy);
    }

    // ── Formats ───────────────────────────────────────────────────────

    #[Test]
    public function jsonTemplatesProduceValidJson(): void
    {
        $output = $this->render(
            '{"name": {{ name }}, "tags": {{ tags }}, "n": {{ n }}, "items": [{% for i in tags %}{{ i|upper }}{!! loop.last ? "" : "," !!}{% endfor %}]}',
            ['name' => 'Ana "A" <b>', 'tags' => ['x', 'y'], 'n' => 2.0],
            [],
            FormatType::Json,
        );

        self::assertSame(
            ['name' => 'Ana "A" <b>', 'tags' => ['x', 'y'], 'n' => 2.0, 'items' => ['X', 'Y']],
            json_decode($output, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function aValueWithoutAJsonFormIsNullInAJsonTemplate(): void
    {
        $output = $this->render(
            '{"ratio": {{ ratio }}, "row": {{ row }}, "stream": {{ stream }}, "zero": {{ zero }}}',
            ['ratio' => INF, 'row' => ['a/b', NAN, 1.0], 'stream' => STDERR, 'zero' => 0],
            [],
            FormatType::Json,
        );

        self::assertSame('{"ratio": null, "row": ["a/b",null,1.0], "stream": null, "zero": 0}', $output);
    }

    #[Test]
    public function aConstantWithoutAJsonFormIsNullInAJsonTemplate(): void
    {
        foreach ([true, false] as $optimize) {
            $engine = $this->engine(['main' => '[{{ 10 ** 400 }}, {{ -10 ** 401 }}, {{ 10 ** 400 - 10 ** 400 }}, {{ 10 ** 2 }}]'], FormatType::Json, new EngineOptions(optimize: $optimize));

            self::assertSame('[null, null, null, 100]', $engine->render('main')->output);
        }
    }

    #[Test]
    public function textTemplatesAreNotEscaped(): void
    {
        self::assertSame('Hi <Ana> & co', $this->render('Hi {{ n }} & co', ['n' => '<Ana>'], [], FormatType::Text));
    }

    #[Test]
    public function feedTemplatesAreXmlEscaped(): void
    {
        $result = $this->engine(['feed' => '<item><title>{{ t }}</title></item>'], FormatType::Rss)->render('feed', ['t' => 'A & B <c>']);

        self::assertSame('<item><title>A &amp; B &lt;c&gt;</title></item>', $result->output);
        self::assertSame('application/rss+xml', $result->mimeType);
    }

    /** @return iterable<string, array{0: string, 1: string}> value, what the feed shows */
    public static function charactersOfAFeed(): iterable
    {
        yield 'vertical tab'         => ["a\x0Bb", "a\u{FFFD}b"];
        yield 'control character'    => ["a\x01b", "a\u{FFFD}b"];
        yield 'null byte'            => ["a\x00b", "a\u{FFFD}b"];
        yield 'escape sequence'      => ["a\e[1mb", "a\u{FFFD}[1mb"];
        yield 'no character'         => ["a\u{FFFE}b", "a\u{FFFD}b"];
        yield 'tab and end of line'  => ["a\tb\nc", "a\tb\nc"];
        yield 'character beyond ASCII' => ['ação ✓', 'ação ✓'];
    }

    /** One character that XML does not allow would make the whole feed unreadable. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('charactersOfAFeed')]
    public function aFeedStaysReadableWhateverAValueHolds(string $value, string $shown): void
    {
        foreach ([FormatType::Rss, FormatType::Atom] as $format) {
            $output = $this->render('<feed><title>{{ v }}</title><a b="{{ v }}"/></feed>', ['v' => $value], format: $format);
            $feed   = new \DOMDocument();

            self::assertSame("<feed><title>{$shown}</title><a b=\"{$shown}\"/></feed>", $output);
            self::assertTrue($feed->loadXML($output));
            self::assertSame($shown, $feed->getElementsByTagName('title')->item(0)?->textContent);
        }
    }

    #[Test]
    public function formatCanBeOverriddenPerRender(): void
    {
        $engine = $this->engine(['t' => '{{ v }}']);

        self::assertSame('&lt;b&gt;', $engine->render('t', ['v' => '<b>'])->output);
        self::assertSame('"<b>"', $engine->render('t', ['v' => '<b>'], FormatType::Json)->output);
    }

    /** @return iterable<string, array{string, string, string}> template, its text output, its feed output */
    public static function constructsInOtherFormats(): iterable
    {
        yield 'capture' => ['{% set s %}a {{ v }}{% endset %}{{ s }}', 'a <b> & "x"', 'a &lt;b&gt; &amp; &quot;x&quot;'];
        yield 'macro' => ['{% macro m(v) %}<i>{{ v }}</i>{% endmacro %}{{ m(v) }}', '<i><b> & "x"</i>', '<i>&lt;b&gt; &amp; &quot;x&quot;</i>'];
        yield 'raw output' => ['{!! v !!}{{ v|raw }}', '<b> & "x"<b> & "x"', '<b> & "x"<b> & "x"'];
        yield 'include at run time' => ['{% include name %}', '(<b> & "x")', '(&lt;b&gt; &amp; &quot;x&quot;)'];
        yield 'component with a slot' => ['<x-box :label="v">in {{ v }}</x-box>', '<b> & "x": in <b> & "x"', '&lt;b&gt; &amp; &quot;x&quot;: in &lt;b&gt; &amp; &quot;x&quot;'];
        yield 'component without its slot' => ['<x-box label="a"/>', 'a: none', 'a: none'];
        yield 'conditions and loops' => ['{% if v %}{% for i in [1, 2] %}{{ i }}{% else %}-{% endfor %}{% endif %}', '12', '12'];
    }

    #[Test]
    #[DataProvider('constructsInOtherFormats')]
    public function everyConstructEscapesForItsFormat(string $template, string $text, string $feed): void
    {
        foreach ([[FormatType::Text, $text], [FormatType::Markdown, $text], [FormatType::Rss, $feed], [FormatType::Atom, $feed]] as [$format, $output]) {
            $engine = $this->engine(['main' => $template, 'p' => '({{ v }})', 'box' => '{{ label }}: {% slot default %}none{% endslot %}'], $format);
            $engine->addComponentTemplate('box', 'box');

            self::assertSame($output, $engine->render('main', ['v' => '<b> & "x"', 'name' => 'p'])->output, $format->value);
        }
    }

    #[Test]
    public function aJsonValueOfAnIncludeAtRunTimeStaysOneValue(): void
    {
        self::assertSame('{"p": "<b> & \\"x\\""}', $this->render('{"p": {% include name %}}', ['name' => 'p', 'v' => '<b> & "x"'], ['p' => '{{ v }}'], FormatType::Json));
    }

    // ── Sandbox ───────────────────────────────────────────────────────

    #[Test]
    public function sandboxRendersAllowedTemplates(): void
    {
        $engine = $this->engine(['t' => '{% for i in items %}{{ i|upper }}{% endfor %}'], options: self::sandbox());

        self::assertSame('AB', $engine->render('t', ['items' => ['a', 'b']])->output);
    }

    /** @return iterable<string, array{0: string, 1: int}> */
    public static function sandboxViolations(): iterable
    {
        yield 'include tag'   => ['{% include "t" %}', 7033];
        yield 'raw filter'    => ['{{ x|raw }}', 7032];
        yield 'dump function' => ['{{ dump(x) }}', 7031];
        yield 'method call'   => ['{{ x.delete() }}', 7034];
        yield 'import tag'    => ['{% import "t" as m %}', 7033];

        foreach (['import' => '{% import "t" as m %}', 'from' => '{% from "t" import shared %}'] as $tag => $import) {
            yield "{$tag} at the top"      => [$import, 7033];
            yield "{$tag} in a block"      => ["{% block b %}{$import}{% endblock %}", 7033];
            yield "{$tag} in an if"        => ["{% if x %}{$import}{% endif %}", 7033];
            yield "{$tag} in a dead if"    => ["{% if false %}{$import}{% endif %}", 7033];
            yield "{$tag} in an else"      => ["{% if x %}{% else %}{$import}{% endif %}", 7033];
            yield "{$tag} in a for"        => ["{% for i in x %}{$import}{% endfor %}", 7033];
            yield "{$tag} in a macro"      => ["{% macro m() %}{$import}{% endmacro %}", 7033];
            yield "{$tag} in a capture"    => ["{% set s %}{$import}{% endset %}", 7033];
            yield "{$tag} in a component"  => ["<x-box>{$import}</x-box>", 7033];
            yield "{$tag} in an element"   => ["<p t:if=\"x\">{$import}</p>", 7033];
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('sandboxViolations')]
    public function sandboxRejectsDisallowedConstructsBeforeExecution(string $template, int $code): void
    {
        $engine = $this->engine(['bad' => $template, 't' => '{% macro shared() %}internal{% endmacro %}'], options: self::sandbox());

        $this->expectException(SecurityException::class);
        $this->expectExceptionCode($code);

        $engine->render('bad', ['x' => new \ArrayObject()]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function sandboxAlsoGuardsStreaming(): void
    {
        $engine = $this->engine(['bad' => '{{ x|raw }}'], options: self::sandbox());

        $this->expectException(SecurityException::class);
        $this->expectExceptionCode(7032);

        iterator_to_array($engine->stream('bad', ['x' => '<i>']), false);
    }

    #[Test]
    public function theSandboxStreamsInChunksOfTheGivenSize(): void
    {
        $engine = $this->engine(['t' => 'ab{{ x }}e', 'nothing' => '{{ missing }}'], options: self::sandbox());

        self::assertSame(['ab', 'cd', 'e'], iterator_to_array($engine->stream('t', ['x' => 'cd'], 2), false));
        self::assertSame('', implode('', iterator_to_array($engine->stream('nothing'), false)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function sandboxNeverUsesGetterFallback(): void
    {
        $engine = $this->engine(['t' => '[{{ u.secret }}]'], options: self::sandbox(new DefaultSecurityPolicy(allowedMethods: ['getSecret'])));
        $user   = new class {
            public function getSecret(): string
            {
                return 'leak';
            }
        };

        self::assertSame('[]', $engine->render('t', ['u' => $user])->output);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedTemplateRunsNothing(): void
    {
        $calls  = 0;
        $engine = $this->engine(['bad' => '{{ probe() }}{{ x|raw }}'], options: self::sandbox(new DefaultSecurityPolicy(allowedFunctions: ['probe'])));
        $engine->addFunction('probe', static function () use (&$calls): string {
            return (string) ++$calls;
        });

        try {
            $engine->render('bad', ['x' => '<i>']);
            self::fail('The template rendered.');
        } catch (SecurityException $exception) {
            self::assertSame([7032, 'raw', 0], [$exception->getCode(), $exception->subject, $calls]);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function keysNoArrayCanHave(): iterable
    {
        yield 'constant list'  => ['{ ([1]): 2 }'];
        yield 'constant hash'  => ['{ ({a: 1}): 2 }'];
        yield 'after a name'   => ['[a: 1, ([1]): 2]'];
        yield 'list in the context' => ['{ (x): 2 }'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('keysNoArrayCanHave')]
    public function aHashWithAnArrayAsKeyFailsTheRenderAndNotTheProcess(string $hash): void
    {
        $engine = $this->engine(['bad' => "{{ {$hash}|json }}"], options: self::sandbox());

        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7020);

        $engine->render('bad', ['x' => [1]]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theSandboxHasNoIncludesEvenWhenAPolicyAllowsTheTag(): void
    {
        $policy = new DefaultSecurityPolicy(allowedTags: [...DefaultSecurityPolicy::TAGS, 'include']);
        $engine = $this->engine(['page' => '{% include name %}', 'part' => 'secret'], options: self::sandbox($policy));

        $this->expectException(RenderException::class);
        $this->expectExceptionCode(7023);

        $engine->render('page', ['name' => 'part']);
    }

    #[Test]
    public function methodsAllowedByAPolicyAreCallableInTheSandbox(): void
    {
        $engine = $this->engine(['t' => '{{ u.greet("Oi") }}'], options: self::sandbox(new DefaultSecurityPolicy(allowedMethods: ['greet'])));
        $user   = new class {
            public function greet(string $prefix): string
            {
                return "{$prefix} Ana";
            }
        };

        self::assertSame('Oi Ana', $engine->render('t', ['u' => $user])->output);
    }

    #[Test]
    public function customPolicyCanWidenTheAllowList(): void
    {
        $policy = new DefaultSecurityPolicy(allowedFilters: [...DefaultSecurityPolicy::FILTERS, 'raw']);

        self::assertSame('<i>', $this->engine(['t' => '{{ x|raw }}'], options: self::sandbox($policy))->render('t', ['x' => '<i>'])->output);
    }

    // ── Compiled-template cache ──────────────────────────────────────

    /** @return array{0: ArrayLoader, 1: TemplateEngine} */
    private function layoutEngine(CacheStrategy $strategy): array
    {
        $loader = new ArrayLoader([
            'base' => 'v1:{% block b %}{% endblock %}',
            'page' => '{% extends "base" %}{% block b %}P{% endblock %}',
        ]);

        return [$loader, new TemplateEngine($loader, new EngineOptions(cache: $strategy))];
    }

    #[Test]
    public function smartCacheInvalidatesWhenAParentChanges(): void
    {
        [$loader, $engine] = $this->layoutEngine(CacheStrategy::Smart);
        self::assertSame('v1:P', $engine->render('page')->output);

        $loader->set('base', 'v2:{% block b %}{% endblock %}');

        self::assertSame('v2:P', $engine->render('page')->output);
    }

    #[Test]
    public function smartCacheServesAnUnchangedLayout(): void
    {
        [, $engine] = $this->layoutEngine(CacheStrategy::Smart);
        self::assertFalse($engine->render('page')->fromCache);

        $again = $engine->render('page');

        self::assertTrue($again->fromCache);
        self::assertSame('v1:P', $again->output);
    }

    #[Test]
    public function smartCacheInvalidatesWhenAnInlinedPartialChanges(): void
    {
        $loader = new ArrayLoader(['page' => '[{% include "p" %}]', 'p' => 'v1']);
        $engine = new TemplateEngine($loader, new EngineOptions(cache: CacheStrategy::Smart));
        self::assertSame('[v1]', $engine->render('page')->output);

        $loader->set('p', 'v2');

        self::assertSame('[v2]', $engine->render('page')->output);
    }

    #[Test]
    public function alwaysCacheKeepsTheCompiledVersionUntilCleared(): void
    {
        [$loader, $engine] = $this->layoutEngine(CacheStrategy::Always);
        $engine->render('page');
        $loader->set('base', 'v2:{% block b %}{% endblock %}');

        self::assertSame('v1:P', $engine->render('page')->output);

        $engine->clearCache();

        self::assertSame('v2:P', $engine->render('page')->output);
    }

    #[Test]
    public function editingTheTemplateItselfAlwaysRecompiles(): void
    {
        [$loader, $engine] = $this->layoutEngine(CacheStrategy::Always);
        $engine->render('page');
        $loader->set('page', '{% extends "base" %}{% block b %}Q{% endblock %}');

        self::assertSame('v1:Q', $engine->render('page')->output);
    }
}
