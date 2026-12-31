<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\Security\ValueText;
use KaririCode\Template\Enum\EscapeStrategy;

/**
 * Plain-text output (formats `text` and `markdown`): values are cast to
 * string and written verbatim — no escaping is applied or needed.
 *
 * Preconditions: none.
 *
 * Thread-safety: mutable during generate(); use one instance per compilation.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\CodeGenerator\TextCodeGenerator;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Enum\FormatType;
 *
 * $loader = new ArrayLoader(['sms' => 'Order {{ code }} is ready'], FormatType::Text);
 * $php = (new TextCodeGenerator())->generate((new TemplateParser())->parse('{{ code }}'));
 *
 * assert(!str_contains($php, 'htmlspecialchars'));
 * $result = (new TemplateEngine($loader))->render('sms', ['code' => '<A1>']);
 * assert($result->output === 'Order <A1> is ready');   // plain text is not escaped
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — plain-text output without markup semantics.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): output hooks only; control flow lives in AbstractCodeGenerator.
 *
 * References: ADR-004.
 *
 * @see https://www.rfc-editor.org/rfc/rfc2046#section-4.1
 *
 * @api
 */
final class TextCodeGenerator extends AbstractCodeGenerator
{
    #[\Override]
    protected function emitText(string $text): void
    {
        $this->line('echo ' . var_export($text, true) . ';');
    }

    #[\Override]
    protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void
    {
        $this->line('echo ' . ValueText::expression($value) . ';');
    }
}
