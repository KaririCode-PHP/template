<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Lexer;

/**
 * Immutable lexical token.
 *
 * `$value` is the raw lexeme (or decoded literal for strings); `$offset` is
 * the byte offset inside the scanned source so parsers can slice exact
 * sub-expressions; `$meta` carries structured data for composite tokens
 * (component attributes, directive maps, self-closing flags, the markup of a
 * tag without its directives, its lines when a directive took a line break with
 * it, its name when that has upper-case letters) and marks the text of a
 * verbatim block that holds a `t:*` attribute.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Lexer\Token;
 * use KaririCode\Template\Core\Lexer\TokenType;
 *
 * $token = new Token(TokenType::Tag, 'endif', line: 4);
 *
 * assert($token->is(TokenType::Tag));
 * assert($token->is(TokenType::Tag, 'endif'));
 * assert(!$token->is(TokenType::Tag, 'endfor'));
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation — tokens are never modified after creation.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): compared by value, not identity.
 *
 * References: SPEC-001 §4.1.
 *
 * @see \KaririCode\Template\Core\Lexer\TemplateLexer
 *
 * @api
 */
final readonly class Token
{
    /**
     * @param array{attributes?: array<string, string|null>, markup?: string, lines?: array<int, int>,
     *     name?: string, directives?: array<string, string>, selfClosing?: bool, void?: bool, verbatim?: bool} $meta
     */
    public function __construct(
        public TokenType $type,
        public string $value,
        public int $line,
        public int $offset = 0,
        public array $meta = [],
    ) {}

    public function is(TokenType $type, ?string $value = null): bool
    {
        return $this->type === $type && ($value === null || $this->value === $value);
    }
}
