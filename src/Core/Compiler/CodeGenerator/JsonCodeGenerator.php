<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\Security\JsonLiteral;
use KaririCode\Template\Core\Security\ValueText;
use KaririCode\Template\Enum\EscapeStrategy;

/**
 * JSON output: literal text is the JSON skeleton, `{{ expr }}` emits a JSON
 * value (`json_encode`), `{!! expr !!}` emits pre-encoded JSON verbatim.
 *
 *   {"user": {{ user.name }}, "tags": {{ tags }}}  →  {"user":"Ana","tags":["a","b"]}
 *
 * Preconditions: structural JSON (separators, brackets) must be literal text or {!! !!};
 * {{ }} always emits a JSON value.
 *
 * Thread-safety: mutable during generate(); use one instance per compilation.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\CodeGenerator\JsonCodeGenerator;
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Enum\FormatType;
 *
 * $loader = new ArrayLoader(['order' => '{"customer": {{ name }}}'], FormatType::Json);
 * $engine = new TemplateEngine($loader);
 * $php = (new JsonCodeGenerator())->generate((new TemplateParser())->parse('{{ name }}'));
 *
 * assert(str_contains($php, 'json_encode'));
 * assert($engine->render('order', ['name' => 'Ana "A"'])->output === '{"customer": "Ana \"A\""}');
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — JSON encoding rules stay inside this adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): output hooks only; control flow lives in AbstractCodeGenerator.
 *
 * References: ADR-004.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8259
 *
 * @api
 */
final class JsonCodeGenerator extends AbstractCodeGenerator
{
    #[\Override]
    protected function emitText(string $text): void
    {
        $this->line('echo ' . var_export($text, true) . ';');
    }

    #[\Override]
    protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void
    {
        $this->line($escape === EscapeStrategy::None
            ? 'echo ' . ValueText::expression($value) . ';'
            : 'echo ' . JsonLiteral::expression(
                value: $value,
                flags: 'JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION',
            ) . ';');
    }
}
