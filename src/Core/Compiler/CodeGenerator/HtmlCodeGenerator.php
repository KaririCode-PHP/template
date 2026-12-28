<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Security\EscapeContextDetector;
use KaririCode\Template\Core\Security\EscaperService;
use KaririCode\Template\Enum\EscapeStrategy;
use KaririCode\Template\Enum\HtmlContext;
use KaririCode\Template\Exception\CompilationException;

/**
 * HTML (and e-mail HTML) output with context-aware escaping (ADR-005).
 *
 * Every literal fragment updates the EscapeContextDetector; every output
 * expression is wrapped with the escaper for the current context (text,
 * attribute, unquoted attribute, script, event handler, style, URL, srcdoc).
 * SafeString values bypass escaping in text context only. An escaped output
 * inside a JavaScript string, template literal or regular expression fails
 * compilation (TM_7070); raw output (`{!! !!}`) is the author's choice.
 * Markup compiled elsewhere (runtime includes, components, slots) is escaped
 * for text, so outside text or a comment it fails compilation (TM_7071);
 * static includes are inlined and follow the context.
 *
 * Preconditions: each branch of a conditional should keep its markup balanced, because
 * contexts are detected over literal text in document order (ADR-005).
 *
 * Thread-safety: mutable during generate(); use one instance per compilation.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Compiler\CodeGenerator\HtmlCodeGenerator;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $ast = (new TemplateParser())->parse('<a title="{{ label }}">{{ label }}</a>');
 * $generator = new HtmlCodeGenerator();
 * $php = $generator->generate($ast);
 *
 * assert(str_contains($php, 'htmlspecialchars'));
 * assert(str_starts_with($php, '<?php'));
 * ```
 *
 * ARFA 1.3 P4: Protocol Agnosticism — HTML encoding decisions stay inside this adapter.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): output hooks only; control flow lives in AbstractCodeGenerator.
 *
 * References: ADR-004; ADR-005.
 *
 * @see https://latte.nette.org/en/safety-first#toc-context-aware-escaping
 *
 * @api
 */
final class HtmlCodeGenerator extends AbstractCodeGenerator
{
    private EscapeContextDetector $detector;
    private readonly EscaperService $escaper;

    /** @var list<EscapeContextDetector> the markup around each isolated body being compiled */
    private array $suspended = [];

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
    protected function enterIsolatedMarkup(): void
    {
        $this->suspended[] = clone $this->detector;
        $this->detector->reset();
    }

    #[\Override]
    protected function leaveIsolatedMarkup(): void
    {
        $this->detector = array_pop($this->suspended) ?? $this->detector;
    }

    /**
     * Markup compiled elsewhere is escaped for HTML text, so it may only land in text (or a comment).
     *
     * @param 'Runtime include'|'Component'|'Slot' $construct
     */
    #[\Override]
    protected function placeMarkup(string $construct, int $line): void
    {
        if (in_array($this->detector->currentContext(), [HtmlContext::Text, HtmlContext::HtmlComment], true)) {
            return;
        }

        throw match ($construct) {
            'Runtime include' => CompilationException::includeOutsideText($line),
            'Component'       => CompilationException::componentOutsideText($line),
            'Slot'            => CompilationException::slotOutsideText($line),
        };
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
        $enclosure = $escape === EscapeStrategy::None ? null : $this->detector->javaScriptEnclosure();

        if ($enclosure !== null) {
            throw match ($enclosure) {
                'string'             => CompilationException::outputInJavaScriptString($line),
                'template literal'   => CompilationException::outputInTemplateLiteral($line),
                'regular expression' => CompilationException::outputInRegularExpression($line),
            };
        }

        $this->line($escape === EscapeStrategy::None
            ? "echo {$value};"
            : 'echo ' . $this->escaper->phpEscapeExpression($value, $this->detector->currentContext()) . ';');
        $this->detector->markValueEmitted();
    }
}
