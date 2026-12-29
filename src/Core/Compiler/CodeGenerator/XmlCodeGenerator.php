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
 * ENT_XML1, so `&`, `<` and quotes can never corrupt the feed.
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
 * $title = 'Tom & "Jerry"';
 * $__ctx = ['title' => $title];
 * ob_start();
 * eval('?>' . $php);   // the generated file starts with the PHP open tag
 *
 * assert(ob_get_clean() === '<title>Tom &amp; &quot;Jerry&quot;</title>');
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
    private readonly EscapeContextDetector $detector;

    public function __construct(?ExtensionRegistry $extensions = null)
    {
        parent::__construct($extensions);
        $this->detector = EscapeContextDetector::forXml();
    }

    #[\Override]
    protected function beginDocument(): void
    {
        $this->detector->reset();
    }

    #[\Override]
    protected function directiveAt(): ?int
    {
        return $this->detector->directiveAt();
    }

    #[\Override]
    protected function emitText(string $text): void
    {
        $this->detector->process($text);
        $this->line('echo ' . var_export($text, true) . ';');
    }

    #[\Override]
    protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void
    {
        $this->detector->markValueEmitted();

        if ($escape === EscapeStrategy::None) {
            $this->line('echo ' . ValueText::expression($value) . ';');

            return;
        }

        $safe = '\\' . SafeString::class;
        $this->line(
            "echo ((\$__v = {$value}) instanceof {$safe} ? (string) \$__v"
            . ' : htmlspecialchars(' . ValueText::expression('$__v') . ", ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8'));",
        );
    }
}
