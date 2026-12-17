<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\ValueObject\SafeString;

/**
 * XML output for RSS 2.0 and Atom feeds: values are escaped with
 * ENT_XML1, so `&`, `<` and quotes can never corrupt the feed.
 *
 * Preconditions: none.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $php = (new XmlCodeGenerator())->generate($ast); // ENT_XML1-escaped output
 *
 * ARFA 1.3 P4: Protocol Agnosticism — XML encoding rules stay inside this adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): output hooks only; control flow lives in AbstractCodeGenerator.
 *
 * @see https://www.w3.org/TR/xml/#syntax
 *
 * @api
 */
final class XmlCodeGenerator extends AbstractCodeGenerator
{
    #[\Override]
    protected function emitText(string $text): void
    {
        $this->line('echo ' . var_export($text, true) . ';');
    }

    #[\Override]
    protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void
    {
        if ($escape === EscapeStrategy::None) {
            $this->line("echo {$value};");

            return;
        }

        $safe = '\\' . SafeString::class;
        $this->line(
            "echo ((\$__v = {$value}) instanceof {$safe} ? (string) \$__v"
            . " : htmlspecialchars((string) \$__v, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8'));",
        );
    }
}
