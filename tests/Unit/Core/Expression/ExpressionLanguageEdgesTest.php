<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Expression;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;
use KaririCode\Template\Core\Expression\ExpressionCompiler;
use KaririCode\Template\Core\Expression\ExpressionLexer;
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
#[CoversClass(ExpressionLexer::class)]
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
        yield 'numbers in a row'       => ['m.0.1', 'b', ['m' => [['a', 'b']]]];
        yield 'number with a zero'     => ['m.0.10', 'k', ['m' => [[1 => 'no', 10 => 'k']]]];
        yield 'number that starts with a zero' => ['m.0.08', 'k', ['m' => [['08' => 'k', 8 => 'no']]]];
        yield 'numbers, then a name'   => ['m.0.1.name', 'n', ['m' => [[[], ['name' => 'n']]]]];
        yield 'name, then numbers'     => ['m.rows.1.0', 'c', ['m' => ['rows' => ['a', ['c']]]]];
        yield 'four numbers in a row'  => ['m.0.1.2.0', 'z', ['m' => [[1, [0, 1, ['z']]]]]];
        yield 'five numbers in a row'  => ['m.0.1.2.0.1', 'z', ['m' => [[1, [0, 1, [['y', 'z']]]]]]];
        yield 'numbers after a filter' => ['m|first.0.1', 'b', ['m' => [[['a', 'b']]]]];
        yield 'filter after numbers'   => ['m.0.1|upper', 'B', ['m' => [['a', 'b']]]];
        yield 'numbers that lead nowhere' => ['m.0.1 ?? "d"', 'd', ['m' => []]];
        yield 'numbers is defined'     => ['m.0.1 is defined', true, ['m' => [['a', 'b']]]];
        yield 'numbers that are called' => ['m.0.1() ?? "d"', 'd', ['m' => [['a', 'b']]]];
        yield 'key with a dot'         => ['m.1.5', 'k', ['m' => ['1.5' => 'k', 1 => [5 => 'n']]]];
        yield 'key with a dot, then a name' => ['m.1.5.name', 'k', ['m' => ['1.5' => ['name' => 'k']]]];
        yield 'member after a subscript' => ['items[k].name', 'n', ['items' => ['a' => ['name' => 'n']], 'k' => 'a']];
        yield 'subscript of a list'    => ['[4, 5, 6][1]', 5];
        yield 'member of a hash'       => ['{a: {b: 7}}.a.b', 7];
        yield 'filters in a row'       => ['items|first|upper', 'N', ['items' => ['n']]];
        yield 'member of a filter'     => ['items|first.name', 'n', ['items' => [['name' => 'n']]]];
        yield 'comma after the last item' => ['[1, 2,]', [1, 2]];
        yield 'comma after the last pair' => ['{a: 1, b: 2,}', ['a' => 1, 'b' => 2]];
        yield 'comma after the last argument' => ['max(1, 2,)', 2];
        yield 'empty list and hash'    => ['[[], {}]', [[], []]];
        yield 'shorthand before a pair' => ['{a, b: 2}', ['a' => 1, 'b' => 2], ['a' => 1]];
        yield 'elvis keeps a value'    => ['a ?: "d"', 'v', ['a' => 'v']];
        yield 'fallbacks in a row'     => ['a ?? b ?? "d"', 'd', ['a' => null]];
        yield 'coalesce before ternary' => ['a ?? true ? 1 : 2', 1, ['a' => null]];
        yield 'not before in'          => ['not (1 in [2])', true];
        yield 'in a list object'       => ['2 in items', true, ['items' => new \ArrayIterator([1, 2])]];
        yield 'in something else'      => ['2 in items', false, ['items' => 22]];
        yield 'range of variables'     => ['a..b', [2, 3, 4], ['a' => 2, 'b' => 4]];
        yield 'null test'              => ['n is null', true, ['n' => null]];
        yield 'none test, a value'     => ['n is not none', true, ['n' => 0]];
        yield 'not empty'              => ['n is not empty', true, ['n' => [0]]];
        yield 'empty countable'        => ['n is empty', true, ['n' => new \ArrayObject()]];
        yield 'zero is not empty'      => ['n is empty', false, ['n' => 0]];
        yield 'not iterable'           => ['n is iterable', false, ['n' => 'abc']];
        yield 'not a string'           => ['n is not string', true, ['n' => 1]];
        yield 'not odd'                => ['n is not odd', true, ['n' => 2]];
        yield 'not divisible by'       => ['10 is not divisible by(3)', true];
        yield 'upper-case two words'   => ['9 is DIVISIBLE BY(3) and a is SAME AS(a)', true, ['a' => 1]];
        yield 'not the same'           => ['a is not same as(b)', true, ['a' => 1, 'b' => 2]];
        yield 'defined, a member'      => ['user.name is defined', true, ['user' => ['name' => 'n']]];
        yield 'not defined'            => ['x is not defined', true];
        yield 'defined, a literal'     => ['"x" is defined', true];
        yield 'octal number'           => ['010 + 1', 9];
        yield 'zeros before a decimal' => ['008.5', 8.5];
        yield 'key with a zero first'  => ['{08: 1}', ['08' => 1]];
        yield 'member with a zero first' => ['codes.08', 'a', ['codes' => ['08' => 'a']]];
    }

    /** @return iterable<string, array{0: string, 1: string}> source of a string literal, its value */
    public static function strings(): iterable
    {
        yield 'line feed'               => ['"a\\nb"', "a\nb"];
        yield 'tab'                     => ['"a\\tb"', "a\tb"];
        yield 'carriage return'         => ['"a\\rb"', "a\rb"];
        yield 'backslash'               => ['"a\\\\b"', 'a\\b'];
        yield 'double quote'            => ['"a\\"b"', 'a"b'];
        yield 'single quote'            => ["'a\\'b'", "a'b"];
        yield 'other quote inside'      => ['"it\'s"', "it's"];
        yield 'escape that means nothing' => ['"a\\qb"', 'a\\qb'];
        yield 'dollar and braces'       => ['"$a {$b} ${c}"', '$a {$b} ${c}'];
        yield 'empty'                   => ["''", ''];
    }

    #[Test]
    #[DataProvider('strings')]
    public function aStringLiteralIsDecoded(string $source, string $value): void
    {
        self::assertSame($value, self::evaluate($source));
        self::assertSame($value, (new ExpressionCompiler())->literalString($source));
    }

    /** @return iterable<string, array{0: string, 1: string}> source, quote that is not closed */
    public static function unclosedStrings(): iterable
    {
        yield 'double quote'             => ['a ~ "b', '"'];
        yield 'single quote'             => ["a ~ 'b", "'"];
        yield 'other quote at the end'   => ['"b\'', '"'];
        yield 'escaped quote at the end' => ['"b\\"', '"'];
        yield 'backslash at the end'     => ['"b\\', '"'];
    }

    #[Test]
    #[DataProvider('unclosedStrings')]
    public function aStringThatNeverEndsFailsWithCode7010(string $expression, string $quote): void
    {
        try {
            (new ExpressionCompiler())->compile($expression, 4);
            self::fail('no tokenization error');
        } catch (TokenizationException $e) {
            self::assertSame(7010, $e->getCode());
            self::assertSame($quote, $e->subject);
            self::assertSame(4, $e->position?->line);
        }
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
        yield 'nothing'                => ['', 'empty expression'];
        yield 'blanks only'            => [" \n ", 'empty expression'];
        yield 'two values'             => ['a b', 'unexpected name token'];
        yield 'two literals'           => ['"a" "b"', 'unexpected string token'];
        yield 'bracket that closes nothing' => ['a)', 'unexpected punctuation token'];
        yield 'closing bracket first'  => [') a', 'unexpected punctuation token'];
        yield 'filter without a name'  => ['(a|1)', 'unexpected number token'];
        yield 'filter without anything' => ['(a|)', 'unexpected punctuation token'];
        yield 'group that never ends'  => ['(a', 'unexpected end of expression expected ")"'];
        yield 'list that never ends'   => ['[1, 2', 'unexpected end of expression expected "]"'];
        yield 'hash that never ends'   => ['{a: 1', 'unexpected end of expression expected "}"'];
        yield 'hash without a colon'   => ['{"a" 1}', 'unexpected number token expected ":"'];
        yield 'hash with a list as key' => ['{[1]: 2}', 'unexpected punctuation token'];
        yield 'hash with an operator as key' => ['{-1: 2}', 'unexpected operator token'];
        yield 'computed key not closed' => ['{(a: 1}', 'unexpected punctuation token expected ")"'];
        yield 'subscript not closed'   => ['a[1', 'unexpected end of expression expected "]"'];
        yield 'empty subscript'        => ['a[]', 'unexpected punctuation token'];
        yield 'call that never ends'   => ['max(1', 'unexpected end of expression expected ")"'];
        yield 'positional after named' => ['range(start=1, 2)', 'positional argument after named argument'];
        yield 'method, positional after named' => ['a.b(c=1, 2)', 'positional argument after named argument'];
        yield 'ternary without a colon' => ['a ? b', 'unexpected end of expression expected ":"'];
        yield 'ternary with another sign' => ['a ? b , c', 'unexpected punctuation token expected ":"'];
        yield 'elvis without a value'  => ['a ?:', 'unexpected end of expression'];
        yield 'member that is a string' => ['a."b"', 'unexpected string token'];
        yield 'test without a name'    => ['n is', 'unexpected end of expression'];
        yield 'test that is a number'  => ['n is not 5', 'unexpected number token'];
        yield 'same as, no brackets'   => ['a is same as b', 'unexpected name token expected "("'];
        yield 'same as, no argument'   => ['a is same as()', 'unexpected end of expression'];
        yield 'divisible by, nothing'  => ['a is divisible by', 'unexpected end of expression expected "("'];
        yield 'divisible, no by'       => ['a is divisible', 'unknown test'];
        yield 'same, another word'     => ['a is same like(b)', 'unknown test'];
        yield 'assignment'             => ['a = 1', 'unexpected operator token'];
        yield 'arrow'                  => ['a => 1', 'unexpected operator token'];
        yield 'octal number with an 8' => ['1 + 08', 'a number that starts with 0 is octal and has no digit 8 or 9'];
        yield 'octal number with a 9'  => ['[0129]', 'a number that starts with 0 is octal and has no digit 8 or 9'];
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

    /** @return iterable<string, array{0: string, 1: string}> expression, name in the exception */
    public static function unknownMacros(): iterable
    {
        yield 'through its alias' => ['forms.button("ok")', 'forms.button'];
        yield 'through _self'     => ['_self.button("ok")', '_self.button'];
        yield 'by its name'       => ['button("ok")', 'button'];
    }

    #[Test]
    #[DataProvider('unknownMacros')]
    public function aMacroThatIsNotThereFailsWithCode7018(string $expression, string $name): void
    {
        try {
            (new ExpressionCompiler(self::registry(), ['forms.input']))->compile($expression, 2);
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame(7018, $e->getCode());
            self::assertSame($name, $e->subject);
            self::assertSame(2, $e->position?->line);
        }
    }

    #[Test]
    public function aNameOfAnAliasWithoutACallIsAVariable(): void
    {
        $echo = static fn(mixed ...$arguments): string => 'macro';

        self::assertSame('v', self::evaluate('forms.label', ['forms' => ['label' => 'v']], ['forms.input' => $echo]));
        self::assertSame('v', self::evaluate('forms["label"]', ['forms' => ['label' => 'v']], ['forms.input' => $echo]));
    }

    #[Test]
    public function aLibraryCallsTheMacrosItImportedThroughItsOwnAlias(): void
    {
        $macros   = ['ui.forms.input' => static fn(mixed $value): string => "input {$value}", 'ui.card' => static fn(): string => 'card'];
        $compiler = new ExpressionCompiler(self::registry(), array_keys($macros));
        $value    = static function (string $expression) use ($compiler, $macros): mixed {
            $__macros = $macros;

            return eval('return ' . $compiler->compile($expression) . ';');
        };

        $compiler->enterNamespace('ui');

        self::assertSame(['input 1', 'card'], [$value('forms.input(1)'), $value('card()')]);

        $compiler->enterNamespace('');

        self::assertSame('card', $value('ui.card()'));
    }

    #[Test]
    public function argumentsOfAnOutputFilterCanBeNamed(): void
    {
        $registry  = self::registry();
        $compiler  = new ExpressionCompiler($registry);
        $__filters = $registry->filters;
        $__ctx     = ['a' => 1];

        self::assertSame('ab.', eval('return ' . $compiler->compileFilter('truncate', "'abcdef'", ['2', 'suffix = "."']) . ';'));
        self::assertTrue(eval('return ' . $compiler->compileFilter('default', "''", ['a == 1']) . ';'), 'a comparison is no named argument');

        try {
            $compiler->compileFilter('truncate', '$v', ['length=2', '"."'], 3);
            self::fail('no syntax error');
        } catch (SyntaxException $e) {
            self::assertSame('[TM_7014] Invalid expression (positional argument after named argument) at line 3', $e->getMessage());
            self::assertSame('"."', $e->subject);
        }
    }
}
