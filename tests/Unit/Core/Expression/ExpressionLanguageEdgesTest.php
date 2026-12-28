<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Expression;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Core\Expression\ExpressionCompiler;
use KaririCode\Template\Core\Extension\CoreExtension;
use KaririCode\Template\Core\Extension\ExtensionRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The expression language on its edges: keywords in any case, every test,
 * associativity, hash forms, named arguments, method and macro calls, and
 * the errors that stop a malformed expression.
 */
#[CoversClass(ExpressionCompiler::class)]
final class ExpressionLanguageEdgesTest extends TestCase
{
    private static function registry(): ExtensionRegistry
    {
        $registry = new ExtensionRegistry();
        $registry->register(new CoreExtension());

        return $registry;
    }

    /**
     * @param array<string, mixed>    $context
     * @param array<string, \Closure> $macros
     */
    private static function evaluate(string $expression, array $context = [], array $macros = []): mixed
    {
        $registry  = self::registry();
        $code      = (new ExpressionCompiler($registry, array_keys($macros)))->compile($expression);
        $__ctx     = $context;
        $__filters = $registry->filters;
        $__fns     = $registry->functions;
        $__macros  = $macros;
        $__access  = static function (mixed $base, array $path, array $calls = []): mixed {
            foreach ($path as $index => $segment) {
                if (isset($calls[$index]) && is_object($base)) {
                    $base = $base->{$segment}(...$calls[$index]);

                    continue;
                }

                $base = is_array($base) ? ($base[$segment] ?? null) : null;
            }

            return $base;
        };

        return eval('return ' . $code . ';');
    }

    /** @return iterable<string, array{0: string, 1: mixed, 2?: array<string, mixed>}> */
    public static function expressions(): iterable
    {
        yield 'or'                     => ['a or b', true, ['a' => false, 'b' => true]];
        yield '||'                     => ['a || b', true, ['a' => false, 'b' => true]];
        yield 'and'                    => ['a and b', false, ['a' => true, 'b' => false]];
        yield '&&'                     => ['a && b', true, ['a' => true, 'b' => true]];
        yield 'upper-case AND'         => ['a AND b', true, ['a' => 1, 'b' => 1]];
        yield 'upper-case NOT'         => ['NOT a', true, ['a' => false]];
        yield 'unary plus'             => ['+a', 3, ['a' => '3']];
        yield 'upper-case constants'   => ['TRUE and NONE is null', true];
        yield 'NULL constant'          => ['NULL is null', true];
        yield 'upper-case IN'          => ['1 IN [1]', true];
        yield 'upper-case NOT IN'      => ['3 NOT IN [1]', true];
        yield 'upper-case test name'   => ['n IS EVEN', true, ['n' => 2]];
        yield 'is not with a test'     => ['n is not EVEN', true, ['n' => 3]];
        yield 'defined, null value'    => ['x is defined', true, ['x' => null]];
        yield 'defined, member path'   => ['user.name is defined', false, ['user' => ['name' => null]]];
        yield 'none'                   => ['n is none', true, ['n' => null]];
        yield 'odd'                    => ['n is odd', true, ['n' => 3]];
        yield 'iterable'               => ['n is iterable', true, ['n' => [1]]];
        yield 'string'                 => ['n is string', true, ['n' => 's']];
        yield 'number, float'          => ['n is number', true, ['n' => 1.5]];
        yield 'number, numeric string' => ['n is number', false, ['n' => '1']];
        yield 'same as, same'          => ['a is same as(b)', true, ['a' => 1, 'b' => 1]];
        yield 'same as, other type'    => ['a is same as(b)', false, ['a' => 1, 'b' => '1']];
        yield 'tests chain with and'   => ['n is even and m is odd', true, ['n' => 2, 'm' => 3]];
        yield 'minus is left assoc'    => ['10 - 3 - 2', 5];
        yield 'minus then plus'        => ['2 - 1 + 1', 2];
        yield 'hash shorthand pair'    => ['{a, b}', ['a' => 1, 'b' => 2], ['a' => 1, 'b' => 2]];
        yield 'hash string and number' => ['{"b": 2, 3: 4}', ['b' => 2, 3 => 4]];
        yield 'hash computed keys'     => ['{(k): 1, ("a" ~ "b"): 2, (3): 4}', ['x' => 1, 'ab' => 2, 3 => 4], ['k' => 'x']];
        yield 'list with hash entries' => ['["x": 1]', ['x' => 1]];
        yield 'named function args'    => ['range(end=3, start=1)', [1, 2, 3]];
        yield 'numeric member'         => ['items.0', 'z', ['items' => ['z']]];
        yield 'numeric then name'      => ['items.1.name', 'n', ['items' => [[], ['name' => 'n']]]];
    }

    /** @param array<string, mixed> $context */
    #[Test]
    #[DataProvider('expressions')]
    public function expressionValue(string $expression, mixed $expected, array $context = []): void
    {
        self::assertSame($expected, self::evaluate($expression, $context));
    }

    #[Test]
    public function methodCallsPassTheirArgumentsAndAreRecorded(): void
    {
        $user = new class {
            public string $name = 'N';

            public function greet(string $p = 'hi'): string
            {
                return $p . '!';
            }
        };

        self::assertSame('yo!', self::evaluate('user.greet("yo")', ['user' => $user]));
        self::assertSame('hey!', self::evaluate('user.greet(p="hey")', ['user' => $user]));

        $compiler = new ExpressionCompiler(self::registry());
        self::assertSame("\$__access((\$__ctx['user'] ?? null), ['greet'], [0 => ['yo']])", $compiler->compile('user.greet("yo")'));
        self::assertSame(['greet'], $compiler->usedMethods);
    }

    #[Test]
    public function macrosAreCalledThroughTheirAliasSelfOrName(): void
    {
        $echo = static fn(mixed ...$arguments): string => (string) json_encode($arguments);

        self::assertSame('{"0":"a","b":2}', self::evaluate('forms.input("a", b=2)', [], ['forms.input' => $echo]));
        self::assertSame('[1]', self::evaluate('_self.row(1)', [], ['row' => $echo]));
        self::assertSame('{"0":1,"x":2}', self::evaluate('row(1, x=2)', [], ['row' => $echo]));
        self::assertSame('v', self::evaluate('forms', ['forms' => 'v'], ['forms.input' => $echo]));
    }

    #[Test]
    public function aNumberTestReadsItsSubjectOnce(): void
    {
        $counter = new class {
            public int $reads = 0;

            public function next(): int
            {
                return ++$this->reads;
            }
        };

        self::assertTrue(self::evaluate('counter.next() is number', ['counter' => $counter]));
        self::assertFalse(self::evaluate('counter.next() is not number', ['counter' => $counter]));
        self::assertTrue(self::evaluate('1.5 is number'));
        self::assertFalse(self::evaluate('"1" is number'));
        self::assertSame(2, $counter->reads);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function malformed(): iterable
    {
        yield 'binary operator first'  => ['* a', 'unexpected operator token'];
        yield 'list without comma'     => ['[1 2]', 'unexpected number token expected "]"'];
        yield 'arguments without comma' => ['max(1 2)', 'unexpected number token expected ")"'];
        yield 'dangling operator'      => ['1 +', 'unexpected end of expression'];
        yield 'unknown test'           => ['n is frob', 'unknown test'];
        yield 'dangling member'        => ['a.', 'unexpected end of expression'];
        yield 'call without a name'    => ['a.()', 'unexpected punctuation token'];
        yield 'parent outside a block' => ['parent()', 'parent() is only valid as {{ parent() }} inside an overriding block'];
    }

    #[Test]
    #[DataProvider('malformed')]
    public function malformedExpressionsAreRefused(string $expression, string $detail): void
    {
        try {
            (new ExpressionCompiler(self::registry()))->compile($expression);
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame(7014, $e->getCode());
            self::assertSame("[TM_7014] Invalid expression ({$detail})", $e->getMessage());
            self::assertSame($expression, $e->subject);
        }
    }
}
