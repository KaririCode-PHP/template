<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Compiler;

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
    /** @return iterable<string, array{AbstractCodeGenerator}> */
    public static function generators(): iterable
    {
        yield 'html' => [new HtmlCodeGenerator()];
        yield 'json' => [new JsonCodeGenerator()];
        yield 'text' => [new TextCodeGenerator()];
        yield 'xml'  => [new XmlCodeGenerator()];
    }

    #[Test]
    #[DataProvider('generators')]
    public function importsAreResolvedByTheCompilerAndNotByAGenerator(AbstractCodeGenerator $generator): void
    {
        foreach (['{% import "lib" as l %}', '{% if a %}{% from "lib" import m %}{% endif %}'] as $template) {
            try {
                $generator->generate((new TemplateParser())->parse($template));
                self::fail("Generated: {$template}");
            } catch (CompilationException $exception) {
                self::assertSame([7019, 'lib'], [$exception->getCode(), $exception->subject]);
                self::assertStringContainsString('must be resolved by TemplateCompiler', $exception->getMessage());
            }
        }
    }

    #[Test]
    #[DataProvider('generators')]
    public function whatATemplateUsesIsForgottenBeforeTheNextOne(AbstractCodeGenerator $generator): void
    {
        $parser = new TemplateParser();
        $generator->generate($parser->parse('{% if a %}{% include "p" %}{% endif %}{% for i in l %}{{ i.name() }}{% endfor %}'));

        self::assertSame(['if', 'include', 'for'], $generator->usedTags);
        self::assertSame(['p'], $generator->dependencies);
        self::assertSame(['name'], $generator->usedMethods);

        $first = $generator->generate($parser->parse('{{ a }}'));

        self::assertSame([[], [], []], [$generator->usedTags, $generator->dependencies, $generator->usedMethods]);
        self::assertSame($first, $generator->generate($parser->parse('{{ a }}')));
    }
}
