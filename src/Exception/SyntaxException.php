<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

/**
 * Grammar errors found by TemplateParser and ExpressionCompiler.
 *
 * Unknown tags, filters and functions are compile-time errors, never
 * silently ignored. `$detail` arguments are fixed text chosen by the parser;
 * the offending token or expression goes to `$subject`.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->render('emails/welcome');
 *     } catch (SyntaxException $e) {
 *         $where = $e->position; // template and line; $e->subject holds the rejected name
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — line-accurate diagnostics.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): one named factory per failure mode.
 *
 * @see https://twig.symfony.com/doc/3.x/api.html#exceptions
 *
 * @api
 */
final class SyntaxException extends CompilationException
{
    public static function unexpectedTag(string $tag, int $line, string $detail = ''): self
    {
        return self::located(code: TmCode::UnexpectedTag, message: 'Unexpected tag' . ($detail !== '' ? " ({$detail})" : ''), line: $line, subject: $tag);
    }

    public static function unclosedBlock(string $block, int $line): self
    {
        return self::located(code: TmCode::UnclosedBlock, message: 'Unclosed block or element', line: $line, subject: $block);
    }

    public static function invalidExpression(string $expression, int $line, string $detail = ''): self
    {
        return self::located(code: TmCode::InvalidExpression, message: 'Invalid expression' . ($detail !== '' ? " ({$detail})" : ''), line: $line, subject: $expression);
    }

    public static function unknownFilter(string $name, int $line): self
    {
        return self::located(code: TmCode::UnknownFilter, message: 'Unknown filter', line: $line, subject: $name);
    }

    public static function unknownFunction(string $name, int $line): self
    {
        return self::located(code: TmCode::UnknownFunction, message: 'Unknown function or macro', line: $line, subject: $name);
    }
}
