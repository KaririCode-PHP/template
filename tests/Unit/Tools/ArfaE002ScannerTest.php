<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Tools;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The E-002 scanner must agree with the PHP compiler that runs this suite:
 * every fixture is linted with PHP_BINARY and scanned; both verdicts must match.
 */
#[CoversNothing]
final class ArfaE002ScannerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/tools/arfa-e002-scan.php';
    }

    /** @return iterable<string, array{0: string, 1: bool}> code, expected violation */
    public static function fixtures(): iterable
    {
        yield 'Spec §5.2 example: readonly class + get hook' => ['final readonly class EmailAddress { private function __construct(public string $address) {} public static function from(string $a): self { return new self($a); } public string $domain { get => substr(strrchr($this->address, "@"), 1) ?: ""; } }', true];
        yield 'readonly property + get hook'                  => ['final class A { public readonly string $x { get => "a"; } }', true];
        yield 'readonly promoted property + set hook'         => ['final class A { public function __construct(public readonly string $x { set => strtolower($value); }) {} }', true];
        yield 'readonly class + promoted hook'                => ['final readonly class A { public function __construct(public string $x { set => trim($value); }) {} }', true];
        yield 'anonymous readonly class + hook'               => ['function f(): object { return new readonly class { public int $x { get => 1; } }; }', true];
        yield 'trait readonly property + hook'                => ['trait T { public readonly int $x { get => 1; } }', true];
        yield 'methods before a readonly hooked property'     => ['final class B { public function __construct(private string $a) {} public function v(): string { return $this->a; } public readonly string $u { get => strtoupper($this->a); } }', true];
        yield 'KaririCode VO pattern (final class + virtual get)' => ['final class S { public string $k { get => md5($this->c); } public function __construct(public readonly string $c) {} }', false];
        yield 'readonly class without hooks'                  => ['final readonly class M { public string $d; public function __construct(public int $c) { $this->d = (string) $c; $f = static fn() => [1, [2]]; $o = new class { public int $y { get => 2; } }; } }', false];
        yield 'entity with set hook and asymmetric visibility' => ['final class O { public private(set) string $s = "d" { set { $this->s = trim($value); } } public array $i = [1, [2]] { get => $this->i; } }', false];
    }

    #[Test]
    #[DataProvider('fixtures')]
    public function scannerAgreesWithThePhpCompiler(string $code, bool $expected): void
    {
        $source = "<?php\n{$code}\n";
        $file   = (string) tempnam(sys_get_temp_dir(), 'e002');
        file_put_contents($file, $source);

        try {
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $lint, $status);
        } finally {
            unlink($file);
        }

        $compilerRejects = $status !== 0;
        $scannerFlags    = arfaE002ScanCode($source) !== [];

        self::assertSame($expected, $compilerRejects, 'fixture expectation vs. PHP ' . PHP_VERSION . ': ' . implode(' ', $lint));
        self::assertSame($compilerRejects, $scannerFlags, 'scanner vs. compiler');
    }
}
