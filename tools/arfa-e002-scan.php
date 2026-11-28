<?php

declare(strict_types=1);

/*
 * ARFA 1.3 erratum E-002 scanner.
 *
 * PHP 8.4 rejects property hooks on readonly properties at compile time
 * ("Hooked properties cannot be readonly"), and `readonly class` makes every
 * property readonly. This scanner finds both shapes, token by token, without
 * loading any class — affected files are exactly the ones PHP cannot load.
 *
 * Usage: php tools/arfa-e002-scan.php <dir-or-file> [...]
 * Exit code 0 when nothing is found, 1 otherwise.
 */

/**
 * @return list<array{file: string, line: int, type: string, property: string, reason: string}>
 */
function arfaE002Scan(string ...$paths): array
{
    $findings = [];

    foreach ($paths as $path) {
        $files = is_dir($path)
            ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS))
            : [new SplFileInfo($path)];

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                array_push($findings, ...arfaE002ScanCode((string) file_get_contents($file->getPathname()), $file->getPathname()));
            }
        }
    }

    return $findings;
}

/** @return list<array{file: string, line: int, type: string, property: string, reason: string}> */
function arfaE002ScanCode(string $code, string $file = '<code>'): array
{
    $tokens = array_values(array_filter(
        token_get_all($code),
        static fn(mixed $t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
    ));
    $findings = [];
    $count    = count($tokens);

    for ($i = 0; $i < $count; ++$i) {
        if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_CLASS, T_TRAIT], true)
            || ($i > 0 && is_array($tokens[$i - 1]) && $tokens[$i - 1][0] === T_DOUBLE_COLON)
        ) {
            continue;
        }

        $readonlyType = false;

        for ($j = $i - 1; $j >= 0 && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_FINAL, T_ABSTRACT, T_READONLY], true); --$j) {
            $readonlyType = $readonlyType || $tokens[$j][0] === T_READONLY;
        }

        $name  = is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_STRING ? $tokens[$i + 1][1] : 'class@anonymous';
        $open  = e002Find($tokens, $i, '{');
        $i     = e002ScanBody($tokens, $open, $readonlyType, $name, $file, $findings);
    }

    return $findings;
}

/** Index of the first `$char` at parenthesis depth 0, starting at $from. */
function e002Find(array $tokens, int $from, string $char): int
{
    $depth = 0;

    for ($i = $from, $n = count($tokens); $i < $n; ++$i) {
        $t = $tokens[$i];

        if ($depth === 0 && $t === $char) {
            return $i;
        }

        if ($t === '(') {
            ++$depth;
        } elseif ($t === ')') {
            --$depth;
        }
    }

    return $n;
}

/** Index of the brace matching the `{` at $open. */
function e002Skip(array $tokens, int $open): int
{
    $depth = 0;

    for ($i = $open, $n = count($tokens); $i < $n; ++$i) {
        $t = $tokens[$i];

        if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            ++$depth;
        } elseif ($t === '}' && --$depth === 0) {
            return $i;
        }
    }

    return $n;
}

/** @param list<array{file: string, line: int, type: string, property: string, reason: string}> $findings */
function e002ScanBody(array $tokens, int $open, bool $readonlyType, string $type, string $file, array &$findings): int
{
    $modifiers = [];
    $close     = e002Skip($tokens, $open);

    for ($i = $open + 1; $i < $close; ++$i) {
        $t = $tokens[$i];

        if ($t === ';' || $t === '}') {
            $modifiers = [];

            continue;
        }

        if ($t === '{') {
            $i         = e002Skip($tokens, $i);
            $modifiers = [];

            continue;
        }

        if (!is_array($t)) {
            continue;
        }

        if ($t[0] === T_CONST || $t[0] === T_USE || $t[0] === T_CASE) {
            $end = e002Find($tokens, $i, ';');
            $brace = e002Find($tokens, $i, '{');
            $i = $brace < $end ? e002Skip($tokens, $brace) : $end;
            $modifiers = [];

            continue;
        }

        if ($t[0] === T_FUNCTION) {
            $name   = is_array($tokens[$i + 1] ?? null) ? strtolower((string) $tokens[$i + 1][1]) : '';
            $params = e002Find($tokens, $i, '(');

            if ($name === '__construct') {
                e002ScanPromoted($tokens, $params, $readonlyType, $type, $file, $findings);
            }

            $close2 = e002MatchParen($tokens, $params);
            $body   = e002Find($tokens, $close2 + 1, '{');
            $semi   = e002Find($tokens, $close2 + 1, ';');
            $i      = $body < $semi ? e002Skip($tokens, $body) : $semi;
            $modifiers = [];

            continue;
        }

        if ($t[0] === T_VARIABLE) {
            $next = $i + 1;

            if (($tokens[$next] ?? null) === '=') {
                $next = e002SkipExpression($tokens, $next + 1);
            }

            if (($tokens[$next] ?? null) === '{') {
                $readonly = $readonlyType || in_array(T_READONLY, $modifiers, true);

                if ($readonly) {
                    $findings[] = [
                        'file'     => $file,
                        'line'     => $t[2],
                        'type'     => $type,
                        'property' => $t[1],
                        'reason'   => $readonlyType ? 'hook in readonly class' : 'hook on readonly property',
                    ];
                }

                $i = e002Skip($tokens, $next);
                $modifiers = [];
            }

            continue;
        }

        $modifiers[] = $t[0];
    }

    return $close;
}

/** @param list<array{file: string, line: int, type: string, property: string, reason: string}> $findings */
function e002ScanPromoted(array $tokens, int $open, bool $readonlyType, string $type, string $file, array &$findings): void
{
    $close     = e002MatchParen($tokens, $open);
    $modifiers = [];
    $visibility = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY];

    foreach (['T_PUBLIC_SET', 'T_PROTECTED_SET', 'T_PRIVATE_SET'] as $name) {
        if (defined($name)) {
            $visibility[] = constant($name);
        }
    }

    for ($i = $open + 1; $i < $close; ++$i) {
        $t = $tokens[$i];

        if ($t === ',') {
            $modifiers = [];

            continue;
        }

        if (is_array($t) && in_array($t[0], $visibility, true)) {
            $modifiers[] = $t[0];

            continue;
        }

        if (is_array($t) && $t[0] === T_VARIABLE) {
            $next = $i + 1;

            if (($tokens[$next] ?? null) === '=') {
                $next = e002SkipExpression($tokens, $next + 1, ')');
            }

            $promoted = $modifiers !== [];
            $readonly = in_array(T_READONLY, $modifiers, true) || ($promoted && $readonlyType);

            if (($tokens[$next] ?? null) === '{') {
                if ($promoted && $readonly) {
                    $findings[] = [
                        'file'     => $file,
                        'line'     => $t[2],
                        'type'     => $type,
                        'property' => $t[1],
                        'reason'   => 'hook on readonly promoted property',
                    ];
                }

                $i = e002Skip($tokens, $next);
            }
        }
    }
}

function e002MatchParen(array $tokens, int $open): int
{
    $depth = 0;

    for ($i = $open, $n = count($tokens); $i < $n; ++$i) {
        if ($tokens[$i] === '(') {
            ++$depth;
        } elseif ($tokens[$i] === ')' && --$depth === 0) {
            return $i;
        }
    }

    return $n;
}

/** Skip a default-value expression; stops before `;`, `,`, `{` (hook block) or $stop at depth 0. */
function e002SkipExpression(array $tokens, int $from, string $stop = ';'): int
{
    $depth = 0;

    for ($i = $from, $n = count($tokens); $i < $n; ++$i) {
        $t = $tokens[$i];

        if ($t === '(' || $t === '[') {
            ++$depth;
        } elseif ($t === ')' || $t === ']') {
            if ($depth === 0) {
                return $i;
            }

            --$depth;
        } elseif ($depth === 0 && ($t === ';' || $t === ',' || $t === '{' || $t === $stop)) {
            return $i;
        }
    }

    return $n;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $targets = array_slice($argv, 1);

    if ($targets === []) {
        fwrite(STDERR, "usage: php tools/arfa-e002-scan.php <dir-or-file> [...]\n");
        exit(2);
    }

    $findings = arfaE002Scan(...$targets);

    foreach ($findings as $f) {
        printf("%s:%d  %s::%s  (%s)\n", $f['file'], $f['line'], $f['type'], $f['property'], $f['reason']);
    }

    printf("%d E-002 violation(s) in %s\n", count($findings), implode(', ', $targets));
    exit($findings === [] ? 0 : 1);
}
