<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

/**
 * Lexical errors found by TemplateLexer and ExpressionLexer.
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
 *     } catch (TokenizationException $e) {
 *         $line = $e->position?->line; // TM_7010 or TM_7011
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — line-accurate diagnostics.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): one named factory per failure mode.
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
}
