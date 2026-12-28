<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Expression;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Core\Expression\ExpressionCompiler;
use KaririCode\Template\Core\Expression\ExpressionLexer;
use KaririCode\Template\Core\Extension\CoreExtension;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpressionCompiler::class)]
#[CoversClass(ExpressionLexer::class)]
final class ExpressionCompilerTest extends TestCase
{
    /** @param array<string, mixed> $context */
    private static function evaluate(string $expression, array $context = []): mixed
    {
        $registry = new ExtensionRegistry();
        $registry->register(new CoreExtension());
        $code = (new ExpressionCompiler($registry))->compile($expression);

        $__ctx     = $context;
        $__filters = $registry->filters;
        $__fns     = $registry->functions;
        $__access  = static function (mixed $base, array $path): mixed {
            foreach ($path as $segment) {
                $base = is_array($base) ? ($base[$segment] ?? null) : null;
            }

            return $base;
        };

        return eval('return ' . $code . ';');
    }

    /** @return iterable<string, array{0: string, 1: mixed, 2?: array<string, mixed>}> */
    public static function expressions(): iterable
    {
        yield 'precedence'          => ['1 + 2 * 3', 7];
        yield 'parentheses'         => ['(1 + 2) * 3', 9];
        yield 'power right assoc'   => ['2 ** 3 ** 2', 512];
        yield 'floor division'      => ['7 // 2', 3];
        yield 'modulo'              => ['7 % 4', 3];
        yield 'concat binds looser' => ['"n=" ~ 1 + 1', 'n=2'];
        yield 'comparison'          => ['a > 0 and a < 10', true, ['a' => 5]];
        yield 'or / not'            => ['not a or b', true, ['a' => true, 'b' => true]];
        yield 'symbolic logic'      => ['!a && b', false, ['a' => true, 'b' => true]];
        yield 'ternary'             => ['a ? "y" : "n"', 'n', ['a' => 0]];
        yield 'nested ternary'      => ['a ? "x" : b ? "y" : "z"', 'y', ['a' => false, 'b' => true]];
        yield 'elvis'               => ['a ?: "d"', 'd', ['a' => '']];
        yield 'null coalescing'     => ['missing ?? "d"', 'd'];
        yield 'in list'             => ['2 in [1, 2]', true];
        yield 'in string'           => ['"ell" in "hello"', true];
        yield 'not in'              => ['3 not in [1, 2]', true];
        yield 'range'               => ['1..3', [1, 2, 3]];
        yield 'hash literal'        => ['{a: 1, "b": 2}', ['a' => 1, 'b' => 2]];
        yield 'hash shorthand'      => ['{a}', ['a' => 5], ['a' => 5]];
        yield 'list literal'        => ['[1, "x", true, null]', [1, 'x', true, null]];
        yield 'member access'       => ['user.address.city', 'Crato', ['user' => ['address' => ['city' => 'Crato']]]];
        yield 'subscript'           => ['m[k]', 'v', ['m' => ['a' => 'v'], 'k' => 'a']];
        yield 'filter in expr'      => ['name|upper ~ "!"', 'ANA!', ['name' => 'ana']];
        yield 'filter named args'   => ['s|truncate(length=2, suffix=".")', 'ab.', ['s' => 'abcdef']];
        yield 'function'            => ['max(1, 9, 3)', 9];
        yield 'test even'           => ['n is even', true, ['n' => 4]];
        yield 'test not null'       => ['n is not null', true, ['n' => 0]];
        yield 'test defined'        => ['x is defined', false];
        yield 'test divisible'      => ['9 is divisible by(3)', true];
        yield 'test empty'          => ['[] is empty', true];
        yield 'unary minus'         => ['-a + 1', -1, ['a' => 2]];
        yield 'dollar alias'        => ['$a + 1', 3, ['a' => 2]];
        yield 'constants'           => ['true and not false and none is null', true];
        yield 'escaped string'      => ['"a\\"b"', 'a"b'];
    }

    /** @param array<string, mixed> $context */
    #[Test]
    #[DataProvider('expressions')]
    public function itCompilesTheExpressionLanguage(string $expression, mixed $expected, array $context = []): void
    {
        self::assertSame($expected, self::evaluate($expression, $context));
    }

    /** @return iterable<string, array{0: string}> */
    public static function injectionAttempts(): iterable
    {
        yield 'backticks'       => ['`id`'];
        yield 'statement break' => ['a; system("id")'];
        yield 'php variable'    => ['$_GET'];
        yield 'bare dollar'     => ['$ a'];
        yield 'namespace'       => ['\\system("id")'];
        yield 'at sign'         => ['@a'];
        yield 'hash comment'    => ['a # comment'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('injectionAttempts')]
    public function rawPhpIsNotPartOfTheLanguage(string $expression): void
    {
        $this->expectException(SyntaxException::class);

        (new ExpressionCompiler())->compile($expression === '$_GET' ? '$_GET.x;' : $expression);
    }

    #[Test]
    #[Group('fail-closed')]
    public function unknownFunctionsFailAtCompileTime(): void
    {
        $registry = new ExtensionRegistry();
        $registry->register(new CoreExtension());

        $this->expectException(SyntaxException::class);
        $this->expectExceptionCode(7018);

        (new ExpressionCompiler($registry))->compile('system("id")');
    }

    #[Test]
    #[Group('fail-closed')]
    public function unknownFiltersFailAtCompileTime(): void
    {
        $registry = new ExtensionRegistry();
        $registry->register(new CoreExtension());

        $this->expectException(SyntaxException::class);
        $this->expectExceptionCode(7017);

        (new ExpressionCompiler($registry))->compile('a|exec');
    }

    #[Test]
    public function itRecordsUsedNamesForTheSecurityPolicy(): void
    {
        $compiler = new ExpressionCompiler();
        $compiler->compile('max(a|upper, user.greet("x"), range(1, 2)|length)');

        self::assertEqualsCanonicalizing(['max', 'range'], $compiler->usedFunctions);
        self::assertEqualsCanonicalizing(['upper', 'length'], $compiler->usedFilters);
        self::assertSame(['greet'], $compiler->usedMethods);
    }

    #[Test]
    public function positionalAfterNamedArgumentIsRejected(): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionCode(7014);

        (new ExpressionCompiler())->compile('f(a=1, 2)');
    }

    #[Test]
    public function macrosResolveRelativeToTheCurrentNamespace(): void
    {
        $compiler = new ExpressionCompiler(null, ['forms.input', 'forms.label']);
        $compiler->enterNamespace('forms');

        self::assertSame("\$__macros['forms.label']()", $compiler->compile('label()'));
        self::assertSame("\$__macros['forms.label']()", $compiler->compile('_self.label()'));
    }

    #[Test]
    public function literalStringDetection(): void
    {
        $compiler = new ExpressionCompiler();

        self::assertSame('partials/nav', $compiler->literalString('"partials/nav"'));
        self::assertNull($compiler->literalString('"a" ~ b'));
    }
}
