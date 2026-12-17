<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Enum\EscapeStrategy;

/**
 * Plain-text output (formats `text` and `markdown`): values are cast to
 * string and written verbatim — no escaping is applied or needed.
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $php = (new TextCodeGenerator())->generate($ast);
 *
 * ARFA 1.3 P4: Protocol Agnosticism — plain-text output without markup semantics.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): output hooks only; control flow lives in AbstractCodeGenerator.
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
        $this->line("echo {$value};");
    }
}
