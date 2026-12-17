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
 * Side effects: none.
 *
 * Example:
 *
 *     $engine->render('feed', $context, FormatType::Rss)->mimeType; // application/rss+xml
 *
 * ARFA 1.3 P4: Protocol Agnosticism — one grammar, seven output formats.
 *
 * Spec V4.3.3 §10 (Enums, E-003): backed: values arrive from loaders and configuration; unknown ones fail with TM_7003.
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
