<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A compiled template failed while rendering (codes 7020–7029).
 *
 * Only foreign throwables are wrapped (7020) — the original is always kept
 * as `getPrevious()` and its message is not copied, since it may contain
 * data. Coded exceptions of this package propagate unchanged.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->render('page');
 *     } catch (RenderException $e) {
 *         $cause = $e->getPrevious(); // the exception thrown while the template ran
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — wraps the original throwable.
 *
 * Spec V4.3.3 §8.4 (Exception Families): Runtime family.
 *
 * @see \KaririCode\Template\Renderer\TemplateRuntime
 */
final class RenderException extends TemplateException implements Runtime
{
    public static function executionFailed(string $template, \Throwable $cause): self
    {
        return self::make(7020, "Rendering \"{$template}\" failed", $template, $cause);
    }

    /** @param string $detail names the schema key and the expected type, never the value */
    public static function contextValidationFailed(string $template, string $detail): self
    {
        return self::make(7021, "Context validation failed: {$detail}", $template);
    }

    public static function includeUnavailable(string $template): self
    {
        return self::make(7023, 'Includes are not available in this renderer (render through TemplateEngine)', $template);
    }

    public static function includeDepthExceeded(string $template, int $maxDepth): self
    {
        return self::make(7022, "Include depth {$maxDepth} exceeded (recursive include?)", $template);
    }
}
