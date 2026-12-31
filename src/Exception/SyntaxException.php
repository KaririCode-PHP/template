<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Template\Core\Expression\NestingLimit;
use KaririCode\Template\Core\Lexer\TokenType;

/**
 * Grammar errors found by TemplateParser and ExpressionCompiler.
 *
 * Unknown tags, filters and functions are compile-time errors, never
 * silently ignored. Each named constructor states one rule of the grammar;
 * the offending tag or expression goes to `$subject`, and the kind of token
 * found where a rule needed another to `$found`.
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
 * use KaririCode\Template\Exception\SyntaxException;
 *
 * $engine = new TemplateEngine(new ArrayLoader(['emails/welcome' => "Hi\n{% unles vip %}"]));
 *
 * try {
 *     $engine->render('emails/welcome');
 * } catch (SyntaxException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused) && $refused->subject === 'unles');
 * assert($refused->position?->file === 'emails/welcome' && $refused->position->line === 2);
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — line-accurate diagnostics.
 *
 * Spec V4.3.3 §28 #13 (Fail Fast): one named factory per failure mode.
 *
 * References: ADR-008; SPEC-001 §6.
 *
 * @see https://twig.symfony.com/doc/3.x/api.html#exceptions
 *
 * @api
 */
final class SyntaxException extends CompilationException
{
    /** The kind of token the expression compiler found where a rule needed another. */
    public private(set) ?TokenType $found = null;

    public static function tagUnexpected(string $tag, int $line): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Unexpected tag', line: $line), subject: $tag);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function extendsNotFirst(int $line): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Unexpected tag (extends must be the first tag, used once)', line: $line), subject: 'extends');
        $exception->position = self::position($line);

        return $exception;
    }

    public static function tagUnknown(string $tag, int $line): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Unexpected tag (expected if, for, set, block, include, macro, import, from, spaceless, slot or verbatim)', line: $line), subject: $tag);
        $exception->position = self::position($line);

        return $exception;
    }

    /** A template that extends another one has a block inside a condition or a loop, but outside any other block. */
    public static function blockConditional(string $block, int $line): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Unexpected tag (a block that overrides one of the parent applies whatever stands around it; write the condition or the loop inside the block)', line: $line), subject: $block);
        $exception->position = self::position($line);

        return $exception;
    }

    /** An attribute whose name starts with `t:` is none of the directives. */
    public static function directiveUnknown(string $directive, int $line): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Unknown directive (expected t:if, t:foreach or t:class)', line: $line), subject: $directive);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function directiveRepeated(string $directive, int $line): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Directive given twice in one tag', line: $line), subject: $directive);
        $exception->position = self::position($line);

        return $exception;
    }

    /** @param string $directive the directive, or the closing tag that holds it */
    public static function directiveMisplaced(string $directive, int $line): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Misplaced directive (t:if, t:foreach and t:class belong in the opening tag of an element)', line: $line), subject: $directive);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function unclosedBlock(string $block, int $line): self
    {
        $exception = new self(code: TmCode::UnclosedBlock, message: self::at(message: 'Unclosed block or element', line: $line), subject: $block);
        $exception->position = self::position($line);

        return $exception;
    }

    /** Inside an element with a directive, one branch of a condition opens an element of that name and another one closes it. */
    public static function branchesOpposed(string $element, int $line): self
    {
        $exception = new self(code: TmCode::UnclosedBlock, message: self::at(message: 'Unclosed block or element (one branch of a condition opens it and another one closes it)', line: $line), subject: $element);
        $exception->position = self::position($line);

        return $exception;
    }

    /** A browser does not end an element with a directive at its closing tag, so more or less would be hidden than what it shows as the element. */
    public static function closingTagMisplaced(string $element, int $line): self
    {
        $exception = new self(code: TmCode::UnclosedBlock, message: self::at(message: 'Unclosed block or element (a browser does not end it at its closing tag: what stands in it leaves open a tag, a comment, a script, a quoted value or an element, or closes one that it has not opened)', line: $line), subject: $element);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function expressionInvalid(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function expressionEmpty(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (empty expression)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function positionalAfterNamed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (positional argument after named argument)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function testUnknown(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unknown test)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function parentOutsideBlock(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (parent() is only valid as {{ parent() }} inside an overriding block)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function outputTagEmpty(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (empty output tag)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function filterWithoutExpression(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (missing expression before filter)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function filterChainMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (malformed filter chain)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function setWithoutVariable(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (set expects a variable name)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function setMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (expected "=" or end of set tag)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function blockWithoutName(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (block expects a name)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function includeIgnoreMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (expected "ignore missing")', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function macroSignatureMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (macro expects name(parameters))', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function macroParameterInvalid(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (invalid macro parameter)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function importMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (expected import "template" as alias)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function fromImportMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (expected from "template" import names)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function importedNameInvalid(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (invalid imported macro name)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function spacelessWithArguments(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (spaceless takes no arguments)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function slotWithoutName(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (slot requires a name attribute)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function propInterpolated(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (use :prop="expression" for dynamic component props)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function loopWithoutCollection(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (missing loop collection)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function foreachMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (expected "items as item" or "items as key => item")', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function forInMalformed(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (expected "item in items" or "key, item in items")', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function stringLiteralRequired(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (a string literal is required)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function expressionRequired(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (an expression is required)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function argumentEmpty(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (empty argument)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function numberNotOctal(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (a number that starts with 0 is octal and has no digit 8 or 9)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function parenthesesUnbalanced(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unbalanced parentheses)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function expressionTooDeep(string $expression, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (more than ' . NestingLimit::LEVELS . ' levels of operators, brackets and filters)', line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }

    /** @param string $node the kind of node or token that stands too deep */
    public static function nestingTooDeep(string $node, int $line): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Nesting too deep (content inside more than ' . NestingLimit::LEVELS . ' blocks, elements and components)', line: $line), subject: $node);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function tokenUnexpected(string $expression, int $line, TokenType $found): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unexpected ' . self::tokenName($found) . ')', line: $line), subject: $expression);
        $exception->position = self::position($line);
        $exception->found = $found;

        return $exception;
    }

    public static function openingParenthesisMissing(string $expression, int $line, TokenType $found): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unexpected ' . self::tokenName($found) . ' expected "(")', line: $line), subject: $expression);
        $exception->position = self::position($line);
        $exception->found = $found;

        return $exception;
    }

    public static function closingParenthesisMissing(string $expression, int $line, TokenType $found): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unexpected ' . self::tokenName($found) . ' expected ")")', line: $line), subject: $expression);
        $exception->position = self::position($line);
        $exception->found = $found;

        return $exception;
    }

    public static function closingBracketMissing(string $expression, int $line, TokenType $found): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unexpected ' . self::tokenName($found) . ' expected "]")', line: $line), subject: $expression);
        $exception->position = self::position($line);
        $exception->found = $found;

        return $exception;
    }

    public static function closingBraceMissing(string $expression, int $line, TokenType $found): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unexpected ' . self::tokenName($found) . ' expected "}")', line: $line), subject: $expression);
        $exception->position = self::position($line);
        $exception->found = $found;

        return $exception;
    }

    public static function colonMissing(string $expression, int $line, TokenType $found): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression (unexpected ' . self::tokenName($found) . ' expected ":")', line: $line), subject: $expression);
        $exception->position = self::position($line);
        $exception->found = $found;

        return $exception;
    }

    public static function unknownFilter(string $name, int $line): self
    {
        $exception = new self(code: TmCode::UnknownFilter, message: self::at(message: 'Unknown filter', line: $line), subject: $name);
        $exception->position = self::position($line);

        return $exception;
    }

    public static function unknownFunction(string $name, int $line): self
    {
        $exception = new self(code: TmCode::UnknownFunction, message: self::at(message: 'Unknown function or macro', line: $line), subject: $name);
        $exception->position = self::position($line);

        return $exception;
    }

    /** The same failure, named by the template it occurred in, with the kind of token found. */
    #[\Override]
    public function withTemplate(string $template): static
    {
        $named        = parent::withTemplate($template);
        $named->found = $this->found;

        return $named;
    }

    /**
     * How a message names a token kind: the end of the expression, or the kind
     * of the token, never its text (E-047).
     */
    private static function tokenName(TokenType $type): string
    {
        return $type === TokenType::End ? 'end of expression' : strtolower($type->name) . ' token';
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: use the named constructor of the rule, such as tagUnknown() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function unexpectedTag(string $tag, int $line, string $detail = ''): self
    {
        $exception = new self(code: TmCode::UnexpectedTag, message: self::at(message: 'Unexpected tag' . ($detail !== '' ? " ({$detail})" : ''), line: $line), subject: $tag);
        $exception->position = self::position($line);

        return $exception;
    }

    /**
     * @deprecated 5.1.0 Removed in 7.0.0: use the named constructor of the rule, such as expressionEmpty() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function invalidExpression(string $expression, int $line, string $detail = ''): self
    {
        $exception = new self(code: TmCode::InvalidExpression, message: self::at(message: 'Invalid expression' . ($detail !== '' ? " ({$detail})" : ''), line: $line), subject: $expression);
        $exception->position = self::position($line);

        return $exception;
    }
}
