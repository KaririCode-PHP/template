<?php

declare(strict_types=1);

/*
 * Prints the KaririCode Specification V4.3.3 conformance report from
 * tests/Conformance/Rules.php, the same rules the PHPUnit conformance suite
 * runs, so the report cannot disagree with the gate (§29, E-006).
 *
 * Usage: php tools/qd-audit.php [--markdown]   (exit 1 when any rule fails)
 */

use KaririCode\Template\Tests\Conformance\Rules;

require dirname(__DIR__) . '/vendor/autoload.php';

$markdown = in_array('--markdown', $argv, true);
$failed = 0;

echo $markdown ? "| ID | Rule | Result |\n|---|---|---|\n" : '';

foreach (Rules::all() as $id => [$rule, $check]) {
    $violations = $check();
    $failed += $violations === [] ? 0 : 1;
    $result = $violations === [] ? 'PASS' : 'FAIL (' . count($violations) . ')';
    echo $markdown ? "| {$id} | {$rule} | {$result} |\n" : sprintf("%-4s %-78s %s\n", $id, $rule, $result);

    if (!$markdown) {
        foreach (array_slice($violations, 0, 20) as $violation) {
            echo "       - {$violation}\n";
        }
    }
}

$total = count(Rules::all());
printf($markdown ? "\n**%d/%d rules pass.**\n" : "\n%d/%d rules pass\n", $total - $failed, $total);

exit($failed === 0 ? 0 : 1);
