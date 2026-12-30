<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

/**
 * Lexical errors found by TemplateLexer and ExpressionLexer.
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
 * use KaririCode\Template\Exception\TmCode;
 * use KaririCode\Template\Exception\TokenizationException;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['receipt' => "Total:\n{{ total"]));
 *
 * try {
 *     $engine->render('receipt');
 * } catch (TokenizationException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused) && $refused->errorCode === TmCode::UnclosedDelimiter);
 * assert($refused->position?->line === 2);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — line-accurate diagnostics.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): one named factory per failure mode.
 *
 * References: ADR-008; SPEC-001 §6.
 *
 * @see \KaririCode\Template\Core\Lexer\TemplateLexer
 *
 * @api
 */
final class TokenizationException extends CompilationException
{
    public static function unclosedDelimiter(string $delimiter, int $line): self
    {
        $exception = new self(code: TmCode::UnclosedDelimiter, message: self::at(message: 'Unclosed delimiter', line: $line), subject: $delimiter);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function malformedTag(string $excerpt, int $line): self
    {
        $exception = new self(code: TmCode::MalformedTag, message: self::at(message: 'Malformed component tag', line: $line), subject: $excerpt);
        $exception->position = self::position($line);

        return $exception;
    }

    /** A `t:*` directive stands in a tag whose attributes cannot be read. */
    public static function directiveTagMalformed(string $excerpt, int $line): self
    {
        $exception = new self(code: TmCode::MalformedTag, message: self::at(message: 'Malformed tag with a directive', line: $line), subject: $excerpt);
        $exception->position = self::position($line);

        return $exception;
    }

    /** The name of a tag goes on behind template syntax, inside an element with a directive that the tag may open or close. */
    public static function nameInterrupted(string $excerpt, int $line): self
    {
        $exception = new self(code: TmCode::MalformedTag, message: self::at(message: 'Tag name that goes on behind template syntax (write a space before the syntax, or the whole name without it)', line: $line), subject: $excerpt);
        $exception->position = self::position($line);

        return $exception;
    }

    /** A `t:*` directive has no value, or one without quotes. */
    public static function directiveWithoutQuotes(string $directive, int $line): self
    {
        $exception = new self(code: TmCode::MalformedTag, message: self::at(message: 'Directive without an expression in quotes', line: $line), subject: $directive);
        $exception->position = self::position($line);

        return $exception;
    }
}
