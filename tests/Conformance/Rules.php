<?php

declare(strict_types=1);

namespace KaririCode\Template\Tests\Conformance;

use ReflectionClass;

/**
 * Executable form of the KaririCode Specification V4.3.3 rules that apply to
 * this package. Each rule returns the list of violations; an empty list is a
 * pass. ArfaConformanceTest runs every rule as a test case and
 * tools/qd-audit.php prints the same results as the compliance report, so
 * the report can never disagree with the gate (Spec V4.3.3 §29, E-006).
 */
final class Rules
{
    public const string ROOT = __DIR__ . '/../..';

    private const string PREFIX = 'KaririCode\\Template\\';

    /** Subsections verified against the V4.3.3 module index; top-level §1–§33 are always valid. */
    private const array SUBSECTIONS = [
        '3.1', '3.2', '5.1', '5.2', '5.3', '5.4', '8.1', '8.2', '8.3', '8.4', '9.1', '9.2',
        '16.3', '19.1', '23.5', '23.7', '29.2', '29.3',
    ];

    /** @var list<array{path: string, code: string, class: string, kind: string, doc: string}>|null */
    private static ?array $sources = null;

    /** @return array<string, array{0: string, 1: \Closure(): list<string>}> */
    public static function all(): array
    {
        return [
            'F01' => ['§25: strict types and PER-CS file header', self::fileHeader(...)],
            'F02' => ['PSR-4: one type per file, FQCN matches path', self::psr4(...)],
            'F03' => ['§17 C1: type summary states a domain role, not a tautology', self::domainRole(...)],
            'F04' => ['§17 C2–C4: Preconditions, Side effects and Example in every type docblock', self::documentationCriteria(...)],
            'F05' => ['§17 C4: every docblock example compiles', self::examplesCompile(...)],
            'F06' => ['§17 C5: cites Spec V4.3.3 and an external @see', self::references(...)],
            'F07' => ['§3/§4: ARFA principles valid for the declared level (E-009)', self::principlesForLevel(...)],
            'F08' => ['§17 C5: Spec citations point to sections that exist in V4.3.3', self::sectionsExist(...)],
            'F09' => ['§18: no `Interface` suffix', self::noInterfaceSuffix(...)],
            'F10' => ['§18: no Manager/Helper/Util names', self::noVagueNames(...)],
            'F11' => ['§18 / E-001: no toArray(), fromArray() or jsonSerialize()', self::noSerializationMethods(...)],
            'F12' => ['§18: no zero-argument get*/set* accessors', self::noAccessors(...)],
            'F13' => ['§18: inheritance depth ≤ 2 inside the component', self::inheritanceDepth(...)],
            'F14' => ['§11 / E-040: no hook on a readonly property', self::noHooksOnReadonly(...)],
            'F15' => ['§5.2 / E-040: hooked value objects keep every backed property readonly', self::alternativeValueObjectForm(...)],
            'F16' => ['§8.4: every exception implements exactly one contract family', self::exceptionFamilies(...)],
            'F17' => ['E-047: exception messages never interpolate rejected values', self::messagesWithoutValues(...)],
            'F18' => ['E-046: `fn(` without a space', self::shortClosureSpacing(...)],
            'F19' => ['§25: section markers are exactly 72 columns', self::sectionMarkers(...)],
            'F20' => ['§25: imports used, sorted, no inline \\KaririCode\\ names', self::imports(...)],
            'F21' => ['§23: no debug output or @author/@package/@license tags', self::noDebugOrLegacyTags(...)],
            'P01' => ['§29.3 G4 / E-044: extra.kariricode declares arfa, asvs and spec', self::composerMetadata(...)],
            'P02' => ['§31: runtime dependencies are PHP, extensions, kariricode/contract, kariricode/exception and PSR interfaces', self::runtimeDependencies(...)],
            'P03' => ['§29/§32: quality tools pinned in devkit.php at the required levels (PHPStan max, Psalm 1, PER-CS)', self::toolLevels(...)],
            'P04' => ['§19/§29/§32: package layout (suites, docs, SECURITY.md, CI, SBOM tool)', self::layout(...)],
            'P05' => ['§32: CI actions pinned by full commit SHA', self::ciPinned(...)],
            'P06' => ['§17/§31: README, CONTRIBUTING error codes, ADR format', self::documentation(...)],
        ];
    }

    // ── Source inventory ─────────────────────────────────────────────────

    /** @return list<array{path: string, code: string, class: string, kind: string, doc: string}> */
    private static function sources(): array
    {
        if (self::$sources !== null) {
            return self::$sources;
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);
        $sources = [];

        foreach ($files as $path) {
            $relative = substr($path, strlen(self::ROOT . '/src/'));
            $class = self::PREFIX . str_replace(['/', '.php'], ['\\', ''], $relative);
            $exists = class_exists($class) || interface_exists($class) || enum_exists($class) || trait_exists($class);
            $reflection = $exists ? new ReflectionClass($class) : null;
            $sources[] = [
                'path' => 'src/' . $relative,
                'code' => (string) file_get_contents($path),
                'class' => $class,
                'kind' => $reflection === null ? 'missing' : ($reflection->isInterface() ? 'interface' : ($reflection->isEnum() ? 'enum' : 'class')),
                'doc' => $reflection === null ? '' : (string) $reflection->getDocComment(),
            ];
        }

        return self::$sources = $sources;
    }

    /**
     * @param \Closure(array{path: string, code: string, class: string, kind: string, doc: string}): list<string> $check
     *
     * @return list<string>
     */
    private static function eachSource(\Closure $check): array
    {
        $failures = [];

        foreach (self::sources() as $source) {
            foreach ($check($source) as $failure) {
                $failures[] = $failure;
            }
        }

        return $failures;
    }

    // ── File rules ───────────────────────────────────────────────────────

    /** @return list<string> */
    private static function fileHeader(): array
    {
        return self::eachSource(static fn(array $s): array => preg_match(
            '/\A<\?php\n\ndeclare\(strict_types=1\);\n\nnamespace [^;]+;\n\n/',
            $s['code'],
        ) === 1 ? [] : [$s['path']]);
    }

    /** @return list<string> */
    private static function psr4(): array
    {
        return self::eachSource(static fn(array $s): array => $s['kind'] === 'missing' ? [$s['path']] : []);
    }

    /** @return list<string> */
    private static function domainRole(): array
    {
        return self::eachSource(static function (array $s): array {
            $summary = trim((string) preg_replace('/^\s*\/?\*+\/?/m', '', strtok($s['doc'], '.') ?: ''));

            return $summary === '' || preg_match('/^(Represents|Gets|Sets|This (class|interface|enum))\b/i', $summary) === 1
                ? [$s['path']]
                : [];
        });
    }

    /** @return list<string> */
    private static function documentationCriteria(): array
    {
        return self::eachSource(static function (array $s): array {
            $missing = array_filter(['Preconditions:', 'Side effects:', 'Example:'], static fn(string $k): bool => !str_contains($s['doc'], $k));

            return $missing === [] ? [] : ["{$s['path']} (" . implode(', ', $missing) . ')'];
        });
    }

    /** @return list<string> */
    private static function examplesCompile(): array
    {
        return self::eachSource(static function (array $s): array {
            // A fenced block, which kcode docs:examples:run also runs, or an indented sketch in an internal type.
            $fenced   = '/Example:\n\s*\*\n\s*\* ```php\n((?:\s*\*(?: (?!```)[^\n]*)?\n)+)\s*\* ```\n/';
            $indented = '/Example:\n\s*\*\n((?:\s*\*(?: {5}[^\n]*)?\n)+)/';
            $doc      = $s['doc'] . "\n";

            if (preg_match($fenced, $doc, $m) !== 1 && preg_match($indented, $doc, $m) !== 1) {
                return ["{$s['path']} (no example)"];
            }

            $snippet = (string) preg_replace('/^\s*\* ?/m', '', rtrim($m[1]));
            $file = (string) tempnam(sys_get_temp_dir(), 'example');
            file_put_contents($file, "<?php\n{$snippet}\n");
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $status);
            unlink($file);

            return $status === 0 ? [] : [$s['path']];
        });
    }

    /** @return list<string> */
    private static function references(): array
    {
        return self::eachSource(static fn(array $s): array => str_contains($s['doc'], 'Spec V4.3.3 §')
            && preg_match('/@see\s+(https?:\/\/\S+|\\\\[A-Z]\S+)/', $s['doc']) === 1 ? [] : [$s['path']]);
    }

    /** @return list<string> */
    private static function principlesForLevel(): array
    {
        $level = (int) (self::composer()['extra']['kariricode']['arfa']['level'] ?? 1);
        $allowed = $level >= 2 ? ['P1', 'P2', 'P3', 'P4', 'P5'] : ['P1', 'P4', 'P5'];

        return self::eachSource(static function (array $s) use ($allowed, $level): array {
            preg_match_all('/ARFA 1\.3 (P[1-5])\b/', $s['doc'], $m);
            $invalid = array_diff($m[1], $allowed);

            return $m[1] === [] || $invalid !== [] ? ["{$s['path']} (" . implode(',', $invalid ?: ['none']) . " at L{$level})"] : [];
        });
    }

    /** @return list<string> */
    private static function sectionsExist(): array
    {
        return self::eachSource(static function (array $s): array {
            preg_match_all('/Spec V4\.3\.3 §(\d+)(?:\.(\d+))?/', $s['code'], $m, PREG_SET_ORDER);
            $bad = [];

            foreach ($m as $ref) {
                $section = (int) $ref[1];
                $sub = isset($ref[2]) ? "{$ref[1]}.{$ref[2]}" : null;

                if ($section < 1 || $section > 33 || ($sub !== null && !in_array($sub, self::SUBSECTIONS, true))) {
                    $bad[] = "{$s['path']} (§" . ($sub ?? $ref[1]) . ')';
                }
            }

            if (str_contains($s['code'], 'Spec V4.0')) {
                $bad[] = "{$s['path']} (stale Spec V4.0 citation)";
            }

            return $bad;
        });
    }

    /** @return list<string> */
    private static function noInterfaceSuffix(): array
    {
        return self::eachSource(static fn(array $s): array => str_ends_with($s['class'], 'Interface') ? [$s['path']] : []);
    }

    /** @return list<string> */
    private static function noVagueNames(): array
    {
        return self::eachSource(static fn(array $s): array => preg_match('/(Manager|Helper|Util|Utils)$/', $s['class']) === 1 ? [$s['path']] : []);
    }

    /** @return list<string> */
    private static function noSerializationMethods(): array
    {
        return self::eachSource(static fn(array $s): array => preg_match('/function\s+(toArray|fromArray|jsonSerialize)\s*\(/', $s['code']) === 1 ? [$s['path']] : []);
    }

    /** @return list<string> */
    private static function noAccessors(): array
    {
        return self::eachSource(static function (array $s): array {
            preg_match_all('/public\s+(?:static\s+)?function\s+((?:get|set)[A-Z]\w*)\(\s*\)/', $s['code'], $m);

            return array_map(static fn(string $method): string => "{$s['path']}::{$method}()", $m[1]);
        });
    }

    /** @return list<string> */
    private static function inheritanceDepth(): array
    {
        return self::eachSource(static function (array $s): array {
            if ($s['kind'] !== 'class') {
                return [];
            }

            $depth = 0;

            for ($parent = get_parent_class($s['class']); $parent !== false; $parent = get_parent_class($parent)) {
                $depth += str_starts_with($parent, self::PREFIX) ? 1 : 0;
            }

            return $depth > 2 ? ["{$s['path']} (depth {$depth})"] : [];
        });
    }

    /** @return list<string> */
    private static function noHooksOnReadonly(): array
    {
        require_once self::ROOT . '/tools/arfa-e002-scan.php';

        return array_map(
            static fn(array $f): string => "{$f['file']}:{$f['line']} {$f['type']}::{$f['property']}",
            arfaE002Scan(self::ROOT . '/src'),
        );
    }

    /** @return list<string> */
    private static function alternativeValueObjectForm(): array
    {
        return self::eachSource(static function (array $s): array {
            if ($s['kind'] !== 'class' || !str_contains($s['path'], 'src/ValueObject/') && !str_contains($s['path'], 'src/Event/')) {
                return [];
            }

            $reflection = new ReflectionClass($s['class']);
            $hooked = array_filter($reflection->getProperties(), static fn(\ReflectionProperty $p): bool => $p->hasHooks());
            $mutable = array_filter(
                $reflection->getProperties(),
                static fn(\ReflectionProperty $p): bool => !$p->isVirtual() && !$p->isReadOnly() && !$p->isStatic(),
            );

            return $hooked !== [] && $mutable !== []
                ? array_values(array_map(static fn(\ReflectionProperty $p): string => "{$s['path']}::\${$p->getName()}", $mutable))
                : [];
        });
    }

    /** @return list<string> */
    private static function exceptionFamilies(): array
    {
        $families = ['Validation', 'NotFound', 'Protocol', 'Configuration', 'ContainerFailure', 'Runtime'];

        return self::eachSource(static function (array $s) use ($families): array {
            if ($s['kind'] !== 'class' || !is_a($s['class'], \Throwable::class, true)) {
                return [];
            }

            $reflection = new ReflectionClass($s['class']);
            $implemented = array_filter($families, static fn(string $f): bool => $reflection->implementsInterface('KaririCode\\Contract\\Exception\\' . $f));

            if ($reflection->isAbstract()) {
                return $reflection->implementsInterface('KaririCode\\Contract\\Exception\\ExceptionInterface') ? [] : ["{$s['path']} (no ExceptionInterface)"];
            }

            return count($implemented) === 1 ? [] : ["{$s['path']} (" . count($implemented) . ' families)'];
        });
    }

    /** @return list<string> */
    private static function messagesWithoutValues(): array
    {
        return self::eachSource(static function (array $s): array {
            if (!str_contains($s['path'], 'src/Exception/')) {
                return [];
            }

            preg_match_all('/(?:make|located)\(\s*\d+,\s*"([^"]*)"/', $s['code'], $m);
            $bad = [];

            foreach ($m[1] as $message) {
                preg_match_all('/\{\$(\w+)/', $message, $vars);

                foreach (array_diff($vars[1], ['detail', 'reason', 'maxDepth']) as $var) {
                    $bad[] = "{$s['path']} (\${$var})";
                }
            }

            return $bad;
        });
    }

    /** @return list<string> */
    private static function shortClosureSpacing(): array
    {
        return self::eachSource(static fn(array $s): array => preg_match('/\bfn \(/', $s['code']) === 1 ? [$s['path']] : []);
    }

    /** @return list<string> */
    private static function sectionMarkers(): array
    {
        return self::eachSource(static function (array $s): array {
            preg_match_all('/^\s*(\/\/ ──.*)$/mu', $s['code'], $m);

            return array_values(array_map(
                static fn(string $marker): string => "{$s['path']} (" . mb_strlen($marker) . ')',
                array_filter($m[1], static fn(string $marker): bool => mb_strlen($marker) !== 72),
            ));
        });
    }

    /** @return list<string> */
    private static function imports(): array
    {
        return self::eachSource(static function (array $s): array {
            preg_match_all('/^use\s+([^;]+?)(?:\s+as\s+(\w+))?;/m', $s['code'], $uses, PREG_SET_ORDER);
            $body = (string) preg_replace('/^use\s+[^;]+;$/m', '', $s['code']);
            $bad = [];
            $names = [];

            foreach ($uses as $use) {
                $names[] = $use[1];
                $short = $use[2] ?? substr($use[1], (int) strrpos('\\' . $use[1], '\\'));

                if (preg_match('/(?<![\w\\\\])' . preg_quote($short, '/') . '(?!\w)/', $body) !== 1) {
                    $bad[] = "{$s['path']} (unused {$use[1]})";
                }
            }

            $sorted = $names;
            usort($sorted, 'strcasecmp');

            if ($sorted !== $names) {
                $bad[] = "{$s['path']} (imports not sorted)";
            }

            foreach (token_get_all($s['code']) as $token) {
                if (is_array($token) && $token[0] === T_NAME_FULLY_QUALIFIED && str_starts_with($token[1], '\\KaririCode\\')) {
                    $bad[] = "{$s['path']} (inline {$token[1]})";
                }
            }

            return $bad;
        });
    }

    /** @return list<string> */
    private static function noDebugOrLegacyTags(): array
    {
        return self::eachSource(static function (array $s): array {
            $code = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $s['code']);
            $debug = preg_match('/\b(var_dump|print_r|var_export\s*\(\s*\$[^,)]*\)\s*;|dd)\s*\(/', $code) === 1 && !str_contains($s['path'], 'CoreExtension');

            return $debug || preg_match('/@(author|package|license)\b/', $s['code']) === 1 ? [$s['path']] : [];
        });
    }

    // ── Package rules ────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function composer(): array
    {
        $data = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true);

        return is_array($data) ? $data : [];
    }

    /** @return list<string> */
    private static function composerMetadata(): array
    {
        $k = self::composer()['extra']['kariricode'] ?? [];
        $failures = [];

        if (($k['arfa']['version'] ?? null) !== '1.3' || !in_array($k['arfa']['level'] ?? null, [1, 2], true)) {
            $failures[] = 'extra.kariricode.arfa {version: "1.3", level: 1|2}';
        }

        if (!isset($k['asvs']['version'], $k['asvs']['level'])) {
            $failures[] = 'extra.kariricode.asvs {version, level}';
        }

        if (($k['spec'] ?? null) !== '4.11.0') {
            $failures[] = 'extra.kariricode.spec = "4.11.0"';
        }

        return $failures;
    }

    /** @return list<string> */
    private static function runtimeDependencies(): array
    {
        $require = array_keys(self::composer()['require'] ?? []);

        return array_values(array_filter(
            $require,
            static fn(string $p): bool => $p !== 'php' && !str_starts_with($p, 'ext-')
                && !in_array($p, ['kariricode/contract', 'kariricode/exception'], true) && !str_starts_with($p, 'psr/'),
        ));
    }

    /** @return list<string> */
    private static function toolLevels(): array
    {
        $failures = [];
        $phpstan = (string) @file_get_contents(self::ROOT . '/phpstan.neon');
        $psalm = (string) @file_get_contents(self::ROOT . '/psalm.xml');
        $fixer = (string) @file_get_contents(self::ROOT . '/.php-cs-fixer.dist.php');
        $devkit = is_file(self::ROOT . '/devkit.php') ? require self::ROOT . '/devkit.php' : [];
        $tools = is_array($devkit) && is_array($devkit['tools'] ?? null) ? $devkit['tools'] : [];

        // KaririCode Devkit installs the tools, each pinned to one version (ADR-010).
        if (!is_array($devkit) || ($devkit['root_configs'] ?? false) !== true) {
            $failures[] = 'devkit.php root_configs';
        }

        foreach (['phpunit', 'phpstan', 'psalm', 'php-cs-fixer', 'infection/infection'] as $tool) {
            if (!is_string($tools[$tool] ?? null) || preg_match('/\A\d+\.\d+\.\d+\z/', $tools[$tool]) !== 1) {
                $failures[] = "devkit.php pins {$tool}";
            }
        }

        // E-099: the admitted DevKit ships the first-party rule, not a vendor tool.
        if (array_key_exists('tomasvotruba/cognitive-complexity', $tools)) {
            $failures[] = 'devkit.php contains the abandoned cognitive complexity package';
        }

        $lock = json_decode((string) file_get_contents(self::ROOT . '/devkit.lock'), true);
        if (!is_array($lock)
            || in_array('tomasvotruba/cognitive-complexity', array_column([...($lock['packages'] ?? []), ...($lock['packages-dev'] ?? [])], 'name'), true)) {
            $failures[] = 'devkit.lock excludes the abandoned cognitive complexity package';
        }

        if (!str_contains($phpstan, '.kcode/cognitive/extension.neon')
            || !is_file(self::ROOT . '/.kcode/cognitive/extension.neon')) {
            $failures[] = 'phpstan.neon loads the first-party cognitive complexity rule';
        }

        if (array_keys(self::composer()['require-dev'] ?? []) !== ['league/commonmark']) {
            $failures[] = 'require-dev holds league/commonmark only';
        }

        if (preg_match('/level:\s*max/', $phpstan) !== 1) {
            $failures[] = 'phpstan.neon level max';
        }

        if (preg_match('/errorLevel="1"/', $psalm) !== 1) {
            $failures[] = 'psalm.xml errorLevel 1';
        }

        if (!str_contains($fixer, '@PER-CS')) {
            $failures[] = '.php-cs-fixer.dist.php PER-CS rule set';
        }

        return $failures;
    }

    /** @return list<string> */
    private static function layout(): array
    {
        $required = [
            'phpunit.xml.dist', 'phpstan.neon', 'psalm.xml', '.php-cs-fixer.dist.php', 'infection.json5', 'devkit.php', 'composer.lock',
            'tests/Unit', 'tests/Integration',
            'tests/Conformance', 'README.md', 'CONTRIBUTING.md', 'CHANGELOG.md', 'LICENSE', 'SECURITY.md', 'docs/README.md',
            'docs/adr', 'docs/spec', 'docs/quality/QD-V433-COMPLIANCE.md', '.github/workflows/ci.yml', 'tools/complexity-baseline.json',
        ];

        return array_values(array_filter($required, static fn(string $p): bool => !file_exists(self::ROOT . '/' . $p)));
    }

    /** @return list<string> */
    private static function ciPinned(): array
    {
        $ci = (string) @file_get_contents(self::ROOT . '/.github/workflows/ci.yml');

        if ($ci === '') {
            return ['.github/workflows/ci.yml missing'];
        }

        preg_match_all('/uses:\s*([^\s#]+)/', $ci, $m);

        return array_values(array_filter($m[1], static fn(string $u): bool => preg_match('/@[0-9a-f]{40}$/', $u) !== 1));
    }

    /** @return list<string> */
    private static function documentation(): array
    {
        $failures = [];
        $readme = (string) @file_get_contents(self::ROOT . '/README.md');
        $contributing = (string) @file_get_contents(self::ROOT . '/CONTRIBUTING.md');

        // The KaririCode README standard: its fixed sections, in this order, around the package's own.
        preg_match_all('/^## (.+)$/m', $readme, $headings);
        $standard = ['Contents', 'Requirements', 'Installation', 'Usage', 'Conformance', 'Development', 'Documentation', 'Security', 'Contributing', 'Changelog', 'License'];

        if (array_values(array_intersect($headings[1], $standard)) !== $standard) {
            $failures[] = 'README: the sections of the KaririCode README standard, in order';
        }

        if (!str_contains($contributing, '7000') || !str_contains($contributing, '7099')) {
            $failures[] = 'CONTRIBUTING: error-code allocation 7000–7099';
        }

        foreach (glob(self::ROOT . '/docs/adr/ADR-*.md') ?: [] as $adr) {
            $text = (string) file_get_contents($adr);

            if (!str_contains($text, 'Walmir Silva <walmir.silva@kariricode.org>') || !str_contains($text, '## ARFA 1.3') || str_contains($text, 'Spec V4.0 §')) {
                $failures[] = basename($adr);
            }
        }

        return $failures;
    }
}
