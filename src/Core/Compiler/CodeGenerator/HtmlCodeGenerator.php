<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Compiler\CodeGenerator;

use KaririCode\Template\Core\Extension\ExtensionRegistry;
use KaririCode\Template\Core\Security\EscapeContextDetector;
use KaririCode\Template\Core\Security\EscaperService;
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
 * Each branch of a condition, and the body of a loop, is read from the place where the
 * construct stands. Where literal text of a part may or may not have written the start of a
 * URL, the compiled code keeps a flag and checks the scheme of a value only while the flag
 * says so.
 *
 * Preconditions: the parts of a conditional or loop end at the same place of the markup;
 * where they do not, what follows is escaped for one of the places (ADR-005).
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

    /** The variable of the compiled code that tells whether the URL value being written is still at its start; null while the compiler knows. */
    private ?string $startFlag = null;

    /** @var list<array{before: EscapeContextDetector, ends: list<EscapeContextDetector>}> the alternatives being compiled, innermost last */
    private array $alternatives = [];

    /** @var list<array{EscapeContextDetector, string|null, list<array{before: EscapeContextDetector, ends: list<EscapeContextDetector>}>}> the markup around each isolated body being compiled */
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
        $this->startFlag    = null;
        $this->alternatives = [];
        $this->suspended    = [];
    }

    #[\Override]
    protected function enterIsolatedMarkup(): void
    {
        $this->enterCapture();
        $this->detector->reset();
    }

    #[\Override]
    protected function leaveIsolatedMarkup(): void
    {
        $this->leaveCapture();
    }

    #[\Override]
    protected function enterCapture(): void
    {
        $this->suspended[]  = [clone $this->detector, $this->startFlag, $this->alternatives];
        $this->startFlag    = null;
        $this->alternatives = [];

        if ($this->detector->urlStart() === null) {
            $this->detector->assumeUrlStart(true);
        }
    }

    #[\Override]
    protected function leaveCapture(): void
    {
        [$this->detector, $this->startFlag, $this->alternatives] = array_pop($this->suspended) ?? [$this->detector, null, []];
    }

    #[\Override]
    protected function openAlternatives(): void
    {
        if ($this->startFlag === null && $this->detector->urlStart() === true) {
            $this->startFlag = $this->tmp('start');
            $this->line("{$this->startFlag} = true;");
        }

        $this->alternatives[] = ['before' => clone $this->detector, 'ends' => []];
    }

    #[\Override]
    protected function enterAlternative(bool $repeats): void
    {
        $this->detector = clone $this->alternatives[array_key_last($this->alternatives) ?? 0]['before'];

        if ($repeats && $this->startFlag !== null && $this->detector->urlStart() === true) {
            $this->detector->assumeUrlStart(null);
        }
    }

    #[\Override]
    protected function leaveAlternative(): void
    {
        $open = array_pop($this->alternatives) ?? ['before' => $this->detector, 'ends' => []];

        $this->alternatives[] = ['before' => $open['before'], 'ends' => [...$open['ends'], $this->detector]];
    }

    #[\Override]
    protected function closeAlternatives(bool $always): void
    {
        $closed = array_pop($this->alternatives) ?? ['before' => $this->detector, 'ends' => []];
        $ends   = $always ? $closed['ends'] : [...$closed['ends'], $closed['before']];

        $this->detector = $ends === [] ? $closed['before'] : EscapeContextDetector::afterOneOf($closed['before'], $ends);

        if ($this->detector->urlStart() !== null) {
            $this->startFlag = $this->alternatives === [] ? null : $this->startFlag;
        } elseif ($this->startFlag === null) {
            $this->detector->assumeUrlStart(true);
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
        if (in_array($this->detector->currentContext(), [HtmlContext::Text, HtmlContext::HtmlComment], true)) {
            $this->detector->markValueEmitted();

            return;
        }

        throw match ($construct) {
            'Runtime include' => CompilationException::includeOutsideText($line),
            'Component'       => CompilationException::componentOutsideText($line),
            'Slot'            => CompilationException::slotOutsideText($line),
        };
    }

    #[\Override]
    protected function directiveAt(): ?int
    {
        return $this->detector->directiveAt();
    }

    #[\Override]
    protected function emitText(string $text): void
    {
        $before = $this->detector->urlStart();
        $this->detector->process($text);
        $this->line('echo ' . var_export($text, true) . ';');
        $start = $this->detector->urlStart();

        if ($this->startFlag === null || $start === null || $start === $before) {
            return;
        }

        if ($this->alternatives === []) {
            $this->startFlag = null;
        } else {
            $this->line("{$this->startFlag} = " . var_export($start, true) . ';');
        }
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

        $this->line('echo ' . ($escape === EscapeStrategy::None ? ValueText::expression($value) : $this->escaped($value)) . ';');
        $this->detector->markValueEmitted();
    }

    private function escaped(string $value): string
    {
        $context = $this->detector->currentContext();
        $escaped = $this->escaper->phpEscapeExpression($value, $context);

        if ($this->detector->urlStart() !== null) {
            return $escaped;
        }

        $rest = $context === HtmlContext::Url ? HtmlContext::Attribute : HtmlContext::AttrUnquoted;

        return "(({$this->startFlag} ?? true) ? {$escaped} : {$this->escaper->phpEscapeExpression($value, $rest)})";
    }
}
