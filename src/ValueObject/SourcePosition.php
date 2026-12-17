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
 * Side effects: none.
 *
 * Example:
 *
 *     $position = SourcePosition::fromOffset($source, 42, 'emails/welcome');
 *     echo $position; // emails/welcome:3:7
 *
 * ARFA 1.3 P5: Continuous Observability — errors point to file, line and column.
 *
 * Spec V4.3.3 §5.2 (Value Object, E-008): immutable diagnostic location.
 *
 * @see \KaririCode\Template\Exception\CompilationException
 *
 * @api
 */
final readonly class SourcePosition
{
    public function __construct(
        public string $file,
        public int    $line,
        public int    $column,
        public string $excerpt = '',
    ) {}

    /**
     * Compute position from a raw character offset within a source string.
     *
     * @param string $source  Full template source content
     * @param int    $offset  Byte offset of the error position
     * @param string $file    Template name or file path for display
     */
    public static function fromOffset(string $source, int $offset, string $file = '<template>'): self
    {
        $offset  = max(0, min($offset, strlen($source)));
        $before  = substr($source, 0, $offset);
        $line    = substr_count($before, "\n") + 1;
        $lastNl  = strrpos($before, "\n");
        $column  = $lastNl === false ? $offset + 1 : $offset - $lastNl;

        // Extract surrounding line for excerpt
        $lines   = explode("\n", $source);
        $lineStr = $lines[$line - 1] ?? '';
        $excerpt = mb_strlen($lineStr) > 120
            ? mb_substr($lineStr, max(0, $column - 40), 80) . '…'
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
