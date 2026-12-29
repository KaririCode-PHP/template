<?php

declare(strict_types=1);

namespace KaririCode\Template\ValueObject;

/**
 * Immutable source location for error diagnostics.
 *
 * Carried by SyntaxException and CompilationException so that
 * error messages include human-readable line/column references
 * matching Latte's Tracy integration quality.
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
 * use KaririCode\Template\ValueObject\SourcePosition;
 *
 * $source = "Hi {{ name }},\nyour total is {{ total }}.";
 * $offset = strpos($source, 'total }}');
 * assert($offset !== false);
 *
 * $position = SourcePosition::fromOffset($source, $offset, 'emails/receipt');
 *
 * assert($position->toString() === 'emails/receipt:2:18');
 * assert($position->excerpt === 'your total is {{ total }}.');
 * ```
 *
 * ARFA 1.3 P5: Continuous Observability — errors point to file, line and column.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): immutable diagnostic location.
 *
 * References: SPEC-001 §3.
 *
 * @see \KaririCode\Template\Exception\CompilationException
 *
 * @api
 */
final readonly class SourcePosition
{
    /** The file of a position whose template has no name yet. */
    public const string UNNAMED = '<template>';

    public function __construct(
        public string $file,
        public int    $line,
        public int    $column,
        public string $excerpt = '',
    ) {}

    /**
     * Compute position from a byte offset within a source string. The column counts bytes too; the
     * excerpt of a long line is cut between characters.
     *
     * @param string $source  Full template source content
     * @param int    $offset  Byte offset of the error position
     * @param string $file    Template name or file path for display
     */
    public static function fromOffset(string $source, int $offset, string $file = self::UNNAMED): self
    {
        $offset  = max(0, min($offset, strlen($source)));
        $before  = substr($source, 0, $offset);
        $line    = substr_count($before, "\n") + 1;
        $lastNl  = strrpos($before, "\n");
        $column  = $lastNl === false ? $offset + 1 : $offset - $lastNl;

        // Extract surrounding line for excerpt
        $lines   = explode("\n", $source);
        $lineStr = $lines[$line - 1] ?? '';
        $index   = mb_strlen(substr($lineStr, 0, $column - 1), 'UTF-8');
        $excerpt = mb_strlen($lineStr, 'UTF-8') > 120
            ? mb_substr($lineStr, max(0, $index - 39), 80, 'UTF-8') . '…'
            : $lineStr;

        return new self(file: $file, line: $line, column: $column, excerpt: $excerpt);
    }

    public function toString(): string
    {
        return "{$this->file}:{$this->line}:{$this->column}";
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
