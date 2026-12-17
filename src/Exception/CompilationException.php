<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Template\ValueObject\SourcePosition;

/**
 * A template could not be compiled (codes 7010–7019, 7070–7071).
 *
 * Templates are application resources, so compile failures belong to the
 * Configuration family (an edge answers 500). Applications that compile
 * user-authored templates (sandbox mode) should map this family to 422
 * themselves. `$position` locates the failure; TemplateCompiler attaches the
 * template name through withTemplate() before the exception leaves it.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->render('page');
 *     } catch (CompilationException $e) {
 *         $logger->error($e->getMessage(), ['line' => $e->position?->line]);
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — errors pinpoint template and line.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Configuration family; subclasses inherit it.
 *
 * @see \KaririCode\Template\Core\Compiler\TemplateCompiler
 *
 * @api
 */
class CompilationException extends ConfigurationException implements TemplateException
{
    public protected(set) ?SourcePosition $position = null;

    /** Final so that `new static()` in the factories is safe for every subclass. */
    final protected function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function inheritanceRequiresLoader(string $parent): static
    {
        return static::located(code: TmCode::InheritanceRequiresLoader, message: 'Template inheritance requires a Loader', line: 0, subject: $parent);
    }

    public static function circularInheritance(string $chain): static
    {
        return static::located(code: TmCode::CircularInheritance, message: 'Circular template reference detected', line: 0, subject: $chain);
    }

    public static function importFailed(string $template, string $reason): static
    {
        return static::located(code: TmCode::ImportFailed, message: "Cannot import macros ({$reason})", line: 0, subject: $template);
    }

    /**
     * An output inside a JavaScript string, template literal or regular expression: it is
     * written as a JSON literal, whose quotes would close the author's literal (ADR-005).
     * $enclosure is fixed text chosen by the compiler.
     */
    public static function unsafeOutputPosition(string $enclosure, int $line): static
    {
        return static::located(
            code: TmCode::UnsafeOutputPosition,
            message: "Output inside a JavaScript {$enclosure} (values are written as JSON literals; move the output out of it)",
            line: $line,
        );
    }

    /**
     * A runtime include, component or slot outside HTML text: its markup is compiled and
     * escaped for text, which does not protect script, style or attribute values (ADR-005).
     * $construct is fixed text chosen by the compiler.
     */
    public static function markupOutsideText(string $construct, int $line): static
    {
        return static::located(
            code: TmCode::MarkupOutsideText,
            message: "{$construct} outside HTML text (its markup is escaped for text; place it between elements)",
            line: $line,
        );
    }

    /** Copy (same code and subject, original as previous) whose message and position name the failing template. */
    public function withTemplate(string $template): static
    {
        if ($this->position !== null && $this->position->file === $template) {
            return $this;
        }

        $code = TmCode::from($this->getCode());
        $text = substr($this->getMessage(), strlen(sprintf('[%s_%d] ', TmCode::prefix(), $code->value)));

        $copy           = new static(code: $code, message: "{$text} in \"{$template}\"", subject: $this->subject, previous: $this);
        $copy->position = new SourcePosition(file: $template, line: $this->position->line ?? 0, column: $this->position->column ?? 0);

        return $copy;
    }

    protected static function located(TmCode $code, string $message, int $line, ?string $subject = null): static
    {
        $exception           = new static(code: $code, message: $line > 0 ? "{$message} at line {$line}" : $message, subject: $subject);
        $exception->position = new SourcePosition(file: '<template>', line: $line, column: 0);

        return $exception;
    }
}
