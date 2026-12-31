<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Compiler;

use KaririCode\Template\Core\AST\Node\DirectiveNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\Compiler\CodeGenerator\AbstractCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\HtmlCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\JsonCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\TextCodeGenerator;
use KaririCode\Template\Core\Compiler\CodeGenerator\XmlCodeGenerator;
use KaririCode\Template\Core\Parser\TemplateParser;
use KaririCode\Template\Exception\CompilationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A generator used without TemplateCompiler: what it leaves to the compiler, and what it keeps between two templates. */
#[CoversClass(AbstractCodeGenerator::class)]
#[CoversClass(HtmlCodeGenerator::class)]
#[CoversClass(JsonCodeGenerator::class)]
#[CoversClass(TextCodeGenerator::class)]
#[CoversClass(XmlCodeGenerator::class)]
final class CodeGeneratorTest extends TestCase
{
    /** @return iterable<string, array{class-string<AbstractCodeGenerator>}> */
    public static function generators(): iterable
    {
        yield 'html' => [HtmlCodeGenerator::class];
        yield 'json' => [JsonCodeGenerator::class];
        yield 'text' => [TextCodeGenerator::class];
        yield 'xml'  => [XmlCodeGenerator::class];
    }

    /** @param class-string<AbstractCodeGenerator> $class */
    #[Test]
    #[DataProvider('generators')]
    public function importsAreResolvedByTheCompilerAndNotByAGenerator(string $class): void
    {
        foreach (['{% import "lib" as l %}', '{% if a %}{% from "lib" import m %}{% endif %}'] as $source) {
            $template = (new TemplateParser())->parse($source);

            try {
                (new $class())->generate($template);
                self::fail("Generated: {$source}");
            } catch (CompilationException $exception) {
                self::assertSame([7019, 'lib'], [$exception->getCode(), $exception->subject]);
                self::assertStringContainsString('must be resolved by TemplateCompiler', $exception->getMessage());
            }
        }
    }

    /** @param class-string<AbstractCodeGenerator> $class */
    #[Test]
    #[DataProvider('generators')]
    public function whatATemplateUsesIsForgottenBeforeTheNextOne(string $class): void
    {
        $parser    = new TemplateParser();
        $template  = $parser->parse('{% if a %}{% include "p" %}{% endif %}{% for i in l %}{{ i.name() }}{% endfor %}');
        $generator = new $class();
        $generator->generate($template);

        self::assertSame(['if', 'include', 'for'], $generator->usedTags);
        self::assertSame(['p'], $generator->dependencies);
        self::assertSame(['name'], $generator->usedMethods);

        $first = $generator->generate($parser->parse('{{ a }}'));

        self::assertSame([[], [], []], [$generator->usedTags, $generator->dependencies, $generator->usedMethods]);
        self::assertSame($first, $generator->generate($parser->parse('{{ a }}')));
    }

    #[Test]
    public function theNameDecidesWhetherAnElementMadeByHandIsVoid(): void
    {
        $code = static fn(string $tag, ?bool $void): string => (new HtmlCodeGenerator())->generate(new TemplateNode([
            new DirectiveNode(tag: $tag, directives: ['if' => 'a'], attributes: [], body: [], void: $void),
        ]));

        self::assertStringNotContainsString('</BR>', $code('BR', null));
        self::assertStringContainsString('</B>', $code('B', null));
        self::assertStringContainsString('</link>', $code('link', false));
        self::assertStringNotContainsString('</b>', $code('b', true));
    }

    #[Test]
    public function theMarkupThatATemplateLeavesOpenDoesNotReachTheNextOne(): void
    {
        $parser = new TemplateParser();
        $next   = $parser->parse('{{ a }}{% if b %}<style>{% endif %}{{ a }}');

        foreach (['<a href="', '<a class=', '<script>', '{% if a %}<!-- {% endif %}', '<a href="{% if a %}/b{% endif %}'] as $open) {
            $generator = new HtmlCodeGenerator();
            $generator->generate($parser->parse($open));

            self::assertSame((new HtmlCodeGenerator())->generate($next), $generator->generate($next), $open);
        }
    }
}
