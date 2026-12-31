"""Regression checks for isolated mutation bytecode reuse (ADR-015)."""
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
import os
from pathlib import Path
import subprocess
import tempfile
import time
import unittest
import sys

sys.dont_write_bytecode = True

from mutation import check_environment, mutation_environment

OLD = time.time() - 3600

INTERCEPTOR = r'''<?php
final class Interceptor
{
    public static string $original = '';
    public static string $mutant = '';
    /** @var resource|null */
    public $context;
    /** @var resource|null */
    private $handle;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        stream_wrapper_restore('file');
        try {
            $this->handle = fopen($path === self::$original ? self::$mutant : $path, $mode);
        } finally {
            stream_wrapper_unregister('file');
            stream_wrapper_register('file', self::class);
        }
        return $this->handle !== false;
    }

    public function stream_read(int $count): string|false { return fread($this->handle, $count); }
    public function stream_eof(): bool { return feof($this->handle); }
    public function stream_close(): void { fclose($this->handle); }
    public function stream_stat(): array|false { return fstat($this->handle); }
    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool { return false; }

    public function url_stat(string $path, int $flags): array|false
    {
        stream_wrapper_restore('file');
        try {
            $target = $path === self::$original ? self::$mutant : $path;
            return ($flags & STREAM_URL_STAT_QUIET) !== 0 ? @stat($target) : stat($target);
        } finally {
            stream_wrapper_unregister('file');
            stream_wrapper_register('file', self::class);
        }
    }
}
Interceptor::$original = $argv[1];
Interceptor::$mutant = $argv[2];
stream_wrapper_unregister('file');
stream_wrapper_register('file', Interceptor::class);
'''

class MutationOpcacheTest(unittest.TestCase):
    def setUp(self):
        self.stack = ExitStack()
        self.addCleanup(self.stack.close)
        self.root = Path(self.stack.enter_context(tempfile.TemporaryDirectory()))
        self.write(self.root / "vendor/Helper.php", '<?php return "helper";\n')
        self.write(self.root / "src/Subject.php", '<?php return "original";\n')
        self.write(self.root / "tests/Fixture.php", '<?php return "fixture";\n')
        self.write(self.root / "build/interceptor.php", INTERCEPTOR)
        self.env = self.stack.enter_context(mutation_environment(self.root))

    def write(self, path, content):
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content)
        # Avoid a false negative from OPcache's file-update protection.
        os.utime(path, (OLD, OLD))
        return path

    def php(self, code, *args):
        result = subprocess.run(
            ["php", "-r", code, "--", *map(str, args)], cwd=self.root,
            env=self.env, capture_output=True, text=True,
        )
        self.assertEqual(result.returncode, 0, result.stderr)
        return result.stdout

    def cached(self):
        return sorted(str(p) for p in Path(self.env["MUTATION_OPCACHE_DIR"]).rglob("*.bin"))

    def test_effective_settings(self):
        check_environment(self.root, self.env)

    def test_mutant_and_generated_files_are_never_cached(self):
        subject = self.root / "src/Subject.php"
        driver = 'require $argv[1]; Interceptor::$original = $argv[2]; Interceptor::$mutant = $argv[3]; echo require $argv[2];'
        # Warm the immutable helper to prove that caching is actually active.
        self.assertEqual("helper", self.php('echo require $argv[1];', "vendor/Helper.php"))
        self.assertEqual("fixture", self.php('echo require $argv[1];', "tests/Fixture.php"))
        for index in (1, 2, 3, 2, 1):
            variant = self.write(self.root / f"build/mutant-{index}.php",
                                 f'<?php return "mutant {index}";\n')
            self.assertEqual(f"mutant {index}", self.php(driver, "build/interceptor.php", subject, variant))
            compiled = self.write(Path(self.env["TMPDIR"]) / "compiled.php",
                                  f'<?php return "compiled {index}";\n')
            self.assertEqual(f"compiled {index}", self.php('echo require $argv[1];', compiled))
        self.assertEqual("original", self.php('echo require $argv[1];', subject))
        cached = self.cached()
        self.assertTrue(any(p.endswith("/vendor/Helper.php.bin") for p in cached), cached)
        for path in ("src/Subject.php", "tests/Fixture.php", "build/interceptor.php", "compiled.php"):
            self.assertFalse(any(p.endswith(path + ".bin") for p in cached), cached)

    def test_concurrent_campaigns_are_private(self):
        def run(_):
            with mutation_environment(self.root) as env:
                check_environment(self.root, env)
                self.assertEqual(0o700, Path(env["TMPDIR"]).parent.stat().st_mode & 0o777)
                return tuple(env[k] for k in ("MUTATION_OPCACHE_DIR", "MUTATION_OPCACHE_BLACKLIST", "TMPDIR"))
        with ThreadPoolExecutor(max_workers=4) as pool:
            campaigns = list(pool.map(run, range(4)))
        for field in zip(*campaigns):
            self.assertEqual(4, len(set(field)))
            self.assertTrue(all(not Path(p).exists() for p in field))


if __name__ == "__main__":
    unittest.main()

