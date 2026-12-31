<?php

declare(strict_types=1);

namespace KaririCode\Template\Enum;

/**
 * Output formats supported by the compiler — the single source of truth
 * for TemplateCompiler::supportsFormat() and generator selection.
 *
 *   Html, Email      → HtmlCodeGenerator  (context-aware escaping)
 *   Json             → JsonCodeGenerator  (values json_encode'd)
 *   Text, Markdown   → TextCodeGenerator  (no escaping)
 *   Rss, Atom        → XmlCodeGenerator   (ENT_XML1 escaping)
 *
 * Email is plain HTML output: CSS inlining and MJML are out of scope.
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
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Enum\FormatType;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['feed' => '<title>{{ title }}</title>']));
 * $result = $engine->render('feed', ['title' => 'Tea & Coffee'], FormatType::Rss);
 *
 * assert($result->mimeType === 'application/rss+xml');
 * assert($result->output === '<title>Tea &amp; Coffee</title>');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — one grammar, seven output formats.
 *
 * Spec V4.3.3 §10 (Enums, E-003): backed: values arrive from loaders and configuration; unknown ones fail with TM_7003.
 *
 * References: ADR-004; SPEC-001 §2.
 *
 * @see \KaririCode\Template\Core\Compiler\TemplateCompiler
 *
 * @api
 */
enum FormatType: string
{
    case Html     = 'html';
    case Email    = 'email';
    case Json     = 'json';
    case Text     = 'text';
    case Markdown = 'markdown';
    case Rss      = 'rss';
    case Atom     = 'atom';
}
