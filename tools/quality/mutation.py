"""Run a full Infection campaign with a private, immutable-code OPcache."""
from contextlib import contextmanager
import os
from pathlib import Path
import subprocess
import tempfile
import sys


@contextmanager
def mutation_environment(root):
    """Share only immutable bytecode between a campaign's PHP processes."""
    root = Path(root).resolve()
    # Do not force sys_temp_dir: Template tests may override TMPDIR in children.
    with tempfile.TemporaryDirectory(prefix="template-mutation-") as directory:
        private = Path(directory).resolve()
        cache = private / "cache"
        temp = private / "tmp"
        ini = private / "ini"
        for path in (cache, temp, ini):
            path.mkdir()
        blacklist = private / "blacklist.txt"
        excluded = [root / name for name in ("src", "tests", "build")] + [temp]
        blacklist.write_text("".join(f"{path}/*\n" for path in excluded))
        (ini / "99-mutation-opcache.ini").write_text(
            "opcache.enable_cli=1\n"
            "opcache.file_cache=${MUTATION_OPCACHE_DIR}\n"
            "opcache.file_cache_only=1\n"
            "opcache.blacklist_filename=${MUTATION_OPCACHE_BLACKLIST}\n"
            "opcache.optimization_level=0\n"
            "opcache.jit=disable\n"
        )
        env = dict(os.environ)
        env.update(
            PHP_INI_SCAN_DIR=env.get("PHP_INI_SCAN_DIR", "") + os.pathsep + str(ini),
            MUTATION_OPCACHE_DIR=str(cache),
            MUTATION_OPCACHE_BLACKLIST=str(blacklist),
            TMPDIR=str(temp),
        )
        yield env


def check_environment(root, env):
    """Reject an ineffective cache or a temporary directory outside the blacklist."""
    probe = (
        'if (!extension_loaded("Zend OPcache")) { exit(1); } '
        'echo implode("|", [ini_get("opcache.enable_cli"), '
        'ini_get("opcache.file_cache_only"), ini_get("opcache.file_cache"), '
        'ini_get("opcache.blacklist_filename"), ini_get("opcache.optimization_level"), '
        'sys_get_temp_dir()]);'
    )
    expected = "|".join((
        "1", "1", env["MUTATION_OPCACHE_DIR"], env["MUTATION_OPCACHE_BLACKLIST"],
        "0", env["TMPDIR"],
    ))
    result = subprocess.run(
        ["php", "-r", probe], cwd=root, env=env, check=True,
        capture_output=True, text=True,
    )
    if result.stdout != expected:
        raise RuntimeError("Mutation OPcache isolation settings are not effective")


def main():
    root = Path(__file__).resolve().parents[2]
    subprocess.run(
        [sys.executable, str(Path(__file__).with_name("test-mutation-opcache.py"))],
        cwd=root, check=True,
    )
    with mutation_environment(root) as env:
        check_environment(root, env)
        return subprocess.run(
            ["kcode", "--no-docker", "run", "infection", "--threads=max",
             "--only-covering-test-cases", "--no-progress", "--show-mutations=0"],
            cwd=root, env=env,
        ).returncode


if __name__ == "__main__":
    sys.exit(main())
