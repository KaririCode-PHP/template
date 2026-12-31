<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Template\Exception\CacheException;
use KaririCode\Template\Exception\CompilationException;
use KaririCode\Template\Exception\CompiledFileException;
use KaririCode\Template\Exception\ComponentException;
use KaririCode\Template\Exception\ExtensionException;
use KaririCode\Template\Exception\InvalidTemplateNameException;
use KaririCode\Template\Exception\RenderException;
use KaririCode\Template\Exception\SecurityException;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TemplateException;
use KaririCode\Template\Exception\TemplateNotFoundException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\Exception\TokenizationException;
use KaririCode\Template\Exception\UnsupportedFormatException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CompilationException::class)]
#[CoversClass(TmCode::class)]
final class ErrorCodesTest extends TestCase
{
    private const array FAMILIES = [
        Validation::class, NotFound::class, Protocol::class, Configuration::class, ContainerFailure::class, Runtime::class,
    ];

    /** @return array<string, array{0: TemplateException, 1: ?string}> exception, value that must stay out of the message */
    private static function allFactories(): array
    {
        $cause = new \RuntimeException('secret detail');

        return [
            'notFound'          => [TemplateNotFoundException::forName('pages/john'), 'pages/john'],
            'invalidName'       => [InvalidTemplateNameException::forName('../etc/passwd'), '../etc/passwd'],
            'unsupportedFormat' => [UnsupportedFormatException::forFormat('yaml'), 'yaml'],
            'unclosedDelimiter' => [TokenizationException::unclosedDelimiter('{{', 1), null],
            'malformedTag'      => [TokenizationException::malformedTag('<x-evil onload=', 1), '<x-evil onload='],
            'unexpectedTag'     => [SyntaxException::tagUnexpected('frobnicate', 1), 'frobnicate'],
            'unclosedBlock'     => [SyntaxException::unclosedBlock('<x-card>', 1), '<x-card>'],
            'invalidExpression' => [SyntaxException::expressionInvalid('user.email ~ "a@b.c"', 1), 'a@b.c'],
            'needsLoader'       => [CompilationException::inheritanceRequiresLoader('base'), null],
            'circular'          => [CompilationException::circularInheritance('a → b → a'), 'a → b → a'],
            'unknownFilter'     => [SyntaxException::unknownFilter('nosuchfilter', 1), 'nosuchfilter'],
            'unknownFunction'   => [SyntaxException::unknownFunction('nosuchfn', 1), 'nosuchfn'],
            'importFailed'      => [CompilationException::importedMacroMissing('lib'), null],
            'renderFailed'      => [RenderException::executionFailed('page', $cause), 'secret detail'],
            'contextInvalid'    => [RenderException::requiredVariableMissing('context', 'user'), null],
            'includeDepth'      => [RenderException::includeDepthExceeded('loop', 64), null],
            'policy'            => [SecurityException::customRuleBroken('max-loop-depth'), null],
            'function'          => [SecurityException::disallowedFunction('system'), 'system'],
            'filter'            => [SecurityException::disallowedFilter('raw'), 'raw'],
            'tag'               => [SecurityException::disallowedTag('include'), 'include'],
            'method'            => [SecurityException::disallowedMethod('delete'), 'delete'],
            'extensionDup'      => [ExtensionException::alreadyRegistered('core'), null],
            'filterMissing'     => [ExtensionException::filterNotFound('nope'), 'nope'],
            'functionMissing'   => [ExtensionException::functionNotFound('nope'), 'nope'],
            'componentMissing'  => [ComponentException::notFound('kard'), 'kard'],
            'componentProps'    => [ComponentException::propOfAnotherType('card', 'count', 'int', 'string'), null],
            'componentDup'      => [ComponentException::alreadyRegistered('card'), null],
            'cacheWrite'        => [CacheException::writeFailed('tpl_src_abc', $cause), 'secret detail'],
            'compiledFile'      => [CompiledFileException::directoryLinked('/srv/app/templates'), '/srv/app/templates'],
            'unsafeOutput'      => [CompilationException::outputInJavaScriptString(1), null],
            'markupOutsideText' => [CompilationException::componentOutsideText(1), null],
        ];
    }

    #[Test]
    public function everyFactoryUsesAUniqueCodeInsideTheTemplateRange(): void
    {
        $codes = [];

        foreach (self::allFactories() as $name => [$exception]) {
            $code = $exception->getCode();

            self::assertGreaterThanOrEqual(7001, $code, $name);
            self::assertLessThanOrEqual(7099, $code, $name);
            self::assertStringStartsWith(sprintf('[TM_%04d] ', $code), $exception->getMessage(), $name);
            self::assertSame(TmCode::from($code), $exception->errorCode, $name);
            self::assertArrayNotHasKey($code, $codes, "{$name} reuses code of " . ($codes[$code] ?? ''));
            $codes[$code] = $name;
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectedValuesStayOutOfMessages(): void
    {
        foreach (self::allFactories() as $name => [$exception, $value]) {
            if ($value !== null) {
                self::assertStringNotContainsString($value, $exception->getMessage(), $name);
            }
        }

        self::assertSame('../etc/passwd', InvalidTemplateNameException::forName('../etc/passwd')->subject);
        self::assertSame('nosuchfilter', SyntaxException::unknownFilter('nosuchfilter', 1)->subject);
    }

    #[Test]
    public function everyConcreteExceptionImplementsExactlyOneContractFamily(): void
    {
        foreach (glob(dirname(__DIR__, 3) . '/src/Exception/*Exception.php') ?: [] as $file) {
            $class      = 'KaririCode\\Template\\Exception\\' . basename($file, '.php');
            $reflection = new \ReflectionClass($class);

            self::assertTrue($reflection->implementsInterface(ExceptionInterface::class), $class);

            if ($reflection->isInterface()) {
                continue; // TemplateException, the marker every exception implements
            }

            // ADR-011: on the kariricode/exception base of its family, directly or through CompilationException.
            $base = $reflection->getParentClass();
            self::assertNotFalse($base, $class);
            $base = $base->getName() === CompilationException::class ? $base->getParentClass() : $base;
            self::assertNotFalse($base, $class);
            self::assertSame('KaririCode\\Exception', $base->getNamespaceName(), $class);
            self::assertTrue($reflection->implementsInterface(TemplateException::class), $class);

            $families = array_values(array_filter(self::FAMILIES, static fn(string $f): bool => $reflection->implementsInterface($f)));
            self::assertCount(1, $families, $class . ' implements ' . implode(', ', $families));
        }
    }

    #[Test]
    public function wrappingExceptionsPreserveTheCauseWithoutCopyingItsMessage(): void
    {
        $cause     = new \LogicException('boom');
        $exception = RenderException::executionFailed('page', $cause);

        self::assertSame($cause, $exception->getPrevious());
        self::assertStringNotContainsString('boom', $exception->getMessage());
        self::assertStringContainsString('"page"', $exception->getMessage());
    }

    #[Test]
    public function withTemplateNamesTheTemplateAndKeepsCodeAndSubject(): void
    {
        $located = SyntaxException::unexpectedTag('x', 3)->withTemplate('emails/welcome');

        self::assertInstanceOf(SyntaxException::class, $located);
        self::assertSame(7012, $located->getCode());
        self::assertSame('x', $located->subject);
        self::assertStringEndsWith('at line 3 in "emails/welcome"', $located->getMessage());
        self::assertSame('emails/welcome', $located->position?->file);
        self::assertSame(3, $located->position?->line);
    }

    #[Test]
    public function aFailureThatHasItsTemplateKeepsItsPlaceWhenAnotherIsNamed(): void
    {
        $inParent = SyntaxException::unexpectedTag('x', 3)->withTemplate('layout');
        $inPage   = $inParent->withTemplate('page');

        self::assertSame($inParent, $inParent->withTemplate('layout'));
        self::assertSame($inParent, $inPage->getPrevious());
        self::assertSame('layout:3:0', $inPage->position?->toString());
        self::assertStringEndsWith('at line 3 in "layout" in "page"', $inPage->getMessage());
    }
}
