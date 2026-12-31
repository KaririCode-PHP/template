<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Console;

use KaririCode\Template\Core\AST\Node\NullsafeFilterNode;
use KaririCode\Template\Core\AST\Node\VariableNode;
use KaririCode\Template\Core\Expression\ExpressionCompiler;
use KaririCode\Template\Core\Expression\ExpressionLexer;
use KaririCode\Template\Core\Lexer\TemplateLexer;
use KaririCode\Template\Core\Lexer\Token;
use KaririCode\Template\Core\Lexer\TokenType;
use KaririCode\Template\Core\Parser\TemplateParser;
use KaririCode\Template\Exception\TemplateException;

/**
 * Reports ignored legacy tag headers, repeated literal hash keys and independent output syntax errors without changing rendering.
 *
 * Preconditions: a template source in the 6.x grammar.
 * Thread-safety: no state is retained between scans.
 * Side effects: none; only the console displays the diagnostics.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Console\SyntaxDiagnostics;
 * $warnings = iterator_to_array((new SyntaxDiagnostics())->inspect('{% if active %}yes{% else extra %}no{% endif %}'), false);
 * assert($warnings === [[1, 'Ignored text after else']]);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — the source is never modified.
 * Spec V4.3.3 §28 #1 (Single Responsibility): diagnostic reports only.
 * @see https://twig.symfony.com/doc/3.x/tags/if.html
 * @internal
 */
final class SyntaxDiagnostics
{
    /** @return iterable<array{int, string}> line and diagnostic */
    public function inspect(string $source): iterable
    {
        $blocks = [];
        foreach ((new TemplateLexer())->diagnosticPrefix($source) as $token) {
            try {
                if ($token->type === TokenType::Tag) {
                    yield from $this->inspectTag($token, $blocks);
                } elseif (in_array($token->type, [TokenType::Output, TokenType::RawOutput], true)) {
                    yield from $this->outputWarnings($token);
                    yield from $this->hashWarnings($token->value, $token->line);
                }
            } catch (TemplateException) {
                // The ordinary compiler reports invalid expressions with its existing code.
                // Continue scanning other independent tag headers.
            }
        }
    }

    /**
     * @param list<string> $blocks
     * @return iterable<array{int, string}>
     */
    private function inspectTag(Token $tag, array &$blocks): iterable
    {
        if (\preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*(.*)$/s', $tag->value, $match) !== 1) {
            return;
        }

        $word = strtolower($match[1]);
        $rest = trim($match[2]);

        if ($word === 'block' || $word === 'endblock') {
            yield from $this->blockWarnings(word: $word, rest: $rest, line: $tag->line, blocks: $blocks);

            return;
        }

        if (in_array($word, ['else', 'endif', 'endfor', 'endset', 'endmacro', 'endspaceless', 'endslot'], true)) {
            if ($rest !== '') {
                yield [$tag->line, 'Ignored text after ' . $word];
            }

            return;
        }

        if (!in_array($word, ['include', 'import', 'macro', 'for'], true)) {
            yield from $this->hashWarnings($rest, $tag->line);

            return;
        }

        $tokens = (new ExpressionLexer())->tokenize($rest, $tag->line);
        $messages = match ($word) {
            'include' => $this->includeWarnings($tokens),
            'import' => $this->importWarnings($tokens),
            'macro' => $this->macroWarnings($tokens),
            default => $this->forWarnings($tokens),
        };

        foreach ($messages as $message) {
            yield [$tag->line, $message];
        }

        yield from $this->hashWarnings($rest, $tag->line);
    }

    /**
     * @param list<string> $blocks
     * @return iterable<array{int, string}>
     */
    private function blockWarnings(string $word, string $rest, int $line, array &$blocks): iterable
    {
        if ($word === 'block') {
            $tokens = (new ExpressionLexer())->tokenize($rest, $line);
            $first = $tokens[0] ?? null;
            if ($first !== null && $first->type === TokenType::Name && ($tokens[1] ?? null)?->type === TokenType::End) {
                $blocks[] = $first->value;
            }

            return;
        }

        $name = array_pop($blocks);
        if ($rest !== '' && $rest !== $name) {
            yield [$line, 'Ignored or mismatched endblock name'];
        }
    }

    /**
     * @param list<Token> $tokens
     * @return iterable<string>
     */
    private function includeWarnings(array $tokens): iterable
    {
        $seen = [];
        $keywords = $this->keywords($tokens, ['with', 'only', 'ignore']);

        foreach ($keywords as $index => $keyword) {
            if (isset($seen[$keyword])) {
                yield 'Repeated include option ' . $keyword;
            }
            $seen[$keyword] = true;

            $next = $index + ($keyword === 'ignore' ? 2 : 1);
            if ($keyword !== 'with' && !isset($keywords[$next]) && ($tokens[$next] ?? null)?->type !== TokenType::End) {
                yield 'Ignored text after include ' . $keyword;
            }
        }
    }

    /**
     * @param list<Token> $tokens
     * @return iterable<string>
     */
    private function importWarnings(array $tokens): iterable
    {
        $as = array_key_first($this->keywords($tokens, ['as']));
        if ($as !== null && ($tokens[$as + 1] ?? null)?->type === TokenType::Name && ($tokens[$as + 2] ?? null)?->type !== TokenType::End) {
            yield 'Ignored text after import alias';
        }
    }

    /**
     * @param list<Token> $tokens
     * @return iterable<string>
     */
    private function macroWarnings(array $tokens): iterable
    {
        $depth = 0;
        $seen = [];
        $previous = null;
        foreach ($tokens as $index => $token) {
            if ($depth === 1 && self::isParameter($token, $previous)) {
                if (isset($seen[$token->value])) {
                    yield 'Repeated macro parameter';
                }
                $seen[$token->value] = true;
            }

            $previous = $token;
            $depth += self::depthDelta($token);
            if ($depth === 0 && $token->is(TokenType::Punctuation, ')')) {
                if (($tokens[$index + 1] ?? null)?->type !== TokenType::End) {
                    yield 'Ignored text after macro signature';
                }

                return;
            }
        }
    }

    /**
     * @param list<Token> $tokens
     * @return iterable<string>
     */
    private function forWarnings(array $tokens): iterable
    {
        if ($tokens[0]->type === TokenType::Name && ($tokens[1] ?? null)?->type === TokenType::Name
            && ($tokens[2] ?? null)?->is(TokenType::Name, 'in')) {
            yield 'Missing comma between for variables';
        }
    }

    /**
     * @param list<Token> $tokens
     * @param list<string> $words
     * @return array<int, string>
     */
    private function keywords(array $tokens, array $words): array
    {
        $found = [];
        $depth = 0;
        $member = false;
        foreach ($tokens as $index => $token) {
            $depth += self::depthDelta($token);
            if ($depth === 0 && !$member && $token->type === TokenType::Name && in_array($token->value, $words, true)) {
                $found[$index] = $token->value;
            }
            $member = $token->is(TokenType::Punctuation, '.') || $token->is(TokenType::Punctuation, '|');
        }

        return $found;
    }

    /**
     * Inspect an independent output expression without resolving application functions or macros.
     * The ordinary compiler remains authoritative for the template and its context.
     *
     * @return iterable<array{int, string}>
     */
    private function outputWarnings(Token $token): iterable
    {
        try {
            $node = (new TemplateParser())->parseOutput($token);
            if ($node instanceof VariableNode || $node instanceof NullsafeFilterNode) {
                $this->checkOutputExpression($node);
            }
        } catch (TemplateException $exception) {
            yield [$token->line, $exception->getMessage()];
        }
    }

    /** Skip context-dependent inheritance and macro calls; do not guess the surrounding scope. */
    private function checkOutputExpression(VariableNode|NullsafeFilterNode $node): void
    {
        if ($this->hasContextCall($node->expression, $node->line)) {
            return;
        }

        $compiler = new ExpressionCompiler();
        $subject = $compiler->compile($node->expression, $node->line);
        foreach ($node->filters as $filter) {
            foreach ($filter->arguments as $argument) {
                if ($this->hasContextCall($argument, $filter->line)) {
                    return;
                }
            }
            $subject = $compiler->compileFilter(name: $filter->name, subject: $subject, arguments: $filter->arguments, line: $filter->line);
        }
    }

    /** Check names, not string literals or unrelated identifiers. */
    private function hasContextCall(string $expression, int $line): bool
    {
        $tokens = (new ExpressionLexer())->tokenize($expression, $line);
        foreach ($tokens as $index => $token) {
            if ($token->is(TokenType::Name, 'parent') && ($tokens[$index + 1] ?? null)?->is(TokenType::Punctuation, '(')) {
                return true;
            }
            if ($token->is(TokenType::Name, '_self') && ($tokens[$index + 1] ?? null)?->is(TokenType::Punctuation, '.')) {
                return true;
            }
        }

        return false;
    }

    /** @return iterable<array{int, string}> */
    private function hashWarnings(string $source, int $line): iterable
    {
        $tokens = (new ExpressionLexer())->tokenize($source, $line);
        foreach ((new HashKeyDiagnostics())->inspect($tokens) as $keyLine) {
            yield [$keyLine, 'Repeated literal hash key'];
        }
    }

    private static function isParameter(Token $token, ?Token $previous): bool
    {
        return $token->type === TokenType::Name
            && $previous !== null && $previous->type === TokenType::Punctuation && in_array($previous->value, ['(', ','], true);
    }

    private static function depthDelta(Token $token): int
    {
        if ($token->type !== TokenType::Punctuation) {
            return 0;
        }

        return match ($token->value) {
            '(', '[', '{' => 1,
            ')', ']', '}' => -1,
            default => 0,
        };
    }
}
