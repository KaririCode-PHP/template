<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Security\EscapeContextDetector;
use KaririCode\Template\Core\Security\ValueText;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\ValueObject\SafeString;

/**
 * XML output for RSS 2.0 and Atom feeds: values are escaped with
 * ENT_XML1, so `&`, `<` and quotes can never corrupt the feed. A character
 * that no XML document may hold, such as most control characters, becomes
 * U+FFFD: a reader would refuse the whole feed for it.
 *
 * Preconditions: none.
 *
 * Thread-safety: keeps state while generating; one instance per thread.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\CodeGenerator\XmlCodeGenerator;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('<title>{{ title }}</title>');
 * $php = (new XmlCodeGenerator())->generate($ast);
 *
 * assert(str_starts_with($php, '<?php'));
 * assert(str_contains($php, 'ENT_XML1'));
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — XML encoding rules stay inside this adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): output hooks only; control flow lives in AbstractCodeGenerator.
 *
 * References: ADR-004; SPEC-001 §3.
 *
 * @see https://www.w3.org/TR/xml/#syntax
 *
 * @api
 */
final class XmlCodeGenerator extends AbstractCodeGenerator
{
    /** Follows the tags, only to find a directive that would be written as an attribute. */
    private readonly MarkupPlace $place;

    public function __construct(?ExtensionRegistry $extensions = null)
    {
        $this->place = new MarkupPlace(EscapeContextDetector::forXml());
        parent::__construct($extensions, $this->place);
    }

    #[\Override]
    protected function emitText(string $text): void
    {
        $this->place->here->process($text);
        $this->line('echo ' . var_export($text, true) . ';');
    }

    #[\Override]
    protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void
    {
        $this->place->here->markValueEmitted();

        if ($escape === EscapeStrategy::None) {
            $this->line('echo ' . ValueText::expression($value) . ';');

            return;
        }

        $safe = '\\' . SafeString::class;
        $this->line(
            "echo ((\$__v = {$value}) instanceof {$safe} ? (string) \$__v"
            . ' : htmlspecialchars(' . ValueText::expression('$__v') . ", ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8'));",
        );
    }
}
