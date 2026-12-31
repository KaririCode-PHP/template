<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Conformance;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Large;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs every KaririCode Specification V4.3.3 rule in Rules as one test case. Rule F05 starts a PHP process for each
 * example, so on a slow machine it needs more than the ten seconds that other tests have.
 */
#[CoversNothing]
#[Large]
final class ArfaConformanceTest extends TestCase
{
    /** @return iterable<string, array{0: string}> */
    public static function rules(): iterable
    {
        foreach (Rules::all() as $id => [$description]) {
            yield "{$id} {$description}" => [$id];
        }
    }

    #[Test]
    #[DataProvider('rules')]
    public function ruleHolds(string $id): void
    {
        [$description, $check] = Rules::all()[$id];
        $violations = $check();

        self::assertSame([], $violations, "{$id} — {$description}:\n  " . implode("\n  ", $violations));
    }
}
