<?php

declare(strict_types=1);

/*
 * The workload of the lane template-render, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application renders a page on each
 * request it serves. Devkit passes the number of passes in $argv[1] and counts
 * the instructions of one steady pass. A pass renders 100 times an order
 * list that extends a layout, loops over 20 orders, prints in text and in
 * attributes, calls a filter and a macro and branches on each row; the
 * templates come from memory and compile once, so the lane counts rendering
 * and no file system. It reads every page (E-094), and a run whose count of
 * rows or of page lengths differs from the expected one fails (ADR-012).
 */

use KaririCode\Template\Core\EngineOptions;
use KaririCode\Template\Core\Loader\ArrayLoader;
use KaririCode\Template\Core\TemplateEngine;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// engine, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_RENDERS = 100;
const LANE_ORDERS = 20;

$engine = new TemplateEngine(new ArrayLoader([
    'layouts/base' => '<!doctype html><html><head><title>{% block title %}Shop{% endblock %}</title></head>'
        . '<body><main>{% block content %}{% endblock %}</main></body></html>',
    'macros/money' => '{% macro price(cents) %}R$ {{ (cents / 100)|number_format(2, ",", ".") }}{% endmacro %}',
    'pages/orders' => '{% extends "layouts/base" %}{% import "macros/money" as money %}'
        . '{% block title %}Orders of {{ customer|upper }}{% endblock %}'
        . '{% block content %}<table>{% for order in orders %}'
        . '<tr class="{{ loop.index is odd ? "odd" : "even" }}"><td><a href="/orders/{{ order.id }}" title="{{ order.note }}">{{ order.id }}</a></td>'
        . '<td>{{ money.price(order.cents) }}</td><td>{% if order.paid %}paid{% else %}open{% endif %}</td></tr>'
        . '{% endfor %}</table>{% endblock %}',
]), new EngineOptions());

$orders = [];
for ($i = 1; $i <= LANE_ORDERS; ++$i) {
    $orders[] = ['id' => 1000 + $i, 'note' => "<b>order {$i}</b> & \"notes\"", 'cents' => 1999 * $i, 'paid' => $i % 3 !== 0];
}

$context = ['customer' => 'Ana', 'orders' => $orders];
$expected = strlen($engine->render('pages/orders', $context)->output);

$passes = (int) ($argv[1] ?? 1);
$rows = 0;
$pages = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_RENDERS; ++$i) {
        $output = $engine->render('pages/orders', $context)->output;
        $rows += substr_count($output, '<tr ');
        $pages += strlen($output) === $expected ? 1 : 0;
    }
}

if ($rows !== $passes * LANE_RENDERS * LANE_ORDERS || $pages !== $passes * LANE_RENDERS) {
    fwrite(STDERR, sprintf("The lane read %d of %d rows and %d of %d pages.\n", $rows, $passes * LANE_RENDERS * LANE_ORDERS, $pages, $passes * LANE_RENDERS));
    exit(1);
}
