<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Expression;

use KaririCode\Template\Core\Lexer\Token;
use KaririCode\Template\Core\Lexer\TokenType;
use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;

/**
 * Tokenizer for the template expression language.
 *
 * Produces Name, Number, String, Operator and Punctuation tokens with byte
 * offsets, so parsers can slice exact sub-expressions. `$name` is accepted
 * as an alias of `name` (Latte-style directives). Any character outside the
 * language — backtick, `;`, `@`, `#`, `\`, a lone `$` — is a syntax error,
 * which is what keeps raw PHP out of compiled templates.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Expression\ExpressionLexer;
 * use KaririCode\Template\Core\Lexer\TokenType;
 *
 * $tokens = (new ExpressionLexer())->tokenize('price * qty');
 *
 * assert($tokens[0]->is(TokenType::Name, 'price'));
 * assert($tokens[1]->value === '*');
 * assert($tokens[2]->is(TokenType::Name, 'qty'));
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — pure function from source to immutable tokens.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): tokenizing only; no state survives between calls.
 *
 * References: ADR-008; SPEC-001 §4.2.
 *
 * @see https://twig.symfony.com/doc/3.x/templates.html#expressions
 *
 * @api
 */
final class ExpressionLexer
{
    /** Longest operators first so that `===` wins over `==` and `=`. */
    private const array OPERATORS = [
        '===', '!==', '==', '!=', '<=', '>=', '..', '//', '**', '??', '?:', '?|',
        '&&', '||', '=>', '<', '>', '+', '-', '*', '/', '%', '~', '!', '=',
    ];

    private const string PUNCTUATION = '.,:()[]{}|?';

    /**
     * @return list<Token>
     *
     * @throws SyntaxException       on characters outside the expression language
     * @throws TokenizationException on unterminated string literals
     */
    public function tokenize(string $source, int $line = 0): array
    {
        $tokens = [];
        $length = strlen($source);
        $i      = 0;

        while ($i < $length) {
            if (ctype_space($source[$i])) {
                ++$i;

                continue;
            }

            [$tokens[], $i] = $this->tokenAt(source: $source, i: $i, line: $line);
        }

        $tokens[] = new Token(type: TokenType::End, value: '', line: $line, offset: $length);

        return $tokens;
    }

    /** @return array{0: Token, 1: int} the token that starts at $i, and the offset after it */
    private function tokenAt(string $source, int $i, int $line): array
    {
        $char = $source[$i];

        if (ctype_digit($char) && preg_match('/\G\d+(?:\.\d+)?/', $source, $m, 0, $i) === 1) {
            return [new Token(type: TokenType::Number, value: $m[0], line: $line, offset: $i), $i + strlen($m[0])];
        }

        $nameStart = $char === '$' ? $i + 1 : $i;

        if (preg_match('/\G[a-zA-Z_][a-zA-Z0-9_]*/', $source, $m, 0, $nameStart) === 1) {
            return [new Token(type: TokenType::Name, value: $m[0], line: $line, offset: $i), $nameStart + strlen($m[0])];
        }

        if ($char === '"' || $char === "'") {
            [$value, $next] = $this->readString(source: $source, start: $i, line: $line);

            return [new Token(type: TokenType::String, value: $value, line: $line, offset: $i), $next];
        }

        $operator = $this->matchOperator($source, $i);

        if ($operator !== null) {
            return [new Token(type: TokenType::Operator, value: $operator, line: $line, offset: $i), $i + strlen($operator)];
        }

        if (str_contains(self::PUNCTUATION, $char)) {
            return [new Token(type: TokenType::Punctuation, value: $char, line: $line, offset: $i), $i + 1];
        }

        throw SyntaxException::expressionInvalid($source, $line);
    }

    private function matchOperator(string $source, int $offset): ?string
    {
        foreach (self::OPERATORS as $operator) {
            if (substr_compare($source, $operator, $offset, strlen($operator)) === 0) {
                return $operator;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: int} decoded value and offset after the closing quote */
    private function readString(string $source, int $start, int $line): array
    {
        $quote  = $source[$start];
        $length = strlen($source);
        $value  = '';

        for ($i = $start + 1; $i < $length; ++$i) {
            $char = $source[$i];

            if ($char === $quote) {
                return [$value, $i + 1];
            }

            if ($char === '\\' && $i + 1 < $length) {
                $next   = $source[++$i];
                $value .= match ($next) {
                    'n'     => "\n",
                    't'     => "\t",
                    'r'     => "\r",
                    '\\'    => '\\',
                    '"'     => '"',
                    "'"     => "'",
                    default => '\\' . $next,
                };

                continue;
            }

            $value .= $char;
        }

        throw TokenizationException::unclosedDelimiter($quote, $line);
    }
}
