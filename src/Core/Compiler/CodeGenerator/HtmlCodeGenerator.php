<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Security\EscapeContextDetector;
use KaririCode\Template\Core\Security\EscaperService;
use KaririCode\Template\Core\Security\HtmlReading;
use KaririCode\Template\Core\Security\ValueText;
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
 * After branches that end at different places of the markup, an output gets an escaping
 * that is safe at each of them; where there is none, it fails compilation (TM_7070). Where
 * literal text of a part may or may not have written the start of a URL, the compiled code
 * keeps a flag and checks the scheme of a value only while the flag says so.
 *
 * Preconditions: the body of a loop ends at the place of the markup where it starts; where
 * it does not, the outputs in it and after it are escaped as if it had one round (ADR-005).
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
    private readonly MarkupPlace $place;
    private readonly EscaperService $escaper;

    /** The markup with every part one after the other, as the template shows it, whether a render writes the part or not. */
    private HtmlReading $inOrder;

    /** The variable of the compiled code that tells whether the URL value being written is still at its start; null while the compiler knows. */
    private ?string $startFlag = null;

    /** @var list<array{HtmlReading, string|null}> those two around each capture being compiled */
    private array $suspended = [];

    public function __construct(?ExtensionRegistry $extensions = null)
    {
        $this->place   = new MarkupPlace(new EscapeContextDetector());
        $this->inOrder = new HtmlReading();
        $this->escaper = new EscaperService();
        parent::__construct($extensions, $this->place);
    }

    #[\Override]
    protected function beginDocument(): void
    {
        parent::beginDocument();
        $this->inOrder   = new HtmlReading();
        $this->startFlag = null;
        $this->suspended = [];
    }

    #[\Override]
    protected function enterIsolatedMarkup(): void
    {
        parent::enterIsolatedMarkup();
        $this->inOrder = new HtmlReading();
    }

    #[\Override]
    protected function enterCapture(): void
    {
        parent::enterCapture();
        $this->suspended[] = [clone $this->inOrder, $this->startFlag];
        $this->startFlag   = null;

        if ($this->place->here->urlStart() === null) {
            $this->place->here->assumeUrlStart(true);
        }
    }

    #[\Override]
    protected function leaveCapture(): void
    {
        parent::leaveCapture();
        [$this->inOrder, $this->startFlag] = array_pop($this->suspended) ?? [$this->inOrder, null];
    }

    #[\Override]
    protected function openAlternatives(): void
    {
        if ($this->startFlag === null && $this->place->here->urlStart() === true) {
            $this->startFlag = $this->tmp('start');
            $this->line("{$this->startFlag} = true;");
        }

        parent::openAlternatives();
    }

    #[\Override]
    protected function enterAlternative(bool $repeats, array $conditions): void
    {
        parent::enterAlternative($repeats, $conditions);

        if ($repeats && $this->startFlag !== null && $this->place->here->urlStart() === true) {
            $this->place->here->assumeUrlStart(null);
        }
    }

    #[\Override]
    protected function closeAlternatives(?array $unless, int $line): void
    {
        parent::closeAlternatives($unless, $line);

        if ($this->place->here->urlStart() !== null) {
            $this->startFlag = $this->place->isInAlternative() ? $this->startFlag : null;
        } elseif ($this->startFlag === null) {
            $this->place->here->assumeUrlStart(true);
        }
    }

    /**
     * Markup compiled elsewhere is escaped for HTML text, so it may only land in text (or a comment).
     *
     * @param 'Runtime include'|'Component'|'Slot' $construct
     */
    #[\Override]
    protected function placeMarkup(string $construct, int $line): void
    {
        if (in_array($this->place->here->currentContext(), [HtmlContext::Text, HtmlContext::HtmlComment], true)) {
            $this->place->here->markValueEmitted();
            $this->inOrder->valueEmitted();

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
        $before = $this->place->here->urlStart();
        $this->place->here->process($text);
        $this->inOrder->read($text);
        $this->line('echo ' . var_export($text, true) . ';');
        $start = $this->place->here->urlStart();

        if ($this->startFlag === null || $start === null || ($start === false && $before === false)) {
            return;
        }

        if ($this->place->isInAlternative()) {
            $this->line("{$this->startFlag} = " . var_export($start, true) . ';');
        } else {
            $this->startFlag = null;
        }
    }

    #[\Override]
    protected function emitOutput(string $value, EscapeStrategy $escape, int $line): void
    {
        $enclosure = $escape === EscapeStrategy::None ? null : $this->place->here->javaScriptEnclosure();

        if ($enclosure !== null) {
            throw match ($enclosure) {
                'string'             => CompilationException::outputInJavaScriptString($line),
                'template literal'   => CompilationException::outputInTemplateLiteral($line),
                'regular expression' => CompilationException::outputInRegularExpression($line),
            };
        }

        $this->line('echo ' . ($escape === EscapeStrategy::None ? ValueText::expression($value) : $this->escaped($value, $line)) . ';');
        $this->place->here->markValueEmitted();
        $this->inOrder->valueEmitted();
    }

    private function escaped(string $value, int $line): string
    {
        $context = $this->place->here->commonContext(preferred: $this->inOrder->markup->context()) ?? throw CompilationException::outputInSeveralPlaces($line);
        $escaped = $this->escaper->phpEscapeExpression($value, $context);
        $rest    = match ($context) {
            HtmlContext::Url         => HtmlContext::Attribute,
            HtmlContext::UrlUnquoted => HtmlContext::AttrUnquoted,
            default                  => null,
        };

        if ($rest === null || $this->place->here->urlStart() !== null) {
            return $escaped;
        }

        return "(({$this->startFlag} ?? true) ? {$escaped} : {$this->escaper->phpEscapeExpression($value, $rest)})";
    }
}
