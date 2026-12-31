<?php

declare(strict_types=1);

namespace KaririCode\Template\Enum;

/**
 * Compiled-template cache behaviour.
 *
 * All strategies use xxh128 keys over content and format (not mtime) for correctness in
 * containerised and CI environments where filesystem mtimes are unreliable.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\EngineOptions;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Enum\CacheStrategy;
 *
 * $loader = new ArrayLoader([
 *     'layout' => 'Store: {% block body %}{% endblock %}',
 *     'order' => '{% extends "layout" %}{% block body %}paid{% endblock %}',
 * ]);
 * $engine = new TemplateEngine($loader, new EngineOptions(cache: CacheStrategy::Smart));
 * $engine->render('order');
 *
 * $loader->set('layout', 'Shop: {% block body %}{% endblock %}');
 *
 * assert($engine->render('order')->output === 'Shop: paid');   // Always would keep "Store:"
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — strategies are immutable enum values.
 *
 * Spec V4.3.3 §10 (Enums, E-003): pure enum for an internal choice.
 *
 * References: ADR-003; SPEC-001 §2.
 *
 * @see \KaririCode\Template\Core\TemplateEngine
 *
 * @api
 */
enum CacheStrategy
{
    case Always;    // Always cache (production default)
    case Never;     // Never cache (development default)
    case Smart;     // Cache with dependency-graph invalidation
}
