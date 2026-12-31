<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Console;

use KaririCode\Template\Core\Lexer\Token;
use KaririCode\Template\Core\Lexer\TokenType;

/**
 * Finds repeated literal keys in each lexical hash scope, without evaluating expressions.
 * Preconditions: tokens produced by ExpressionLexer.
 * Thread-safety: all scanning state is local.
 * Side effects: none.
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Console\HashKeyDiagnostics;
 * use KaririCode\Template\Core\Expression\ExpressionLexer;
 * $tokens = (new ExpressionLexer())->tokenize('{a: 1, a: 2}', 1);
 * assert(iterator_to_array((new HashKeyDiagnostics())->inspect($tokens), false) === [1]);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — tokens are read only.
 * Spec V4.3.3 §28 #1 (Single Responsibility): literal key diagnostics.
 * @see https://twig.symfony.com/doc/3.x/templates.html#literals
 * @internal
 */
final class HashKeyDiagnostics
{
    /**
     * @param list<Token> $tokens
     * @return iterable<int> lines of duplicate keys
     */
    public function inspect(array $tokens): iterable
    {
        $frames = [];
        foreach ($tokens as $index => $token) {
            if ($this->repeatedKey(frames: $frames, tokens: $tokens, index: $index)) {
                yield $token->line;
            }
            $this->updateFrames(frames: $frames, tokens: $tokens, index: $index);
        }
    }

    /**
     * @param array<int, array{hash: bool, close: string, keys: array<array-key, true>}> $frames
     * @param list<Token> $tokens
     */
    private function repeatedKey(array &$frames, array $tokens, int $index): bool
    {
        $top = array_key_last($frames);
        if ($top === null || !$frames[$top]['hash'] || $index < 1 || !self::startsEntry($tokens[$index - 1] ?? null)) {
            return false;
        }

        $key = self::literalKey(token: $tokens[$index] ?? null, next: $tokens[$index + 1] ?? null, close: $frames[$top]['close']);
        if ($key === null) {
            return false;
        }

        $repeated = isset($frames[$top]['keys'][$key]);
        $frames[$top]['keys'][$key] = true;

        return $repeated;
    }

    /**
     * @param array<int, array{hash: bool, close: string, keys: array<array-key, true>}> $frames
     * @param list<Token> $tokens
     */
    private function updateFrames(array &$frames, array $tokens, int $index): void
    {
        $token = $tokens[$index];
        if ($token->type !== TokenType::Punctuation) {
            return;
        }

        $close = match ($token->value) {
            '{' => '}',
            '[' => ']',
            '(' => ')',
            default => null,
        };
        if ($close !== null) {
            $hash = $close === '}' || ($close === ']' && self::literalKey(token: $tokens[$index + 1] ?? null, next: $tokens[$index + 2] ?? null, close: ']') !== null);
            $frames[] = ['hash' => $hash, 'close' => $close, 'keys' => []];
        } elseif (in_array($token->value, ['}', ']', ')'], true)) {
            array_pop($frames);
        }
    }

    private static function startsEntry(?Token $previous): bool
    {
        return $previous?->type === TokenType::Punctuation && in_array($previous->value, ['{', '[', ','], true);
    }

    private static function literalKey(?Token $token, ?Token $next, string $close): ?string
    {
        if ($token === null || !in_array($token->type, [TokenType::Name, TokenType::Number, TokenType::String], true)) {
            return null;
        }

        $shorthand = $close === '}' && $token->type === TokenType::Name
            && $next !== null && $next->type === TokenType::Punctuation && in_array($next->value, [',', '}'], true);

        return $shorthand || $next?->is(TokenType::Punctuation, ':') === true ? $token->value : null;
    }
}
