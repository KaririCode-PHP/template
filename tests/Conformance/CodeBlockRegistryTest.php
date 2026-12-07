<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Conformance;

use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Template\Exception\TmCode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TmCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-011).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function tmCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(TmCode::class);

        self::assertSame('TM', $table->prefix);
        self::assertSame([7000, 7099], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/template |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/template');
        self::assertMatchesRegularExpression('/\A\| 7000–7099 \| TM \| kariricode\/template \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'loading and configuration' => [7001, 7009],
            'compilation'               => [7010, 7019],
            'rendering'                 => [7020, 7029],
            'security'                  => [7030, 7039],
            'extensions'                => [7040, 7049],
            'components'                => [7050, 7059],
            'cache'                     => [7060, 7069],
            'output escaping'           => [7070, 7079],
        ];

        foreach (TmCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
