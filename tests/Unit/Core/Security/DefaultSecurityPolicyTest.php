<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Security;

use KaririCode\Template\Core\Security\DefaultSecurityPolicy;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\SecurityException;
use KaririCode\Template\ValueObject\CompilationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What the default policy lets a template use, what it refuses, and what a list given to it changes. */
#[CoversClass(DefaultSecurityPolicy::class)]
final class DefaultSecurityPolicyTest extends TestCase
{
    /**
     * @param list<string> $tags
     * @param list<string> $filters
     * @param list<string> $functions
     * @param list<string> $methods
     */
    private static function using(array $tags = [], array $filters = [], array $functions = [], array $methods = []): CompilationResult
    {
        return new CompilationResult(
            compiledCode: '',
            sourceHash: '',
            format: FormatType::Html,
            usedTags: $tags,
            usedFunctions: $functions,
            usedFilters: $filters,
            usedMethods: $methods,
        );
    }

    private static function refusal(DefaultSecurityPolicy $policy, CompilationResult $template): ?SecurityException
    {
        try {
            $policy->enforce($template);
        } catch (SecurityException $exception) {
            return $exception;
        }

        return null;
    }

    #[Test]
    public function everythingOnTheDefaultListsIsAllowed(): void
    {
        $template = self::using(
            tags: DefaultSecurityPolicy::TAGS,
            filters: DefaultSecurityPolicy::FILTERS,
            functions: DefaultSecurityPolicy::FUNCTIONS,
        );

        self::assertNull(self::refusal(new DefaultSecurityPolicy(), $template));
    }

    #[Test]
    public function aTemplateThatUsesNothingIsAllowedByEmptyLists(): void
    {
        $policy = new DefaultSecurityPolicy(allowedTags: [], allowedFilters: [], allowedFunctions: []);

        self::assertNull(self::refusal($policy, self::using()));
    }

    /** @return iterable<string, array{CompilationResult, int, string}> template, code, what is named */
    public static function refusals(): iterable
    {
        foreach (['include', 'extends', 'import'] as $tag) {
            yield "{$tag} tag" => [self::using(tags: ['if', $tag]), 7033, $tag];
        }

        yield 'raw filter' => [self::using(filters: ['upper', 'raw']), 7032, 'raw'];
        yield 'filter of the application' => [self::using(filters: ['brl']), 7032, 'brl'];
        yield 'dump function' => [self::using(functions: ['max', 'dump']), 7031, 'dump'];
        yield 'any method' => [self::using(methods: ['delete']), 7034, 'delete'];
        yield 'another case of an allowed name' => [self::using(filters: ['UPPER']), 7032, 'UPPER'];
        yield 'the tag before the filter' => [self::using(tags: ['include'], filters: ['raw'], functions: ['dump'], methods: ['x']), 7033, 'include'];
        yield 'the filter before the function' => [self::using(filters: ['raw'], functions: ['dump'], methods: ['x']), 7032, 'raw'];
        yield 'the function before the method' => [self::using(functions: ['dump'], methods: ['x']), 7031, 'dump'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refusals')]
    public function whatIsNotListedIsRefusedByName(CompilationResult $template, int $code, string $name): void
    {
        $refusal = self::refusal(new DefaultSecurityPolicy(), $template);

        self::assertNotNull($refusal);
        self::assertSame([$code, $name], [$refusal->getCode(), $refusal->subject]);
        self::assertStringStartsWith("[TM_{$code}] ", $refusal->getMessage());
        self::assertStringEndsWith(' not allowed by the security policy', $refusal->getMessage());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aGivenListReplacesTheDefaultOne(): void
    {
        $policy = new DefaultSecurityPolicy(allowedTags: ['include'], allowedFilters: ['raw'], allowedFunctions: ['dump'], allowedMethods: ['name', 'email']);

        self::assertNull(self::refusal($policy, self::using(tags: ['include'], filters: ['raw'], functions: ['dump'], methods: ['email', 'name'])));
        self::assertSame(7033, self::refusal($policy, self::using(tags: ['if']))?->getCode());
        self::assertSame(7032, self::refusal($policy, self::using(filters: ['upper']))?->getCode());
        self::assertSame(7031, self::refusal($policy, self::using(functions: ['max']))?->getCode());
        self::assertSame(7034, self::refusal($policy, self::using(methods: ['name', 'delete']))?->getCode());
    }
}
