<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Integration;

use KaririCode\Template\Contract\Extension;
use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Enum\CacheStrategy;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\TemplateName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

final class RenderingTest extends EngineTestCase
{
    /** @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}> */
    public static function cases(): iterable
    {
        yield 'quotes survive'     => ['Say "hi" and \'bye\' \\n', 'Say "hi" and \'bye\' \\n'];
        yield 'variable'           => ['Hi {{ name }}', 'Hi Ana', ['name' => 'Ana']];
        yield 'missing is empty'   => ['[{{ missing }}][{{ missing.deep }}]', '[][]'];
        yield 'operators'          => ['{{ a > 0 and a < 10 ? "in" : "out" }}', 'in', ['a' => 5]];
        yield 'filters chain'      => ['{{ name|lower|capitalize }}', 'Ana', ['name' => 'aNA']];
        yield 'colon filter args'  => ['{{ s|truncate:3,"~" }}', 'abc~', ['s' => 'abcdef']];
        yield 'named filter args'  => ['{{ s|truncate(length=3, suffix="~") }}', 'abc~', ['s' => 'abcdef']];
        yield 'null into filter'   => ['[{{ missing|upper }}]', '[]'];
        yield 'nullsafe filter'    => ['[{{ missing?|upper }}][{{ n?|upper }}]', '[][ANA]', ['n' => 'ana']];
        yield 'loop'               => ['{% for i in items %}{{ i }}{% endfor %}', 'abc', ['items' => ['a', 'b', 'c']]];
        yield 'loop variable'      => ['{% for i in items %}{{ loop.index }}/{{ loop.length }}{{ loop.last ? "" : "," }}{% endfor %}', '1/2,2/2', ['items' => [1, 2]]];
        yield 'loop else'          => ['{% for i in items %}x{% else %}empty{% endfor %}', 'empty', ['items' => []]];
        yield 'loop parent'        => ['{% for r in rows %}{% for c in r %}{{ loop.parent.index }}{{ loop.index }} {% endfor %}{% endfor %}', '11 12 21 ', ['rows' => [[1, 2], [3]]]];
        yield 'loop key value'     => ['{% for k, v in m %}{{ k }}={{ v }};{% endfor %}', 'a=1;b=2;', ['m' => ['a' => 1, 'b' => 2]]];
        yield 'loop over iterator' => ['{% for i in it %}{{ i }}{% endfor %}', '12', ['it' => new \ArrayIterator([1, 2])]];
        yield 'loop scope'         => ['{% for i in [1] %}{% set x = 9 %}{% endfor %}{{ i }}{{ x }}', ''];
        yield 'if elseif else'     => ['{% if n > 5 %}big{% elseif n > 1 %}mid{% else %}small{% endif %}', 'mid', ['n' => 3]];
        yield 'set'                => ['{% set t = a + b %}{{ t }}', '5', ['a' => 2, 'b' => 3]];
        yield 'set capture'        => ['{% set b %}<b>{{ n }}</b>{% endset %}{{ b }}', '<b>&lt;i&gt;</b>', ['n' => '<i>']];
        yield 'spaceless'          => ["{% spaceless %}<p>\n  <b>x</b>\n</p>{% endspaceless %}", '<p><b>x</b></p>'];
        yield 'verbatim'           => ['{% verbatim %}{{ vue }}{% endverbatim %}', '{{ vue }}'];
        yield 'verbatim, no marks' => ['a {% verbatim %} {%- x -%} {% endverbatim %} b', 'a  {%- x -%}  b'];
        yield 'verbatim, marks around it' => ['a {%- verbatim %} {{ x }} {% endverbatim -%} b', 'a {{ x }} b'];
        yield 'verbatim, marks inside' => ['a {% verbatim -%}  {{ x }}  {%- endverbatim %} b', 'a {{ x }} b'];
        yield 'verbatim, every mark' => ['a {%- verbatim -%}  x  {%- endverbatim -%} b', 'axb'];
        yield 'verbatim, marks over lines' => ["a\n{%- verbatim -%}\n  {{ x }}\n  y\n{%- endverbatim -%}\n\nb", "a{{ x }}\n  yb"];
        yield 'verbatim, only blanks' => ['a{% verbatim -%}  {% endverbatim %}b', 'ab'];
        yield 'verbatim, mark before an output' => ['{% verbatim %}x{% endverbatim -%} {{ n }}', 'xn', ['n' => 'n']];
        yield 'whitespace control' => ["<p>\n  {{- n -}}\n</p>", '<p>x</p>', ['n' => 'x']];
        yield 'comment removed'    => ['a{# secret #}b', 'ab'];
        yield 'raw output'         => ['{!! h !!}', '<i>x</i>', ['h' => '<i>x</i>']];
        yield 'constant folded'    => ['{{ 2 * 3 + 1 }}', '7'];
        yield 'floor division'     => ['{{ 7 // 2 }}', '3'];
        yield 'concat precedence'  => ['{{ "n=" ~ 1 + 1 }}', 'n=2'];
        yield 'object property'    => ['{{ u.name }}', 'Ana', ['u' => (object) ['name' => 'Ana']]];
        yield 'global'             => ['{{ _version }}', '4.0.0'];
    }

    /** @param array<string, mixed> $context */
    #[Test]
    #[DataProvider('cases')]
    public function itRenders(string $template, string $expected, array $context = []): void
    {
        self::assertSame($expected, $this->render($template, $context));
    }

    #[Test]
    public function gettersAndMethodCallsResolveLikeTwig(): void
    {
        $user = new class {
            private string $secret = 's';

            public function getName(): string
            {
                return 'Ana';
            }

            public function isAdmin(): bool
            {
                return true;
            }

            public function greet(string $prefix): string
            {
                return "{$prefix} Ana";
            }
        };

        self::assertSame(
            'Ana|1|Oi Ana|',
            $this->render('{{ user.name }}|{{ user.admin }}|{{ user.greet("Oi") }}|{{ user.secret }}', ['user' => $user]),
        );
    }

    #[Test]
    public function userFiltersAndFunctionsAreCallable(): void
    {
        $engine = $this->engine(['t' => '{{ price|brl }} {{ greet("Ana") }}']);
        $engine->addFilter('brl', static fn(mixed $v): string => 'R$ ' . number_format((float) $v, 2, ',', '.'));
        $engine->addFunction('greet', static fn(string $n): string => "Olá, {$n}");

        self::assertSame('R$ 1.234,50 Olá, Ana', $engine->render('t', ['price' => 1234.5])->output);
    }

    #[Test]
    public function anExtensionAddsItsFiltersFunctionsAndGlobals(): void
    {
        $engine = $this->engine(['t' => '{{ site }}: {{ price|brl }}, {{ greet("Ana") }}']);
        $added  = $engine->addExtension(new class implements Extension {
            public string $name = 'shop';
            public array $filters {
                get => ['brl' => static fn(mixed $value): string => 'R$ ' . number_format((float) $value, 2, ',', '.')];
            }
            public array $functions {
                get => ['greet' => static fn(string $name): string => "Olá, {$name}"];
            }
            public array $globals = ['site' => 'Loja'];
        });

        self::assertSame($engine, $added);
        self::assertSame('Loja: R$ 9,90, Olá, Ana', $engine->render('t', ['price' => 9.9])->output);
        self::assertSame('Mine: R$ 0,00, Olá, Ana', $engine->render('t', ['site' => 'Mine'])->output);
    }

    #[Test]
    public function theEngineTellsWhichTemplatesExist(): void
    {
        $engine = $this->engine(['emails/welcome' => 'Hi']);

        self::assertTrue($engine->exists('emails/welcome'));
        self::assertTrue($engine->exists(TemplateName::of('emails/welcome')));
        self::assertFalse($engine->exists('emails/nope'));
        self::assertFalse($engine->exists(TemplateName::of('emails/nope')));
    }

    /** @return iterable<string, array{string}> */
    public static function namesNoTemplateCanHave(): iterable
    {
        yield 'above the loader' => ['../emails/welcome'];
        yield 'absolute' => ['/emails/welcome'];
        yield 'null byte' => ["emails/wel\0come"];
        yield 'empty' => [''];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('namesNoTemplateCanHave')]
    public function aNameThatIsNotAllowedDoesNotExist(string $name): void
    {
        self::assertFalse($this->engine(['emails/welcome' => 'Hi'])->exists($name));
    }

    #[Test]
    public function streamYieldsTheRenderedOutputInChunks(): void
    {
        $engine = $this->engine(['t' => '{% for i in 1..50 %}{{ i }},{% endfor %}']);
        $chunks = iterator_to_array($engine->stream('t', [], 16), false);

        self::assertGreaterThan(1, count($chunks));
        self::assertSame($engine->render('t')->output, implode('', $chunks));
    }

    #[Test]
    public function streamUsesChunksOf8KiBByDefault(): void
    {
        $engine = $this->engine(['t' => '{{ s }}']);
        $chunks = iterator_to_array($engine->stream('t', ['s' => str_repeat('a', 10_000)]), false);

        self::assertSame([8192, 1808], array_map(strlen(...), $chunks));
    }

    #[Test]
    public function aStreamOfNothingIsOneEmptyChunk(): void
    {
        self::assertSame([''], iterator_to_array($this->engine(['t' => '{{ missing }}'])->stream('t'), false));
    }

    /** @return iterable<string, array{0: int}> */
    public static function tinyChunks(): iterable
    {
        yield 'zero'     => [0];
        yield 'one'      => [1];
        yield 'negative' => [-5];
    }

    #[Test]
    #[DataProvider('tinyChunks')]
    public function streamChunksHoldAtLeastOneByte(int $chunkSize): void
    {
        $chunks = iterator_to_array($this->engine(['t' => 'abc'])->stream('t', [], $chunkSize), false);

        self::assertSame(['a', 'b', 'c'], $chunks);
    }

    /** @return iterable<string, array{0: CacheStrategy}> */
    public static function strategies(): iterable
    {
        yield 'never'  => [CacheStrategy::Never];
        yield 'always' => [CacheStrategy::Always];
        yield 'smart'  => [CacheStrategy::Smart];
    }

    #[Test]
    #[DataProvider('strategies')]
    public function aTemplateRendersInTheRequestedFormat(CacheStrategy $cache): void
    {
        $engine  = $this->engine(['t' => '{{ x }}'], options: new EngineOptions(cache: $cache));
        $context = ['x' => '<b>'];

        self::assertSame('&lt;b&gt;', $engine->render('t', $context)->output);
        self::assertSame('<b>', $engine->render('t', $context, FormatType::Text)->output);
        self::assertSame('&lt;b&gt;', $engine->render('t', $context, FormatType::Html)->output);
    }

    #[Test]
    #[DataProvider('strategies')]
    public function theCacheKeepsTemplatesApart(CacheStrategy $cache): void
    {
        $engine = $this->engine(['a' => 'A', 'b' => 'B'], options: new EngineOptions(cache: $cache));

        self::assertSame('A', $engine->render('a')->output);
        self::assertSame('B', $engine->render('b')->output);
        self::assertSame('A', $engine->render('a')->output);
    }

    #[Test]
    #[DataProvider('strategies')]
    public function onlyACachingStrategyServesFromTheCache(CacheStrategy $cache): void
    {
        $engine = $this->engine(['t' => 'x'], options: new EngineOptions(cache: $cache));

        self::assertFalse($engine->render('t')->fromCache);
        self::assertSame($cache !== CacheStrategy::Never, $engine->render('t')->fromCache);
    }

    #[Test]
    public function renderResultCarriesTelemetry(): void
    {
        $result = $this->engine(['t' => 'x'])->render('t');

        self::assertSame('text/html', $result->mimeType);
        self::assertGreaterThan(0, $result->peakMemoryBytes);
    }

    #[Test]
    public function runtimeErrorsAreWrappedWithTheTemplateName(): void
    {
        $engine = $this->engine(['boom' => '{{ fail() }}']);
        $engine->addFunction('fail', static fn(): never => throw new \DomainException('kaboom'));

        try {
            $engine->render('boom');
            self::fail('Expected RenderException');
        } catch (\KaririCode\Template\Exception\RenderException $exception) {
            self::assertSame(7020, $exception->getCode());
            self::assertStringContainsString('"boom"', $exception->getMessage());
            self::assertInstanceOf(\DomainException::class, $exception->getPrevious());
        }
    }

    /** @return iterable<string, array{string, string}> a statement whose expression is not one, and what the refusal says about it */
    public static function brokenExpressions(): iterable
    {
        yield 'output'               => ['{{ a b }}', 'unexpected name token'];
        yield 'if'                   => ['{% if a b %}x{% endif %}', 'unexpected name token'];
        yield 'if that stays open'   => ['{% if (a %}x{% endif %}', 'unexpected end of expression expected ")"'];
        yield 'for'                  => ['{% for i in a b %}x{% endfor %}', 'unexpected name token'];
        yield 'set'                  => ['{% set x = a b %}', 'unexpected name token'];
        yield 'include with'         => ['{% include "part" with a b %}', 'unexpected name token'];
        yield 'directive'            => ['<p t:if="a b">x</p>', 'unexpected name token'];
        yield 'component prop'       => ['<x-badge :label="a b"/>', 'unexpected name token'];
        yield 'empty component prop' => ['<x-badge :label=""/>', 'empty expression'];
    }

    #[Test]
    #[DataProvider('brokenExpressions')]
    public function aBrokenExpressionIsRefusedWithItsTemplateAndLine(string $statement, string $detail): void
    {
        try {
            $this->render("first line\n{$statement}", ['a' => 1, 'b' => 2], ['part' => 'x']);
            self::fail('Rendered an expression that is not one.');
        } catch (SyntaxException $exception) {
            self::assertSame(TmCode::InvalidExpression, $exception->errorCode);
            self::assertSame("[TM_7014] Invalid expression ({$detail}) at line 2 in \"main\"", $exception->getMessage());
        }
    }
}
