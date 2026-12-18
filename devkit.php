<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-010). Versions are exact, so
// every run uses the toolchain the gates were last verified with (§32).
// league/commonmark is not a tool: the Markdown filter's tests need it, so it
// stays in require-dev and resolves in the same tree as the runtime.
return [
    // The lane template-render renders an order list that extends a layout,
    // loops, escapes in text and attributes and calls a filter and a macro,
    // 100 times per pass from compiled templates in memory, and `composer
    // perf-cachegrind` fails when it grows more than 1% (§13.4, E-078; ADR-012).
    'performance' => [
        'benchmarks' => [
            'template-render' => ['script' => 'tools/quality/lane-render.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
