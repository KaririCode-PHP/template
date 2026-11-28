<?php

declare(strict_types=1);

namespace KaririCode\Template\Exception;

use KaririCode\Contract\Exception\NotFound;

/**
 * No loader resolves the requested template name (code 7001).
 *
 * NotFound maps to 404 at an edge. When the name is fixed in application
 * code, a 404 hides a deployment defect; such callers may catch this
 * exception and rethrow it as their own Configuration failure.
 *
 * Preconditions: thrown only through the named factories; the rejected identifier stays
 * in $subject for programmatic handling and never enters the message (E-047).
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $engine->render('missing');
 *     } catch (TemplateNotFoundException $e) {
 *         $missing = $e->subject;
 *     }
 *
 * ARFA 1.3 P5: Continuous Observability — explicit, coded failure.
 *
 * Spec V4.3.3 §8.4 (Exception Families): NotFound family.
 *
 * @see \KaririCode\Template\Contract\Loader
 */
final class TemplateNotFoundException extends TemplateException implements NotFound
{
    public static function forName(string $name): self
    {
        return self::make(7001, 'Template not found', $name);
    }
}
