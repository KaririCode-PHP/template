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
 * compilation (TM_7070), and so does one in the document of a `srcdoc` that
 * stands neither in its text nor in a quoted value of a plain attribute; raw
 * output (`{!! !!}`) is the author's choice.
 * Markup compiled elsewhere (runtime includes, components, slots) is escaped
 * for text, so outside text or a comment it fails compilation (TM_7071);
 * static includes are inlined and follow the context.
 *
 * After branches that end at different places of the markup, an output gets an escaping
 * that is safe at each of them; where there is none, it fails compilation (TM_7070). Where
 * literal text of a part may or may not have written the start of a URL, the compiled code
 * keeps a flag and checks the scheme of a value only while the flag says so.
 *
 * A browser takes the next attribute for a value without quotes that is missing. So where an
 * output, a condition, a loop, a block or a partial may write nothing in its place, the compiled
 * code compares how much was written, and writes `""` for the value when a space follows.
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

    /** @var list<string|null> what follows it and is read when an output needs it: a text, or null for an output */
    private array $unread = [];

    /** The variable of the compiled code that tells whether the URL value being written is still at its start; null while the compiler knows. */
    private ?string $startFlag = null;

    /** The variable of the compiled code that holds how much was in the buffer when a value without quotes started; null before the first one. */
    private ?string $written = null;

    /** @var list<string|null> that variable of each buffer around this one */
    private array $writtenAround = [];

    /** @var list<array{HtmlReading, list<string|null>, string|null}> the first three around each capture being compiled */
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
        $this->inOrder       = new HtmlReading();
        $this->unread        = [];
        $this->startFlag     = null;
        $this->written       = null;
        $this->writtenAround = [];
        $this->suspended     = [];
    }

    #[\Override]
    protected function enterIsolatedMarkup(): void
    {
        parent::enterIsolatedMarkup();
        $this->inOrder = new HtmlReading();
        $this->unread  = [];
    }

    #[\Override]
    protected function enterCapture(): void
    {
        parent::enterCapture();
        $this->suspended[] = [clone $this->inOrder, $this->unread, $this->startFlag];
        $this->startFlag   = null;
        $this->enterBuffer();
    }

    #[\Override]
    protected function leaveCapture(): void
    {
        $this->leaveBuffer();
        parent::leaveCapture();
        [$this->inOrder, $this->unread, $this->startFlag] = array_pop($this->suspended) ?? [$this->inOrder, [], null];
    }

    #[\Override]
    protected function enterBuffer(): void
    {
        $this->writtenAround[] = $this->written;
        $this->written         = null;
        $this->place->here->forgetValueStart();
    }

    #[\Override]
    protected function leaveBuffer(): void
    {
        $this->completeValue();
        $this->place->here->forgetValueStart();

        if ($this->written !== null) {
            $this->line("{$this->written} = null;"); // the buffer of the next round starts empty again
        }

        $this->written = array_pop($this->writtenAround);
    }

    #[\Override]
    protected function allowNothing(): void
    {
        $this->place->here->allowNoValue();
    }

    #[\Override]
    protected function openAlternatives(): void
    {
        $this->closeAmpersand();

        if ($this->startFlag === null && $this->urlStart() === true) {
            $this->startFlag = $this->tmp('start');
            $this->line("{$this->startFlag} = true;");
        }

        $this->allowNothing();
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
    protected function leaveAlternative(?int $loop): void
    {
        if ($loop !== null && !$this->place->start()->mayLackValue()) {
            $this->completeValue(); // the text that starts the next round is compiled already
        }

        if (!$this->closeAmpersand() && $loop !== null) {
            throw CompilationException::outputInReference($loop); // an output may start the next round
        }

        parent::leaveAlternative($loop);
    }

    #[\Override]
    protected function closeAlternatives(?array $unless, int $line): void
    {
        parent::closeAlternatives($unless, $line);

        if ($this->place->here->urlStart() !== null) {
            $this->startFlag = $this->place->isInAlternative() ? $this->startFlag : null;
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
            $this->unread[] = null;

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
        $before = $this->startFlag === null ? null : $this->startsUrl();

        if (strspn($text, " \t\n\r\f") > 0) {
            $this->completeValue();
        }

        $this->place->here->process($text);
        $this->unread[] = $text;
        $this->line('echo ' . var_export($text, true) . ';');
        $this->noteValueStart();

        if ($this->startFlag !== null) {
            $this->updateStartFlag($before);
        }
    }

    /** Whether an output here is at the start of a URL value; null when the flag tells it. Without one no text counts as its start. */
    private function urlStart(): ?bool
    {
        return $this->place->here->urlStart() ?? ($this->startFlag === null ? true : null);
    }

    /** What the flag is to say here. Outside a URL it is true: an output, a macro or a partial may start the next one there. */
    private function startsUrl(): ?bool
    {
        return $this->place->here->isInUrl() ? $this->place->here->urlStart() : true;
    }

    /** @param bool|null $before what startsUrl() was before the last text */
    private function updateStartFlag(?bool $before): void
    {
        $start = $this->startsUrl();

        if ($start === null || ($start === false && $before === false)) {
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

        if ($escape !== EscapeStrategy::None && $this->place->here->isUnsafeInSrcDoc()) {
            throw CompilationException::outputInSrcDoc($line);
        }

        if (!$this->closeAmpersand() && $escape !== EscapeStrategy::None) {
            throw CompilationException::outputInReference($line);
        }

        $escape === EscapeStrategy::None ? $this->emitRaw($value) : $this->line("echo {$this->escaped($value, $line)};");
        $this->place->here->markValueEmitted();
        $this->unread[] = null;
    }

    /** Where an output that follows a `&` of the template does harm, the page gets `&amp;`, which a browser reads as the same `&`. */
    #[\Override]
    protected function closeAmpersand(): bool
    {
        $open = $this->place->here->openReference();

        if ($open === '&') {
            $this->emitText('amp;');
        }

        return $open !== null;
    }

    /** What a raw output writes is not read. With a character that ends a value or starts one, it may start another URL. */
    private function emitRaw(string $value): void
    {
        $text = ValueText::expression($value);

        if ($this->startFlag === null) {
            $this->line("echo {$text};");

            return;
        }

        $raw = $this->tmp('raw');
        $this->line("echo {$raw} = {$text};");
        $this->line("if (strpbrk({$raw}, \"\\\"'>= \\t\\n\\r\\f\") !== false) { {$this->startFlag} = true; }");
    }

    /** Where a value without quotes starts, the compiled code notes how much was written so far. */
    private function noteValueStart(): void
    {
        if ($this->place->here->noteValueStart()) {
            $this->written ??= $this->tmp('written');
            $this->line("{$this->written} = ob_get_length();");
        }
    }

    /** Where the value may be missing, the compiled code writes `""` for it: a browser would take the next attribute for the value. */
    private function completeValue(): void
    {
        if ($this->place->here->mayLackValue()) {
            $this->line("if (ob_get_length() === ({$this->written} ?? null)) { echo '\"\"'; }");
            $this->place->here->completeValue();
        }
    }

    private function escaped(string $value, int $line): string
    {
        $here    = $this->place->here;
        $context = $here->commonContext(preferred: $here->isOnePlace() ? null : $this->contextInOrder()) ?? throw CompilationException::outputInSeveralPlaces($line);
        $value   = $context === HtmlContext::SrcDoc && $here->isValueInSrcDoc() ? ValueText::expression($value) : $value;
        $escaped = $this->escaper->phpEscapeExpression($value, $context);
        $rest    = match ($context) {
            HtmlContext::Url         => HtmlContext::Attribute,
            HtmlContext::UrlUnquoted => HtmlContext::AttrUnquoted,
            default                  => null,
        };

        if ($rest !== null && $here->isInUrlList()) {
            $item = $this->escaper->phpEscapeExpression('$__u', $context);

            return "implode(';', array_map(static fn(string \$__u): string => {$item}, explode(';', " . ValueText::expression($value) . ')))';
        }

        if ($rest === null || $this->urlStart() !== null) {
            return $escaped;
        }

        return "(({$this->startFlag} ?? true) ? {$escaped} : {$this->escaper->phpEscapeExpression($value, $rest)})";
    }

    private function contextInOrder(): HtmlContext
    {
        foreach ($this->unread as $text) {
            $text === null ? $this->inOrder->valueEmitted() : $this->inOrder->read($text);
        }

        $this->unread = [];

        return $this->inOrder->markup->context();
    }
}
