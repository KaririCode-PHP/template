<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Template\ValueObject\SourcePosition;

/**
 * A template could not be compiled (codes 7010–7019).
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
 * @see \KaririCode\Template\Compiler\TemplateCompiler
 */
class CompilationException extends TemplateException implements Configuration
{
    public protected(set) ?SourcePosition $position = null;

    public static function inheritanceRequiresLoader(string $parent): static
    {
        return static::located(7015, 'Template inheritance requires a Loader', 0, $parent);
    }

    public static function circularInheritance(string $chain): static
    {
        return static::located(7016, 'Circular template reference detected', 0, $chain);
    }

    public static function importFailed(string $template, string $reason): static
    {
        return static::located(7019, "Cannot import macros ({$reason})", 0, $template);
    }

    /** Copy (same code and subject, original as previous) whose message and position name the failing template. */
    public function withTemplate(string $template): static
    {
        if ($this->position !== null && $this->position->file === $template) {
            return $this;
        }

        /** @var static $copy Psalm types `new static` from the parent's final constructor */
        $copy           = new static($this->getMessage() . " in \"{$template}\"", $this->getCode(), $this);
        $copy->subject  = $this->subject;
        $copy->position = new SourcePosition($template, $this->position->line ?? 0, $this->position->column ?? 0);

        return $copy;
    }

    protected static function located(int $code, string $message, int $line, ?string $subject = null): static
    {
        /** @var static $exception */
        $exception = static::make($code, $line > 0 ? "{$message} at line {$line}" : $message, $subject);
        $exception->position = new SourcePosition('<template>', $line, 0);

        return $exception;
    }
}
