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
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Loader\ArrayLoader;
 * use KaririCode\Template\Core\TemplateEngine;
 * use KaririCode\Template\Exception\CompilationException;
 * use KaririCode\Template\Exception\TmCode;
 *
 * $engine = new TemplateEngine(new ArrayLoader([
 *     'page' => '<script>let name = "{{ name }}";</script>',
 * ]));
 *
 * try {
 *     $engine->render('page', ['name' => 'Ana']);
 * } catch (CompilationException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused) && $refused->errorCode === TmCode::UnsafeOutputPosition);
 * assert($refused->position?->file === 'page' && $refused->position->line === 1);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — errors pinpoint template and line.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Configuration family; subclasses inherit it.
 *
 * References: ADR-005; ADR-011; SPEC-001 §6.
 *
 * @see \KaririCode\Template\Core\Compiler\TemplateCompiler
 *
 * @api
 */
class CompilationException extends ConfigurationException implements TemplateException
{
    public protected(set) ?SourcePosition $position = null;

    /**
     * @deprecated 5.1.0 Private in 7.0.0, when TokenizationException and SyntaxException stop extending it; build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    final protected function __construct(TmCode $code, string $message, public readonly ?string $subject = null, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function inheritanceRequiresLoader(string $parent): static
    {
        $exception = new static(code: TmCode::InheritanceRequiresLoader, message: 'Template inheritance requires a Loader', subject: $parent);
        $exception->position = self::position(0);

        return $exception;
    }

    public static function circularInheritance(string $chain): static
    {
        $exception = new static(code: TmCode::CircularInheritance, message: 'Circular template reference detected', subject: $chain);
        $exception->position = self::position(0);

        return $exception;
    }

    public static function importNeedsCompiler(string $template): static
    {
        $exception = new static(code: TmCode::ImportFailed, message: 'Cannot import macros (imports must be resolved by TemplateCompiler (Loader required))', subject: $template);
        $exception->position = self::position(0);

        return $exception;
    }

    public static function importNeedsLoader(string $template): static
    {
        $exception = new static(code: TmCode::ImportFailed, message: 'Cannot import macros (imports require a Loader)', subject: $template);
        $exception->position = self::position(0);

        return $exception;
    }

    public static function importedMacroMissing(string $template): static
    {
        $exception = new static(code: TmCode::ImportFailed, message: 'Cannot import macros (a requested macro is not defined)', subject: $template);
        $exception->position = self::position(0);

        return $exception;
    }

    public static function outputInJavaScriptString(int $line): static
    {
        $exception = new static(code: TmCode::UnsafeOutputPosition, message: self::at(message: 'Output inside a JavaScript string (values are written as JSON literals; move the output out of it)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function outputInTemplateLiteral(int $line): static
    {
        $exception = new static(code: TmCode::UnsafeOutputPosition, message: self::at(message: 'Output inside a JavaScript template literal (values are written as JSON literals; move the output out of it)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function outputInRegularExpression(int $line): static
    {
        $exception = new static(code: TmCode::UnsafeOutputPosition, message: self::at(message: 'Output inside a JavaScript regular expression (values are written as JSON literals; move the output out of it)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function outputInSrcDoc(int $line): static
    {
        $exception = new static(code: TmCode::UnsafeOutputPosition, message: self::at(message: 'Output inside srcdoc, but neither in the text of its document nor in a quoted value of a plain attribute (no escaping is safe there; load the document with src, or move the output into its text)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function outputInReference(int $line): static
    {
        $exception = new static(code: TmCode::UnsafeOutputPosition, message: self::at(message: 'Output behind an unfinished character reference (a browser could read both as one character; write &amp; for the &)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function outputInSeveralPlaces(int $line): static
    {
        $exception = new static(code: TmCode::UnsafeOutputPosition, message: self::at(message: 'Output whose place in the markup depends on a condition or on another output (no escaping is safe at all of its places; write the output in each branch, or &lt; for a less-than sign in a text)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function markupInTooManyPlaces(int $line): static
    {
        $exception = new static(code: TmCode::UnsafeOutputPosition, message: self::at(message: 'Conditions or outputs that leave the markup at too many places (end the branches of a condition at the same place)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function includeOutsideText(int $line): static
    {
        $exception = new static(code: TmCode::MarkupOutsideText, message: self::at(message: 'Runtime include outside HTML text (its markup is escaped for text; place it between elements)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function componentOutsideText(int $line): static
    {
        $exception = new static(code: TmCode::MarkupOutsideText, message: self::at(message: 'Component outside HTML text (its markup is escaped for text; place it between elements)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    public static function slotOutsideText(int $line): static
    {
        $exception = new static(code: TmCode::MarkupOutsideText, message: self::at(message: 'Slot outside HTML text (its markup is escaped for text; place it between elements)', line: $line));
        $exception->position = self::position($line);

        return $exception;
    }

    /**
     * The same failure, named by the template it occurred in; the original is
     * the previous exception. A failure that a merged template named already
     * keeps its position, and its message names $template after that one.
     */
    public function withTemplate(string $template): static
    {
        $position = $this->position ?? self::position(0);

        if ($position->file === $template) {
            return $this;
        }

        $code = TmCode::from($this->getCode());
        $text = substr($this->getMessage(), strlen(sprintf('[%s_%d] ', TmCode::prefix(), $code->value)));

        $copy           = new static(code: $code, message: "{$text} in \"{$template}\"", subject: $this->subject, previous: $this);
        $copy->position = $position->file === SourcePosition::UNNAMED
            ? new SourcePosition(file: $template, line: $position->line, column: $position->column)
            : $position;

        return $copy;
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: use outputInJavaScriptString(), outputInTemplateLiteral() or outputInRegularExpression(), which do not take a text (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function unsafeOutputPosition(string $enclosure, int $line): static
    {
        $exception = new static(
            code: TmCode::UnsafeOutputPosition,
            message: self::at(message: "Output inside a JavaScript {$enclosure} (values are written as JSON literals; move the output out of it)", line: $line),
        );
        $exception->position = self::position($line);

        return $exception;
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: use includeOutsideText(), componentOutsideText() or slotOutsideText(), which do not take a text (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function markupOutsideText(string $construct, int $line): static
    {
        $exception = new static(
            code: TmCode::MarkupOutsideText,
            message: self::at(message: "{$construct} outside HTML text (its markup is escaped for text; place it between elements)", line: $line),
        );
        $exception->position = self::position($line);

        return $exception;
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: use the named constructor of the rule, which does not take a text (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function importFailed(string $template, string $reason): static
    {
        $exception = new static(code: TmCode::ImportFailed, message: "Cannot import macros ({$reason})", subject: $template);
        $exception->position = self::position(0);

        return $exception;
    }

    /**
     * The message with the line it found the fault on, when there is one.
     */
    protected static function at(string $message, int $line): string
    {
        return $line > 0 ? "{$message} at line {$line}" : $message;
    }

    /**
     * Where in the template the fault was found, before withTemplate() names the file.
     */
    protected static function position(int $line): SourcePosition
    {
        return new SourcePosition(file: SourcePosition::UNNAMED, line: $line, column: 0);
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: it built the exception for its caller, so the exception reported this line; build it in the named constructor (E-074; ADR-012).
     */
    protected static function located(TmCode $code, string $message, int $line, ?string $subject = null): static
    {
        $exception           = new static(code: $code, message: self::at(message: $message, line: $line), subject: $subject);
        $exception->position = self::position($line);

        return $exception;
    }
}
