<?php

declare(strict_types=1);

namespace KaririCode\Template\Compiler\CodeGenerator;

use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Extension\ExtensionRegistry;
use KaririCode\Template\Security\EscapeContextDetector;
use KaririCode\Template\Security\EscaperService;

/**
 * HTML (and e-mail HTML) output with context-aware escaping (ADR-005).
 *
 * Every literal fragment updates the EscapeContextDetector; every output
 * expression is wrapped with the escaper for the current context (text,
 * attribute, unquoted attribute, script, style, URL). SafeString values
 * bypass escaping in text context only.
 *
 * Preconditions: each branch of a conditional should keep its markup balanced, because
 * contexts are detected over literal text in document order (ADR-005).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $php = (new HtmlCodeGenerator($extensions))->generate($ast); // context-escaped echo statements
 *
 * ARFA 1.3 P4: Protocol Agnosticism — HTML encoding decisions stay inside this adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): output hooks only; control flow lives in AbstractCodeGenerator.
 *
 * @see https://latte.nette.org/en/safety-first#toc-context-aware-escaping
 */
final class HtmlCodeGenerator extends AbstractCodeGenerator
{
    private readonly EscapeContextDetector $detector;
    private readonly EscaperService $escaper;

    public function __construct(?ExtensionRegistry $extensions = null)
    {
        parent::__construct($extensions);
        $this->detector = new EscapeContextDetector();
        $this->escaper  = new EscaperService();
    }

    #[\Override]
    protected function beginDocument(): void
    {
        $this->detector->reset();
    }

    #[\Override]
    protected function isolateMarkup(): void
    {
        $this->detector->reset();
    }

    #[\Override]
    protected function emitText(string $text): void
    {
        $this->detector->process($text);
        $this->line('echo ' . var_export($text, true) . ';');
    }

    #[\Override]
    protected function emitOutput(string $value, EscapeStrategy $escape): void
    {
        $this->line($escape === EscapeStrategy::None
            ? "echo {$value};"
            : 'echo ' . $this->escaper->phpEscapeExpression($value, $this->detector->currentContext()) . ';');
        $this->detector->markValueEmitted();
    }
}
