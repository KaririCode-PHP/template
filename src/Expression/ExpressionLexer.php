<?php

declare(strict_types=1);

namespace KaririCode\Template\Expression;

use KaririCode\Template\Exception\SyntaxException;
use KaririCode\Template\Exception\TokenizationException;
use KaririCode\Template\Lexer\Token;
use KaririCode\Template\Lexer\TokenType;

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
 * Side effects: none.
 *
 * Example:
 *
 *     $tokens = (new ExpressionLexer())->tokenize('price * qty');
 *
 * ARFA 1.3 P1: Immutable State Transformation — pure function from source to immutable tokens.
 *
 * Spec V4.3.3 §28 #1 (Single Responsibility): tokenizing only; no state survives between calls.
 *
 * @see https://twig.symfony.com/doc/3.x/templates.html#expressions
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
            $char = $source[$i];

            if (ctype_space($char)) {
                ++$i;

                continue;
            }

            if (ctype_digit($char) && preg_match('/\G\d+(?:\.\d+)?/', $source, $m, 0, $i) === 1) {
                $tokens[] = new Token(TokenType::Number, $m[0], $line, $i);
                $i       += strlen($m[0]);

                continue;
            }

            $nameStart = $char === '$' ? $i + 1 : $i;

            if (preg_match('/\G[a-zA-Z_][a-zA-Z0-9_]*/', $source, $m, 0, $nameStart) === 1) {
                $tokens[] = new Token(TokenType::Name, $m[0], $line, $i);
                $i        = $nameStart + strlen($m[0]);

                continue;
            }

            if ($char === '"' || $char === "'") {
                [$value, $next] = $this->readString($source, $i, $line);
                $tokens[]       = new Token(TokenType::String, $value, $line, $i);
                $i              = $next;

                continue;
            }

            $operator = $this->matchOperator($source, $i);

            if ($operator !== null) {
                $tokens[] = new Token(TokenType::Operator, $operator, $line, $i);
                $i       += strlen($operator);

                continue;
            }

            if (str_contains(self::PUNCTUATION, $char)) {
                $tokens[] = new Token(TokenType::Punctuation, $char, $line, $i);
                ++$i;

                continue;
            }

            throw SyntaxException::invalidExpression($source, $line);
        }

        $tokens[] = new Token(TokenType::End, '', $line, $length);

        return $tokens;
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
