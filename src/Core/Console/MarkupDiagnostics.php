<?php

declare(strict_types=1);

namespace KaririCode\Template\Core\Console;

use KaririCode\Template\Core\AST\Node;
use KaririCode\Template\Core\AST\Node\CommentNode;
use KaririCode\Template\Core\AST\Node\ImportNode;
use KaririCode\Template\Core\AST\Node\MacroNode;
use KaririCode\Template\Core\AST\Node\SetNode;
use KaririCode\Template\Core\AST\Node\TemplateNode;
use KaririCode\Template\Core\AST\Node\TextNode;
use KaririCode\Template\Core\AST\Visitor\AbstractAstTransformer;
use KaririCode\Template\Core\Lexer\TagOutline;
use KaririCode\Template\Core\Lexer\TagReader;
use KaririCode\Template\Core\Lexer\TemplateLexer;

/**
 * Finds literal markup fragments whose boundaries cannot be resolved independently.
 *
 * Preconditions: the AST was parsed from an HTML or email template.
 * Thread-safety: one visitor per inspection.
 * Side effects: accumulates advisory diagnostics, never changes the AST or rendering.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Template\Core\Console\MarkupDiagnostics;
 * use KaririCode\Template\Core\Parser\TemplateParser;
 *
 * $visitor = new MarkupDiagnostics();
 * $visitor->visit((new TemplateParser())->parse('<div>'));
 * assert($visitor->warnings() === [[1, 'Fragment opens an element without closing it']]);
 * ```
 *
 * ARFA 1.3 P1: Immutable State Transformation.
 * Spec V4.3.3 §28 #1 (Single Responsibility): literal fragment diagnostics only.
 * @see https://html.spec.whatwg.org/multipage/syntax.html#optional-tags
 * @internal
 */
final class MarkupDiagnostics extends AbstractAstTransformer
{
    /** @var list<array{int, string}> */
    private array $warnings = [];

    /** @return list<array{int, string}> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    #[\Override]
    public function visitTemplate(TemplateNode $node): TemplateNode
    {
        if ($node->parent === null) {
            $this->inspect($node->body, max(1, $node->line));
        }

        return $node;
    }

    #[\Override]
    public function visitMacro(MacroNode $node): MacroNode
    {
        $this->inspect($node->body, max(1, $node->line));

        return $node;
    }

    #[\Override]
    public function visitSet(SetNode $node): SetNode
    {
        if ($node->body !== null) {
            $this->inspect($node->body, max(1, $node->line));
        }

        return $node;
    }

    /** @param list<Node> $body */
    private function inspect(array $body, int $line): void
    {
        $text = self::literal($body);
        if ($text === null) {
            return;
        }

        $outline = TagOutline::of($text);
        $reader = new TagReader($outline);
        $open = [];
        $offset = 0;
        while (\preg_match('/<\/?[a-zA-Z]/', $outline, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1];
            $this->inspectOutsideTag(substr($outline, $offset, $start - $offset), $line);
            $tag = $reader->tagAt($start);
            if (!$tag->isReadable()) {
                return;
            }

            $name = strtolower($tag->name);
            if ($tag->closing) {
                $open[$name] = max(0, ($open[$name] ?? 0) - 1);
            } elseif (!$tag->selfClosing && !in_array($name, TemplateLexer::VOID_ELEMENTS, true)) {
                $open[$name] = ($open[$name] ?? 0) + 1;
            }
            $offset = $tag->end;
        }

        $this->inspectOutsideTag(substr($outline, $offset), $line);
        if (array_sum($open) > 0) {
            $this->warnings[] = [$line, 'Fragment opens an element without closing it'];
        }
    }

    private function inspectOutsideTag(string $text, int $line): void
    {
        if (\preg_match('/(?<![\w.:@#-])t:(?:if|foreach|class)\s*=/i', $text) === 1) {
            $this->warnings[] = [$line, 'Fragment contains a directive outside a tag'];
        }
    }

    /** @param list<Node> $body */
    private static function literal(array $body): ?string
    {
        $text = '';
        foreach ($body as $node) {
            if ($node instanceof TextNode && !$node->verbatim) {
                $text .= $node->content;
            } elseif (!$node instanceof CommentNode && !$node instanceof SetNode && !$node instanceof MacroNode && !$node instanceof ImportNode) {
                return null;
            }
        }

        return $text;
    }
}
