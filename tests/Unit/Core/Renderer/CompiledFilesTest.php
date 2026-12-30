<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Unit\Core\Renderer;

use KaririCode\Template\Core\Component\ComponentRegistry;
use KaririCode\Template\Core\Renderer\CompiledDirectory;
use KaririCode\Template\Core\Renderer\CompiledFiles;
use KaririCode\Template\Enum\FormatType;
use KaririCode\Template\Exception\CompiledFileException;
use KaririCode\Template\Exception\TmCode;
use KaririCode\Template\ValueObject\CompilationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// ── Unit: CompiledFilesTest ──────────────────────────────────────────
// What the engine writes, what it checks before it runs a file, and the
// directories it refuses (ADR-013).
// ─────────────────────────────────────────────────────────────────────

#[CoversClass(CompiledDirectory::class)]
#[CoversClass(CompiledFiles::class)]
#[CoversClass(CompiledFileException::class)]
final class CompiledFilesTest extends TestCase
{
    /** A private directory of the test, which holds the compiled directory and the bait. */
    private string $root;
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->root      = sys_get_temp_dir() . '/kc-compiled-' . bin2hex(random_bytes(8));
        $this->directory = $this->root . '/compiled';
        mkdir($this->root, 0o700);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($entries as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->root);
    }

    // ── What is written ──────────────────────────────────────────────────

    #[Test]
    public function theDirectoryAndTheFilesArePrivate(): void
    {
        self::assertSame('one', $this->render('one'));

        $files = $this->files();
        self::assertCount(1, $files);
        self::assertSame(0o700, fileperms($this->directory) & 0o777);
        self::assertSame(0o600, fileperms($this->directory . '/' . $files[0]) & 0o777);
        self::assertSame(hash('sha256', (string) file_get_contents($this->directory . '/' . $files[0])) . '.php', $files[0]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theUmaskOpensNoFileToOthers(): void
    {
        $umask = umask(0);

        try {
            $this->render('one');
        } finally {
            umask($umask);
        }

        self::assertSame(0o700, fileperms($this->directory) & 0o777);
        self::assertSame(0o600, fileperms($this->directory . '/' . $this->files()[0]) & 0o777);
    }

    #[Test]
    public function missingParentsAreCreatedAndSeparatorsAtTheEndDoNotMatter(): void
    {
        self::assertSame('one', self::printed(new CompiledFiles(new CompiledDirectory($this->directory . '/a/b//')), self::compiled('one')));
        self::assertCount(1, (array) glob($this->directory . '/a/b/*.php'));
        self::assertSame(0o700, fileperms($this->directory . '/a') & 0o777);
    }

    #[Test]
    public function equalCodeSharesAFileAndDifferentCodeNeverDoes(): void
    {
        self::assertSame(['one', 'one', 'two'], [$this->render('one'), $this->render('one'), $this->render('two')]);
        self::assertCount(2, $this->files());
    }

    #[Test]
    public function theNameOfATemplateDoesNotReachAPath(): void
    {
        $compiled = new CompilationResult(compiledCode: "<?php\necho 'x';", sourceHash: '../../hash', format: FormatType::Html, templateName: '../../escape');

        self::assertSame('x', self::printed($this->store(), $compiled));
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\.php\z/', $this->files()[0]);
        self::assertSame(['compiled'], array_values(array_diff((array) scandir($this->root), ['.', '..'])));
    }

    #[Test]
    public function linesAreThoseOfTheCompiledCode(): void
    {
        $compiled = self::compiled(code: "<?php\n\nthrow new \\LogicException('line 3');");

        try {
            self::printed($this->store(), $compiled);
            self::fail('The compiled code throws.');
        } catch (\LogicException $exception) {
            self::assertSame(3, $exception->getLine());
        }
    }

    #[Test]
    public function aTemplateIsIncludedOnceForEachCompilation(): void
    {
        $store    = $this->store();
        $compiled = self::compiled('one');
        $template = $store->template($compiled);
        unlink($this->directory . '/' . $this->files()[0]);

        self::assertSame($template, $store->template($compiled));
        self::assertSame([], $this->files());

        self::assertSame('one', self::printed($store, self::compiled('one')));
        self::assertCount(1, $this->files());
    }

    // ── Files that are not run ───────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aChangedFileIsWrittenAgainAndNeverRun(): void
    {
        $this->render('one');
        $path     = $this->directory . '/' . $this->files()[0];
        $original = (string) file_get_contents($path);
        file_put_contents($path, '<?php file_put_contents(' . var_export($this->root . '/ran', true) . ", ''); return static fn() => print 'changed';");

        self::assertSame('one', $this->render('one'));
        self::assertFileDoesNotExist($this->root . '/ran');
        self::assertStringEqualsFile($path, $original);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFileThatOthersCanWriteIsReplaced(): void
    {
        $this->render('one');
        $path = $this->directory . '/' . $this->files()[0];

        foreach ([0o620, 0o602] as $mode) {
            chmod($path, $mode);
            $inode = $this->inode($path);

            self::assertSame('one', $this->render('one'));
            self::assertSame(0o600, fileperms($path) & 0o777);
            self::assertNotSame($inode, $this->inode($path));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLinkInPlaceOfAFileIsReplacedAndItsTargetKept(): void
    {
        $this->render('one');
        $path = $this->directory . '/' . $this->files()[0];
        rename($path, $this->root . '/target.php');
        symlink($this->root . '/target.php', $path);
        $target = (string) file_get_contents($path);

        self::assertSame('one', $this->render('one'));
        self::assertFalse(is_link($path));
        self::assertStringEqualsFile($this->root . '/target.php', $target);
    }

    // ── Directories that are refused ─────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aLinkedDirectoryIsRefusedAlsoWithASeparatorAtTheEnd(): void
    {
        mkdir($this->root . '/target', 0o700);
        symlink($this->root . '/target', $this->directory);
        $message = '[TM_7061] Compiled templates cannot be stored (their directory is a symbolic link)';

        $this->assertRefused($message, $this->directory);
        $this->assertRefused($message, $this->directory . '/');
        self::assertSame([], glob($this->root . '/target/*'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLinkToNothingIsRefusedAndItsTargetIsNotCreated(): void
    {
        symlink($this->root . '/target', $this->directory);

        $this->assertRefused('[TM_7061] Compiled templates cannot be stored (their directory is a symbolic link)', $this->directory);
        self::assertDirectoryDoesNotExist($this->root . '/target');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDirectoryOfAnotherUserIsRefused(): void
    {
        $directory = '/usr';

        if (fileowner($directory) === fileowner($this->root)) {
            // The tests run as root, who can give a directory away.
            $directory = $this->directory;
            mkdir($directory, 0o700);
            chown($directory, 65534);
        }

        $this->assertRefused('[TM_7061] Compiled templates cannot be stored (their directory belongs to another user)', $directory);
    }

    /** @return iterable<string, array{int}> */
    public static function modesOpenToOthers(): iterable
    {
        yield 'group' => [0o720];
        yield 'others' => [0o702];
        yield 'group and others' => [0o777];
        yield 'others, with the sticky bit' => [0o1777];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('modesOpenToOthers')]
    public function aDirectoryThatOthersCanWriteIsRefused(int $mode): void
    {
        mkdir($this->directory);
        chmod($this->directory, $mode);

        $this->assertRefused('[TM_7061] Compiled templates cannot be stored (their directory is writable by group or others)', $this->directory);
        self::assertSame([], $this->files());
    }

    #[Test]
    #[Group('fail-closed')]
    public function theDirectoryIsCheckedAgainForTheNextTemplate(): void
    {
        $store = $this->store();
        self::assertSame('one', self::printed($store, self::compiled('one')));
        chmod($this->directory, 0o777);

        $this->expectExceptionObject(CompiledFileException::directoryWritableByOthers($this->directory));
        $store->template(self::compiled('two'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPathThatIsNoDirectoryIsRefused(): void
    {
        $message = '[TM_7061] Compiled templates cannot be stored (their directory does not exist and cannot be created)';
        touch($this->root . '/file');

        $this->assertRefused($message, $this->root . '/file');
        $this->assertRefused($message, $this->root . '/file/below');
        $this->assertRefused($message, '');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDirectoryWithoutWritePermissionStopsTheTemplate(): void
    {
        mkdir($this->directory, 0o500);

        if (is_writable($this->directory)) {
            self::markTestSkipped('root writes to any directory');
        }

        $this->assertRefused('[TM_7061] Compiled templates cannot be stored (writing a file to their directory failed)', $this->directory);
    }

    /** PHP writes a temporary file elsewhere when it cannot write it to the directory it was given. */
    #[Test]
    #[Group('fail-closed')]
    public function aFileThatIsNotWrittenLeavesNothingInTheTemporaryDirectory(): void
    {
        mkdir($this->directory, 0o500);
        mkdir($this->root . '/temporary', 0o700);

        if (is_writable($this->directory)) {
            self::markTestSkipped('root writes to any directory');
        }

        $output = $this->otherProcess(
            temporary: $this->root . '/temporary',
            code: 'try { (new ' . CompiledFiles::class . '(new ' . CompiledDirectory::class . '(' . var_export($this->directory, true) . ')))->template(new ' . CompilationResult::class . '("<?php", "", ' . FormatType::class . '::Html)); }'
                . ' catch (' . CompiledFileException::class . ' $exception) { echo $exception->getMessage(); }',
        );

        self::assertSame(['[TM_7061] Compiled templates cannot be stored (writing a file to their directory failed)'], $output);
        self::assertSame([], glob($this->root . '/temporary/*'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFileThatCannotBePutInPlaceStopsTheTemplateAndLeavesNothing(): void
    {
        $this->render('one');
        $path = $this->directory . '/' . $this->files()[0];
        unlink($path);
        mkdir($path);

        $this->assertRefused('[TM_7061] Compiled templates cannot be stored (writing a file to their directory failed)', $this->directory);
        self::assertSame([basename($path)], $this->files());
    }

    // ── The private directory ────────────────────────────────────────────

    /** @return iterable<string, array{string}> */
    public static function installations(): iterable
    {
        yield 'with ext-posix' => [''];
        yield 'without it' => ['-d disable_functions=posix_geteuid'];
    }

    #[Test]
    #[DataProvider('installations')]
    public function withoutAConfiguredDirectoryTheUserHasAPrivateOne(string $options): void
    {
        $output    = $this->otherProcess(temporary: $this->root, code: 'echo (new ' . CompiledDirectory::class . '())->path();', options: $options);
        $directory = $this->root . '/kariricode-template-' . fileowner($this->root);

        self::assertSame([realpath($directory)], $output);
        self::assertSame(0o700, fileperms($directory) & 0o777);
    }

    // ── Old files ────────────────────────────────────────────────────────

    #[Test]
    public function writingAFileRemovesTheOldestOfTooMany(): void
    {
        mkdir($this->directory, 0o700);
        touch($this->directory . '/keep.php', 1);
        touch($this->directory . '/' . str_repeat('a', 64) . '.php.bak', 1);
        touch($this->directory . '/kc-template-aB3xYz', 1);

        for ($i = 1; $i <= 4094; ++$i) {
            touch($this->directory . '/' . hash('sha256', (string) $i) . '.php', 1000 + $i);
        }

        $this->render('one');
        self::assertCount(4096 + 2, $this->files(), '4,096 files are not too many');

        $this->render('two');
        $files = $this->files();
        self::assertCount(2048 + 2, $files);
        self::assertContains('keep.php', $files);
        self::assertContains(str_repeat('a', 64) . '.php.bak', $files);
        self::assertNotContains('kc-template-aB3xYz', $files);
        self::assertNotContains(hash('sha256', '2048') . '.php', $files);
        self::assertContains(hash('sha256', '2049') . '.php', $files);
        self::assertContains(hash('sha256', '4094') . '.php', $files);
    }

    #[Test]
    public function filesOfTheLastMinuteStay(): void
    {
        mkdir($this->directory, 0o700);
        $now = time();

        for ($i = 1; $i <= 4096; ++$i) {
            touch($this->directory . '/' . hash('sha256', (string) $i) . '.php', $i <= 3 ? $now - 70 : $now - 40);
        }

        $this->render('one');

        self::assertCount(4097 - 3, $this->files());
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function assertRefused(string $message, string $directory): void
    {
        try {
            (new CompiledFiles(new CompiledDirectory($directory)))->template(self::compiled('one'));
            self::fail("{$directory} was accepted.");
        } catch (CompiledFileException $exception) {
            self::assertSame($message, $exception->getMessage());
            self::assertSame(TmCode::CompiledFileRefused, $exception->errorCode);
            self::assertSame(rtrim($directory, '/'), $exception->subject);
        }
    }

    /** @return list<string> what $code prints in a process of its own, with $temporary as the temporary directory */
    private function otherProcess(string $temporary, string $code, string $options = ''): array
    {
        $code = 'require ' . var_export(dirname(__DIR__, 4) . '/vendor/autoload.php', true) . "; {$code}";
        exec('TMPDIR=' . escapeshellarg($temporary) . ' ' . escapeshellarg(PHP_BINARY) . " {$options} -r " . escapeshellarg($code) . ' 2>/dev/null', $output);

        return $output;
    }

    private function store(): CompiledFiles
    {
        return new CompiledFiles(new CompiledDirectory($this->directory));
    }

    /** The output of a template that prints $text, through a store that knows no file yet. */
    private function render(string $text): string
    {
        return self::printed($this->store(), self::compiled($text));
    }

    private static function compiled(string $text = '', ?string $code = null): CompilationResult
    {
        return new CompilationResult(compiledCode: $code ?? "<?php\necho " . var_export($text, true) . ";\n", sourceHash: '', format: FormatType::Html);
    }

    private static function printed(CompiledFiles $store, CompilationResult $compiled): string
    {
        $nothing = static fn(): null => null;
        ob_start();

        try {
            $store->template($compiled)([], [], [], [], new ComponentRegistry(), $nothing, $nothing);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function inode(string $path): int
    {
        clearstatcache();

        return (int) fileinode($path);
    }

    /** @return list<string> the names in the compiled directory */
    private function files(): array
    {
        clearstatcache();

        return array_values(array_diff((array) scandir($this->directory), ['.', '..']));
    }
}
